<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\LemonSqueezyWebhookFulfillment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LemonSqueezyWebhookController extends Controller
{
    public function __invoke(Request $request, LemonSqueezyWebhookFulfillment $fulfillment): JsonResponse
    {
        $secret = (string) config('services.lemonsqueezy.webhook_secret');
        if ($secret === '') {
            report(new \RuntimeException('LEMONSQUEEZY_WEBHOOK_SECRET is not configured.'));

            return response()->json(['success' => false, 'message' => 'Webhook is not configured.'], 500);
        }

        if (blank(config('services.lemonsqueezy.store_id'))) {
            report(new \RuntimeException('LEMONSQUEEZY_STORE_ID is not configured.'));

            return response()->json(['success' => false, 'message' => 'Webhook is not configured.'], 500);
        }

        $rawBody = $request->getContent();
        // VERIFY in Lemon Squeezy docs: X-Signature contains the HMAC-SHA256 hex digest of the raw request body.
        $signature = (string) $request->header('X-Signature');
        $expectedSignature = hash_hmac('sha256', $rawBody, $secret);

        if ($signature === '' || ! hash_equals($expectedSignature, $signature)) {
            return response()->json(['success' => false, 'message' => 'Invalid webhook signature.'], 401);
        }

        $payload = json_decode($rawBody, true);
        if (! is_array($payload) || json_last_error() !== JSON_ERROR_NONE) {
            return response()->json(['success' => false, 'message' => 'Invalid webhook payload.'], 400);
        }

        if (! $fulfillment->process($payload)) {
            return response()->json(['success' => false, 'message' => 'Webhook event could not be fulfilled.'], 400);
        }

        return response()->json(['received' => true]);
    }
}
