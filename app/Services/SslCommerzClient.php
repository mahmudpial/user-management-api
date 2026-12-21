<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SslCommerzClient
{
    /**
     * @throws ConnectionException
     */
    public function createSession(array $payload): string
    {
        $response = Http::asForm()
            ->acceptJson()
            ->connectTimeout(10)
            ->timeout(30)
            ->post($this->baseUrl().'/gwprocess/v4/api.php', $payload);

        if (! $response->successful()) {
            throw new RuntimeException('SSLCOMMERZ checkout request failed with HTTP '.$response->status().'.');
        }

        $checkoutUrl = $response->json('GatewayPageURL');
        if (! is_string($checkoutUrl) || filter_var($checkoutUrl, FILTER_VALIDATE_URL) === false) {
            throw new RuntimeException('SSLCOMMERZ returned an invalid checkout URL.');
        }

        $url = parse_url($checkoutUrl);
        $baseHost = parse_url($this->baseUrl(), PHP_URL_HOST);
        if (
            ! is_array($url)
            || ($url['scheme'] ?? null) !== 'https'
            || strtolower((string) ($url['host'] ?? '')) !== strtolower((string) $baseHost)
        ) {
            throw new RuntimeException('SSLCOMMERZ returned a checkout URL outside its trusted domain.');
        }

        return $checkoutUrl;
    }

    /**
     * @throws ConnectionException
     */
    public function validateTransaction(string $validationId): array
    {
        $response = Http::acceptJson()
            ->connectTimeout(10)
            ->timeout(30)
            ->get($this->baseUrl().'/validator/api/validationserverAPI.php', [
                'val_id' => $validationId,
                'store_id' => (string) config('services.sslcommerz.store_id'),
                'store_passwd' => (string) config('services.sslcommerz.store_password'),
                'format' => 'json',
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('SSLCOMMERZ transaction validation failed with HTTP '.$response->status().'.');
        }

        $payload = $response->json();
        if (! is_array($payload)) {
            throw new RuntimeException('SSLCOMMERZ returned an invalid transaction validation response.');
        }

        return $payload;
    }

    private function baseUrl(): string
    {
        return (bool) config('services.sslcommerz.sandbox', true)
            ? 'https://sandbox.sslcommerz.com'
            : 'https://securepay.sslcommerz.com';
    }
}
