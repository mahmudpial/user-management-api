<?php

namespace App\Services;

use App\Events\OrderPaid;
use App\Models\PaymentLog;
use App\Models\ProjectOrder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SslCommerzFulfillment
{
    public function __construct(private readonly SslCommerzClient $client) {}

    public function process(array $callback): bool
    {
        $validationId = $callback['val_id'] ?? null;
        if (! is_string($validationId) && ! is_int($validationId)) {
            return false;
        }

        $validationId = (string) $validationId;
        if ($validationId === '' || strlen($validationId) > 50) {
            return false;
        }

        $callbackTransactionId = $callback['tran_id'] ?? null;
        if (
            $callbackTransactionId !== null
            && ! is_string($callbackTransactionId)
            && ! is_int($callbackTransactionId)
        ) {
            return false;
        }

        $validation = $this->client->validateTransaction($validationId);
        $validatedId = $validation['val_id'] ?? null;
        $transactionId = $validation['tran_id'] ?? null;
        if (
            (string) $validatedId !== $validationId
            || ! is_string($transactionId)
            || $transactionId === ''
            || (
                $callbackTransactionId !== null
                && (string) $callbackTransactionId !== $transactionId
            )
        ) {
            return false;
        }

        $eventId = $validationId;
        $safePayload = $this->safePayload($validation);

        try {
            return DB::transaction(function () use ($validation, $transactionId, $eventId, $safePayload): bool {
                $existingLog = PaymentLog::query()
                    ->where('gateway', 'sslcommerz')
                    ->where('gateway_event_id', $eventId)
                    ->lockForUpdate()
                    ->first();

                if ($existingLog) {
                    return in_array($existingLog->status, ['processed', 'already_fulfilled'], true);
                }

                $order = ProjectOrder::query()
                    ->where('order_number', $transactionId)
                    ->where('payment_gateway', 'sslcommerz')
                    ->lockForUpdate()
                    ->first();

                $log = PaymentLog::create([
                    'order_id' => $order?->id,
                    'gateway' => 'sslcommerz',
                    'gateway_event_id' => $eventId,
                    'event_type' => 'transaction_validated',
                    'payload' => $safePayload,
                    'status' => $order ? 'received' : 'unmatched',
                ]);

                if (! $order) {
                    return false;
                }

                if (! $this->isPaidAndMatchesOrder($validation, $order)) {
                    $log->update(['status' => 'rejected']);

                    return false;
                }

                if ($order->payment_status === 'completed') {
                    $log->update(['status' => 'already_fulfilled']);

                    return true;
                }

                if ($order->payment_status !== 'pending') {
                    $log->update(['status' => 'not_pending']);

                    return false;
                }

                $tier = $order->pricingTier;
                $diskName = config('filesystems.project_disk', 'local');
                if (! $tier || blank($tier->file_path) || ! Storage::disk($diskName)->exists($tier->file_path)) {
                    throw new \RuntimeException('The purchased project archive is unavailable.');
                }

                $plainToken = Str::random(64);
                $order->forceFill([
                    'payment_status' => 'completed',
                    'transaction_id' => $validation['bank_tran_id'] ?? $validationId,
                    'download_token' => hash('sha256', $plainToken),
                    'download_token_encrypted' => $plainToken,
                    'token_expires_at' => now()->addDays((int) config('services.sslcommerz.download_token_days', 7)),
                ])->save();

                $log->update(['status' => 'processed']);

                event(new OrderPaid(
                    $order->load(['project', 'pricingTier']),
                    route('premium-projects.download', ['download_token' => $plainToken]),
                ));

                return true;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            $duplicateStatus = PaymentLog::query()
                ->where('gateway', 'sslcommerz')
                ->where('gateway_event_id', $eventId)
                ->value('status');

            if ($duplicateStatus !== null) {
                return in_array($duplicateStatus, ['processed', 'already_fulfilled'], true);
            }

            throw $exception;
        }
    }

    private function isPaidAndMatchesOrder(array $validation, ProjectOrder $order): bool
    {
        if (! in_array(strtoupper((string) ($validation['status'] ?? '')), ['VALID', 'VALIDATED'], true)) {
            return false;
        }

        if (strtolower((string) $order->currency) !== 'bdt') {
            return false;
        }

        $expectedCents = (int) round(((float) $order->amount) * 100);
        $amountCents = $this->amountInCents($validation['amount'] ?? null);
        $currencyAmountCents = $this->amountInCents($validation['currency_amount'] ?? null);

        return strtoupper((string) ($validation['currency'] ?? '')) === 'BDT'
            && strtoupper((string) ($validation['currency_type'] ?? '')) === 'BDT'
            && $amountCents === $expectedCents
            && $currencyAmountCents === $expectedCents;
    }

    private function amountInCents(mixed $amount): ?int
    {
        if (! is_string($amount) && ! is_int($amount) && ! is_float($amount)) {
            return null;
        }

        if (! is_numeric($amount)) {
            return null;
        }

        return (int) round(((float) $amount) * 100);
    }

    private function safePayload(array $validation): array
    {
        return array_intersect_key($validation, array_flip([
            'val_id',
            'tran_id',
            'status',
            'amount',
            'currency',
            'currency_type',
            'currency_amount',
            'bank_tran_id',
        ]));
    }
}
