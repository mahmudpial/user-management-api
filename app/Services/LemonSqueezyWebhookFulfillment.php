<?php

namespace App\Services;

use App\Events\OrderPaid;
use App\Models\LemonOrder;
use App\Models\PaymentLog;
use App\Models\ProjectOrder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class LemonSqueezyWebhookFulfillment
{
    public function process(array $payload): bool
    {
        // VERIFY in Lemon Squeezy docs: order_created/order_refunded are read from meta.event_name.
        $eventName = data_get($payload, 'meta.event_name');
        if (! is_string($eventName)) {
            return false;
        }

        if (! in_array($eventName, ['order_created', 'order_refunded'], true)) {
            return true;
        }

        $remoteOrderId = data_get($payload, 'data.id');
        $attributes = data_get($payload, 'data.attributes');
        // VERIFY in Lemon Squeezy docs: confirm no delivery ID exists; use event + order ID + updated_at as the retry key. Check retry/timeouts.
        $updatedAt = is_array($attributes) ? ($attributes['updated_at'] ?? null) : null;

        if (
            (! is_string($remoteOrderId) && ! is_int($remoteOrderId))
            || ! is_array($attributes)
            || ! is_string($updatedAt)
            || $updatedAt === ''
        ) {
            return false;
        }

        $remoteOrderId = (string) $remoteOrderId;
        $eventId = hash('sha256', implode('|', [$eventName, $remoteOrderId, $updatedAt]));
        $storeId = (string) config('services.lemonsqueezy.store_id');
        $testMode = (bool) config('services.lemonsqueezy.test_mode', true);

        try {
            return DB::transaction(function () use (
                $payload,
                $eventName,
                $eventId,
                $remoteOrderId,
                $attributes,
                $storeId,
                $testMode,
            ): bool {
                $existingLog = PaymentLog::query()
                    ->where('gateway', 'lemonsqueezy')
                    ->where('gateway_event_id', $eventId)
                    ->lockForUpdate()
                    ->first();

                if ($existingLog) {
                    return $existingLog->status !== 'rejected';
                }

                $log = PaymentLog::create([
                    'gateway' => 'lemonsqueezy',
                    'gateway_event_id' => $eventId,
                    'event_type' => $eventName,
                    'payload' => $payload,
                    'status' => 'received',
                ]);

                if (
                    (string) ($attributes['store_id'] ?? '') !== $storeId
                    || ! array_key_exists('test_mode', $attributes)
                    || (bool) $attributes['test_mode'] !== $testMode
                ) {
                    $log->update(['status' => 'rejected']);

                    return false;
                }

                $customOrderId = data_get($payload, 'meta.custom_data.order_id');
                // VERIFY in Lemon Squeezy docs: checkout custom data is returned at meta.custom_data.order_id.
                $lemonOrder = null;
                if (is_string($customOrderId) || is_int($customOrderId)) {
                    $lemonOrder = LemonOrder::query()
                        ->where('project_order_id', (int) $customOrderId)
                        ->lockForUpdate()
                        ->first();
                }

                if (! $lemonOrder && $eventName === 'order_refunded') {
                    $lemonOrder = LemonOrder::query()
                        ->where('lemon_squeezy_order_id', $remoteOrderId)
                        ->lockForUpdate()
                        ->first();
                }

                if (! $lemonOrder) {
                    $log->update(['status' => 'unmatched']);

                    return true;
                }

                if (
                    filled($lemonOrder->lemon_squeezy_order_id)
                    && $lemonOrder->lemon_squeezy_order_id !== $remoteOrderId
                ) {
                    $log->update(['status' => 'rejected']);

                    return false;
                }

                $projectOrder = ProjectOrder::query()
                    ->whereKey($lemonOrder->project_order_id)
                    ->lockForUpdate()
                    ->first();

                if (! $projectOrder) {
                    $log->update(['status' => 'unmatched']);

                    return true;
                }

                $log->update(['order_id' => $projectOrder->id]);
                $lemonOrder->forceFill(['lemon_squeezy_order_id' => $remoteOrderId])->save();

                if ($eventName === 'order_refunded') {
                    $lemonOrder->forceFill([
                        'payment_status' => 'refunded',
                        'refunded_at' => $attributes['refunded_at'] ?? now(),
                    ])->save();

                    // Keep legacy download routes from treating the refunded order as completed without changing its enum.
                    $projectOrder->forceFill([
                        'payment_status' => 'failed',
                        'download_token' => null,
                        'download_token_encrypted' => null,
                        'token_expires_at' => null,
                    ])->save();

                    $log->update(['status' => 'refunded']);

                    return true;
                }

                if ($lemonOrder->payment_status === 'refunded') {
                    $log->update(['status' => 'already_refunded']);

                    return true;
                }

                // VERIFY in Lemon Squeezy docs: use attributes.status, subtotal (cents), and currency for paid-order validation.
                if (($attributes['status'] ?? null) !== 'paid') {
                    $log->update(['status' => 'not_paid']);

                    return true;
                }

                if (! $this->matchesStoredOrder($attributes, $projectOrder)) {
                    $log->update(['status' => 'rejected']);

                    return false;
                }

                if ($projectOrder->payment_status === 'completed') {
                    $log->update(['status' => 'already_fulfilled']);
                    $lemonOrder->forceFill(['payment_status' => 'completed'])->save();

                    return true;
                }

                if ($projectOrder->payment_status !== 'pending' || $lemonOrder->payment_status !== 'pending') {
                    $log->update(['status' => 'rejected']);

                    return false;
                }

                $tier = $projectOrder->pricingTier;
                $diskName = config('filesystems.project_disk', 'local');
                if (! $tier || blank($tier->file_path) || ! Storage::disk($diskName)->exists($tier->file_path)) {
                    throw new \RuntimeException('The purchased project archive is unavailable.');
                }

                $plainToken = Str::random(64);
                $projectOrder->forceFill([
                    'payment_status' => 'completed',
                    'transaction_id' => $remoteOrderId,
                    'download_token' => hash('sha256', $plainToken),
                    'download_token_encrypted' => $plainToken,
                    'token_expires_at' => now()->addDays((int) config('services.stripe.download_token_days', 7)),
                ])->save();

                $lemonOrder->forceFill(['payment_status' => 'completed'])->save();
                $log->update(['status' => 'processed']);

                event(new OrderPaid(
                    $projectOrder->load(['project', 'pricingTier']),
                    route('premium-projects.download', ['download_token' => $plainToken]),
                ));

                return true;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            $duplicateWasRecorded = PaymentLog::query()
                ->where('gateway', 'lemonsqueezy')
                ->where('gateway_event_id', $eventId)
                ->exists();

            if ($duplicateWasRecorded) {
                return true;
            }

            throw $exception;
        }
    }

    private function matchesStoredOrder(array $attributes, ProjectOrder $order): bool
    {
        $subtotal = $attributes['subtotal'] ?? null;
        $subtotalCents = is_int($subtotal)
            ? $subtotal
            : (is_string($subtotal) && ctype_digit($subtotal) ? (int) $subtotal : null);

        if ($subtotalCents === null || ! isset($attributes['currency'])) {
            return false;
        }

        $expectedCents = (int) round(((float) $order->amount) * 100);

        return $subtotalCents === $expectedCents
            && strtolower((string) $attributes['currency']) === strtolower((string) $order->currency);
    }
}
