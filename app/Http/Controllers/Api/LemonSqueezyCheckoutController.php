<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreateCheckoutSessionRequest;
use App\Models\LemonOrder;
use App\Models\PaymentLog;
use App\Models\ProjectOrder;
use App\Models\ProjectPricingTier;
use App\Services\LemonSqueezyClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class LemonSqueezyCheckoutController extends Controller
{
    public function __construct(private readonly LemonSqueezyClient $client) {}

    public function store(CreateCheckoutSessionRequest $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->hasVerifiedEmail()) {
            return response()->json([
                'success' => false,
                'message' => 'Please verify your email address before checkout.',
            ], 403);
        }

        if (! config('services.lemonsqueezy.checkout_enabled')) {
            return response()->json([
                'success' => false,
                'message' => 'Lemon Squeezy checkout is temporarily unavailable.',
            ], 503);
        }

        $storeId = (string) config('services.lemonsqueezy.store_id');
        $variantId = (string) config('services.lemonsqueezy.variant_id');
        if (
            blank(config('services.lemonsqueezy.api_key'))
            || ! ctype_digit($storeId)
            || ! ctype_digit($variantId)
        ) {
            report(new RuntimeException('Lemon Squeezy checkout credentials or IDs are not configured.'));

            return response()->json([
                'success' => false,
                'message' => 'Lemon Squeezy checkout is not configured.',
            ], 503);
        }

        $tier = ProjectPricingTier::query()
            ->with('project')
            ->findOrFail($request->integer('pricing_tier_id'));
        $diskName = config('filesystems.project_disk', 'local');
        if (
            ! $tier->project->is_published
            || blank($tier->file_path)
            || ! Storage::disk($diskName)->exists($tier->file_path)
        ) {
            return response()->json([
                'success' => false,
                'message' => 'This project license is not currently available for purchase.',
            ], 422);
        }

        $amount = (string) ($tier->discount_price ?? $tier->price);
        $customPrice = (int) round(((float) $amount) * 100);
        if ($customPrice < 1) {
            return response()->json([
                'success' => false,
                'message' => 'The configured price must be at least one minor currency unit.',
            ], 422);
        }

        $currency = strtolower((string) config('premium-projects.currency', 'USD'));
        if (preg_match('/^[a-z]{3}$/', $currency) !== 1) {
            report(new RuntimeException('PREMIUM_PROJECTS_CURRENCY must be a three-letter currency code.'));

            return response()->json([
                'success' => false,
                'message' => 'The configured checkout currency is invalid.',
            ], 500);
        }

        $order = DB::transaction(function () use ($tier, $user, $amount, $currency): ProjectOrder {
            $order = ProjectOrder::create([
                'order_number' => 'ORD-'.Str::upper((string) Str::ulid()),
                'project_id' => $tier->project_id,
                'pricing_tier_id' => $tier->id,
                'customer_name' => $user->name,
                'customer_email' => $user->email,
                'amount' => $amount,
                'currency' => $currency,
                'payment_gateway' => 'lemonsqueezy',
                'payment_status' => 'pending',
            ]);

            LemonOrder::create([
                'project_order_id' => $order->id,
            ]);

            return $order;
        });

        $successUrl = rtrim((string) config('app.frontend_url'), '/')
            .'/checkout/success?'.http_build_query(['order_number' => $order->order_number]);

        $payload = [
            'data' => [
                'type' => 'checkouts',
                'attributes' => [
                    'custom_price' => $customPrice,
                    'test_mode' => (bool) config('services.lemonsqueezy.test_mode', true),
                    'product_options' => [
                        'name' => $tier->project->title.' — '.$tier->tier_name,
                        'description' => Str::limit($tier->project->summary, 500),
                        'redirect_url' => $successUrl,
                        'enabled_variants' => [(int) $variantId],
                    ],
                    'checkout_data' => [
                        'email' => $user->email,
                        'name' => $user->name,
                        // VERIFY in Lemon Squeezy docs: custom order_id is returned in meta.custom_data.
                        'custom' => ['order_id' => (string) $order->id],
                    ],
                ],
                'relationships' => [
                    'store' => [
                        'data' => ['type' => 'stores', 'id' => $storeId],
                    ],
                    'variant' => [
                        'data' => ['type' => 'variants', 'id' => $variantId],
                    ],
                ],
            ],
        ];

        try {
            $checkoutUrl = $this->client->createCheckout($payload);
        } catch (ConnectionException $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'The checkout provider did not respond. Please retry before completing payment.',
            ], 502);
        } catch (RuntimeException $exception) {
            DB::transaction(function () use ($exception, $order): void {
                $order->forceFill(['payment_status' => 'failed'])->save();
                LemonOrder::query()
                    ->where('project_order_id', $order->id)
                    ->update(['payment_status' => 'failed']);
                PaymentLog::create([
                    'order_id' => $order->id,
                    'gateway' => 'lemonsqueezy',
                    'event_type' => 'checkout.create_failed',
                    'payload' => ['exception' => $exception::class],
                    'status' => 'failed',
                ]);
            });

            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'We could not start checkout. Please try again.',
            ], 502);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'order_number' => $order->order_number,
                'checkout_url' => $checkoutUrl,
            ],
        ], 201);
    }

    public function status(Request $request, string $order_number): JsonResponse
    {
        $user = $request->user();
        $order = ProjectOrder::query()
            ->where('order_number', $order_number)
            ->where('payment_gateway', 'lemonsqueezy')
            ->whereRaw('LOWER(customer_email) = ?', [mb_strtolower($user->email)])
            ->with(['project:id,title,slug', 'pricingTier:id,tier_name'])
            ->first();

        if (! $order) {
            return response()->json([
                'success' => false,
                'message' => 'Order not found.',
            ], 404);
        }

        $lemonOrder = LemonOrder::query()->where('project_order_id', $order->id)->first();
        $status = $lemonOrder?->payment_status === 'refunded'
            ? 'refunded'
            : $order->payment_status;
        $downloadUrl = $status === 'completed' && filled($order->download_token_encrypted)
            ? route('premium-projects.download', [
                'download_token' => $order->download_token_encrypted,
            ])
            : null;

        return response()->json([
            'success' => true,
            'data' => [
                'order_number' => $order->order_number,
                'payment_status' => $status,
                'project' => $order->project?->title,
                'license' => $order->pricingTier?->tier_name,
                'download_url' => $downloadUrl,
            ],
        ]);
    }
}
