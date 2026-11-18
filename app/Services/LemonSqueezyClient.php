<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use JsonException;
use RuntimeException;

class LemonSqueezyClient
{
    public function createCheckout(array $payload): string
    {
        $apiKey = (string) config('services.lemonsqueezy.api_key');
        if ($apiKey === '') {
            throw new RuntimeException('LEMONSQUEEZY_API_KEY is not configured.');
        }

        // VERIFY in Lemon Squeezy docs: the API uses this JSON:API endpoint and media type.
        try {
            $body = json_encode($payload, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('The Lemon Squeezy checkout request could not be encoded.', previous: $exception);
        }

        $response = Http::accept('application/vnd.api+json')
            ->withToken($apiKey)
            ->withBody($body, 'application/vnd.api+json')
            ->connectTimeout(5)
            ->timeout(15)
            ->post('https://api.lemonsqueezy.com/v1/checkouts');

        if (! $response->successful()) {
            throw new RuntimeException('Lemon Squeezy checkout request failed with HTTP '.$response->status().'.');
        }

        $checkoutUrl = $response->json('data.attributes.url');
        if (! is_string($checkoutUrl) || filter_var($checkoutUrl, FILTER_VALIDATE_URL) === false) {
            throw new RuntimeException('Lemon Squeezy returned an invalid checkout URL.');
        }

        $url = parse_url($checkoutUrl);
        if (! is_array($url)) {
            throw new RuntimeException('Lemon Squeezy returned an invalid checkout URL.');
        }

        $host = strtolower((string) ($url['host'] ?? ''));
        if (($url['scheme'] ?? null) !== 'https' || ! str_ends_with($host, '.lemonsqueezy.com')) {
            throw new RuntimeException('Lemon Squeezy returned a checkout URL outside its trusted domain.');
        }

        return $checkoutUrl;
    }
}
