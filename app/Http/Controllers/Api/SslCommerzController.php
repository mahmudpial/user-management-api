<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PaymentLog;
use App\Models\ProjectOrder;
use App\Models\ProjectPricingTier;
use App\Services\SslCommerzClient;
use App\Services\SslCommerzFulfillment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class SslCommerzController extends Controller
{
    public function __construct(private readonly SslCommerzClient $client) {}

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'pricing_tier_id' => ['required', 'integer', 'exists:project_pricing_tiers,id'],
        ]);

        $user = $request->user();
        if (! $user->hasVerifiedEmail()) {
            return response()->json([
                'success' => false,
                'message' => 'Please verify your email address before checkout.',
            ], 403);
        }

        if (! config('services.sslcommerz.checkout_enabled')) {
            return response()->json([
                'success' => false,
                'message' => 'SSLCOMMERZ checkout is temporarily unavailable.',
            ], 503);
        }

        $storeId = (string) config('services.sslcommerz.store_id');
        $storePassword = (string) config('services.sslcommerz.store_password');
        if (
            blank($storeId)
            || blank($storePassword)
            || strlen($storeId) > 30
            || strlen($storePassword) > 30
        ) {
            report(new RuntimeException('SSLCOMMERZ store credentials are not configured.'));

            return response()->json([
                'success' => false,
                'message' => 'SSLCOMMERZ checkout is not configured.',
            ], 503);
        }

        if (mb_strlen((string) $user->email) > 50) {
            return response()->json([
                'success' => false,
                'message' => 'The account email is too long for the payment provider. Please update your email before checkout.',
            ], 422);
        }

        $tier = ProjectPricingTier::query()
            ->with('project')
            ->findOrFail($validated['pricing_tier_id']);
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

        $amount = $tier->discount_price_bdt ?? $tier->price_bdt;
        if ($amount === null) {
            return response()->json([
                'success' => false,
                'message' => 'A BDT price has not been configured for this project license.',
            ], 422);
        }

        $amountCents = (int) round(((float) $amount) * 100);
        if ($amountCents < 1000 || $amountCents > 50_000_000) {
            return response()->json([
                'success' => false,
                'message' => 'The BDT price must be between 10.00 and 500000.00.',
            ], 422);
        }

        $amount = number_format($amountCents / 100, 2, '.', '');
        $order = ProjectOrder::create([
            'order_number' => 'ORD-'.Str::upper((string) Str::ulid()),
            'project_id' => $tier->project_id,
            'pricing_tier_id' => $tier->id,
            'customer_name' => $user->name,
            'customer_email' => $user->email,
            'amount' => $amount,
            'currency' => 'bdt',
            'payment_gateway' => 'sslcommerz',
            'payment_status' => 'pending',
        ]);

        $returnUrl = route('sslcommerz.callback.success');
        $payload = [
            'store_id' => $storeId,
            'store_passwd' => $storePassword,
            'total_amount' => $amount,
            'currency' => 'BDT',
            'tran_id' => $order->order_number,
            'product_name' => Str::limit($tier->project->title.' - '.$tier->tier_name, 255, ''),
            'product_category' => 'digital goods',
            'product_profile' => 'general',
            'shipping_method' => 'NO',
            'success_url' => $returnUrl,
            'fail_url' => route('sslcommerz.callback.fail'),
            'cancel_url' => route('sslcommerz.callback.cancel'),
            'ipn_url' => route('sslcommerz.ipn'),
            'cus_name' => mb_substr((string) $user->name, 0, 50),
            'cus_email' => $user->email,
        ];

        try {
            $checkoutUrl = $this->client->createSession($payload);
        } catch (ConnectionException $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'The checkout response was interrupted. Check this order status before starting another checkout.',
                'data' => [
                    'order_number' => $order->order_number,
                ],
            ], 502);
        } catch (RuntimeException $exception) {
            DB::transaction(function () use ($exception, $order): void {
                $order->forceFill(['payment_status' => 'failed'])->save();
                PaymentLog::create([
                    'order_id' => $order->id,
                    'gateway' => 'sslcommerz',
                    'gateway_event_id' => 'checkout-'.$order->id,
                    'event_type' => 'checkout.create_failed',
                    'payload' => ['exception' => $exception::class],
                    'status' => 'failed',
                ]);
            });

            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'We could not start SSLCOMMERZ checkout. Please try again.',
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

    public function ipn(Request $request, SslCommerzFulfillment $fulfillment): JsonResponse
    {
        try {
            if (! $fulfillment->process($request->all())) {
                return response()->json([
                    'received' => false,
                    'message' => 'The payment notification could not be verified.',
                ], 400);
            }
        } catch (ConnectionException|RuntimeException $exception) {
            report($exception);

            return response()->json([
                'received' => false,
                'message' => 'Payment verification is temporarily unavailable.',
            ], 503);
        }

        return response()->json(['received' => true]);
    }

    public function success(Request $request, SslCommerzFulfillment $fulfillment): RedirectResponse
    {
        $verified = false;
        try {
            $verified = $fulfillment->process($request->all());
        } catch (ConnectionException|RuntimeException $exception) {
            report($exception);
        }

        return $this->frontendReturn(
            (string) $request->input('tran_id', ''),
            $verified ? 'success' : 'processing',
        );
    }

    public function fail(Request $request): RedirectResponse
    {
        return $this->frontendReturn((string) $request->input('tran_id', ''), 'failed');
    }

    public function cancel(Request $request): RedirectResponse
    {
        return $this->frontendReturn((string) $request->input('tran_id', ''), 'cancelled');
    }

    public function status(Request $request, string $order_number): JsonResponse
    {
        $user = $request->user();
        $order = ProjectOrder::query()
            ->where('order_number', $order_number)
            ->where('payment_gateway', 'sslcommerz')
            ->whereRaw('LOWER(customer_email) = ?', [mb_strtolower($user->email)])
            ->with(['project:id,title,slug', 'pricingTier:id,tier_name', 'refund:id,project_order_id'])
            ->first();

        if (! $order) {
            return response()->json([
                'success' => false,
                'message' => 'Order not found.',
            ], 404);
        }

        $paymentStatus = $order->effectivePaymentStatus();
        $downloadUrl = $paymentStatus === 'completed' && filled($order->download_token_encrypted)
            ? route('premium-projects.download', ['download_token' => $order->download_token_encrypted])
            : null;

        return response()->json([
            'success' => true,
            'data' => [
                'order_number' => $order->order_number,
                'payment_status' => $paymentStatus,
                'project' => $order->project?->title,
                'license' => $order->pricingTier?->tier_name,
                'download_url' => $downloadUrl,
            ],
        ]);
    }

    private function frontendReturn(string $orderNumber, string $providerStatus): RedirectResponse
    {
        return redirect()->away(
            rtrim((string) config('app.frontend_url'), '/').'/checkout/success?'.http_build_query([
                'order_number' => $orderNumber,
                'gateway' => 'sslcommerz',
                'provider_status' => $providerStatus,
            ]),
        );
    }
}
