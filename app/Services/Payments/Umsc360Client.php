<?php

namespace App\Services\Payments;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Thin client for the UMSC360 Shariah Department API (see the Integration Guide).
 * Server-side only: the X-Department-Key never leaves this class.
 */
class Umsc360Client
{
    public function __construct(
        private ?string $baseUrl = null,
        private ?string $key = null,
        private ?int $timeout = null,
    ) {
        $this->baseUrl = rtrim($baseUrl ?: (string) config('services.umsc360.base_url'), '/') . '/';
        $this->key = $key ?? config('services.umsc360.key');
        $this->timeout = $timeout ?? (int) config('services.umsc360.timeout', 20);
    }

    public function isConfigured(): bool
    {
        return filled($this->key);
    }

    /** POST initiate_collection/ */
    public function initiateCollection(array $payload): array
    {
        return $this->send('POST', 'initiate_collection/', [], $payload);
    }

    /** GET check_transaction_status/{reference}/ */
    public function status(string $reference): array
    {
        return $this->send('GET', 'check_transaction_status/' . rawurlencode($reference) . '/');
    }

    /** GET wallet_details/ */
    public function wallet(): array
    {
        return $this->send('GET', 'wallet_details/');
    }

    /** GET transactions/ -> { count, limit, offset, results[] } */
    public function transactions(array $query = []): array
    {
        return $this->send('GET', 'transactions/', array_filter($query, fn ($v) => $v !== null && $v !== ''));
    }

    /** POST initiate_withdraw/ */
    public function initiateWithdraw(array $payload): array
    {
        return $this->send('POST', 'initiate_withdraw/', [], $payload);
    }

    private function http(): PendingRequest
    {
        return Http::withHeaders(['X-Department-Key' => (string) $this->key])
            ->acceptJson()
            ->connectTimeout(8)
            ->timeout($this->timeout);
    }

    private function send(string $method, string $path, array $query = [], array $json = []): array
    {
        if (! $this->isConfigured()) {
            throw new Umsc360Exception('Payments are not configured. Set UMSC360_KEY in .env.', 'not_configured', 0);
        }

        $url = $this->baseUrl . ltrim($path, '/');

        try {
            $response = $method === 'GET'
                ? $this->http()->get($url, $query)
                : $this->http()->asJson()->post($url, $json);
        } catch (ConnectionException $e) {
            throw new Umsc360Exception('Could not reach the payment service.', 'connection_failed', 0);
        }

        $body = $response->json();
        $status = $response->status();

        if (! is_array($body)) {
            throw new Umsc360Exception('The payment service sent an unreadable response.', 'bad_response', $status ?: 502);
        }

        if (($body['success'] ?? false) !== true) {
            $error = is_array($body['error'] ?? null) ? $body['error'] : [];

            throw new Umsc360Exception(
                (string) ($error['message'] ?? 'The payment service refused the request.'),
                (string) ($error['code'] ?? 'error'),
                $status ?: 400,
                $error,
            );
        }

        return is_array($body['data'] ?? null) ? $body['data'] : [];
    }

    /**
     * Phone as the API wants it, plus the network. Accepts 07…, 2567… and +2567….
     * Airtel: 070 074 075 020. MTN: 076 077 078 079.
     *
     * @return array{phone:string,network:string}|null null when it is not a valid Airtel/MTN number
     */
    public static function normalizePhone(?string $raw): ?array
    {
        $digits = preg_replace('/[^\d+]/', '', (string) $raw);
        $digits = ltrim((string) $digits, '+');

        if (str_starts_with($digits, '256')) {
            $digits = '0' . substr($digits, 3);
        }

        if (! preg_match('/^0\d{9}$/', $digits)) {
            return null;
        }

        $prefix = substr($digits, 0, 3);

        $network = match (true) {
            in_array($prefix, ['070', '074', '075', '020'], true) => 'airtel',
            in_array($prefix, ['076', '077', '078', '079'], true) => 'mtn',
            default => null,
        };

        return $network ? ['phone' => $digits, 'network' => $network] : null;
    }
}
