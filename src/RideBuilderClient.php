<?php

declare(strict_types=1);

namespace RideBuilder\Affiliate;

use RideBuilder\Affiliate\Transport\CurlTransport;
use RideBuilder\Affiliate\Transport\Response;
use RideBuilder\Affiliate\Transport\Transport;
use RideBuilder\Affiliate\Transport\TransportException;

/**
 * Server-side client for RideBuilder's FirstParty affiliate program: report checkout/return postbacks and
 * prove integration liveness. Handles auth, per-attempt timeout, retry with exponential backoff + jitter,
 * and idempotency. Port of the Node RideBuilderClient — same wire contract, verified by sdk/conformance.
 */
final class RideBuilderClient
{
    private const DEFAULT_BASE_URL = 'https://api.ridebuilder.com/v1';

    private readonly string $baseUrl;
    private readonly string $environment;
    private readonly Transport $transport;
    private readonly string $clientType;
    private readonly string $clientVersion;

    // clientType/clientVersion override the integration-protocol identity reported on register/heartbeat.
    // They default to Sdk::TYPE/Sdk::version() so direct SDK users are unaffected; a plugin built on top
    // (e.g. the WooCommerce plugin) passes its own identity so RideBuilder can tell installs apart.
    public function __construct(
        private readonly string $apiKey,
        ?string $baseUrl = null,
        private readonly int $maxRetries = 3,
        int $timeoutMs = 10000,
        string $environment = 'production',
        ?Transport $transport = null,
        ?string $clientType = null,
        ?string $clientVersion = null,
    ) {
        if (trim($apiKey) === '') {
            throw new RideBuilderException('apiKey must be a non-empty string', retryable: false);
        }
        $this->baseUrl = rtrim($baseUrl ?? self::DEFAULT_BASE_URL, '/');
        $this->environment = $environment === 'sandbox' ? 'sandbox' : 'production';
        $this->transport = $transport ?? new CurlTransport($timeoutMs);
        $this->clientType = $clientType ?? Sdk::TYPE;
        $this->clientVersion = $clientVersion ?? Sdk::version();
    }

    /** order_id is the server-side idempotency key, so a retried checkout never double-counts. */
    public function reportCheckout(CheckoutInput $input): PostbackResult
    {
        self::assertNonEmpty($input->orderId, 'orderId');
        $amount = self::normalizeAmount($input->subtotal, 'subtotal');
        self::assertCurrency($input->currency);
        if (!ClickId::isValid($input->clickId)) {
            throw new RideBuilderException('clickId must be a valid RideBuilder click_id (UUID v4)', retryable: false);
        }

        $res = $this->send('POST', '/postback/checkout', [
            'order_id' => $input->orderId,
            'order_subtotal' => $amount,
            'currency' => $input->currency,
            'ref' => ClickId::REF,
            'click_id' => $input->clickId,
        ]);
        return new PostbackResult(true, $res->status);
    }

    /** return_id is the server-side idempotency key, so a retried refund never double-counts. */
    public function reportReturn(ReturnInput $input): PostbackResult
    {
        self::assertNonEmpty($input->returnId, 'returnId');
        self::assertNonEmpty($input->orderId, 'orderId');
        $amount = self::normalizeAmount($input->refundAmount, 'refundAmount');
        self::assertCurrency($input->currency);

        $res = $this->send('POST', '/postback/return', [
            'return_id' => $input->returnId,
            'order_id' => $input->orderId,
            'refund_amount' => $amount,
            'currency' => $input->currency,
        ]);
        return new PostbackResult(true, $res->status);
    }

    /** Authenticated liveness ping (legacy alias). Throws a terminal error on a bad key. */
    public function healthCheck(): HealthResult
    {
        $res = $this->send('POST', '/postback/health');
        return new HealthResult(true, $res->status);
    }

    /** Announce this integration on install/startup — the handshake. Idempotent; returns the integration id. */
    public function register(?array $capabilities = null): RegisterResult
    {
        $res = $this->send('POST', '/integration/register', [
            'type' => $this->clientType,
            'environment' => $this->environment,
            'version' => $this->clientVersion,
            'capabilities' => $capabilities ?? Sdk::DEFAULT_CAPABILITIES,
        ]);
        $body = $res->json();
        $body = is_array($body) ? $body : [];
        return new RegisterResult($body['integrationId'] ?? '', $body['status'] ?? 'connected');
    }

    /** Self-test: verifies the API key is valid + active. Throws a terminal error on a bad/rotated key. */
    public function verify(): HealthResult
    {
        $res = $this->send('GET', '/integration/verify');
        return new HealthResult(true, $res->status);
    }

    /** Periodic liveness. Call on a schedule so RideBuilder can tell "alive" from "went dark". */
    public function heartbeat(): HealthResult
    {
        $res = $this->send('POST', '/integration/heartbeat', [
            'type' => $this->clientType,
            'environment' => $this->environment,
            'version' => $this->clientVersion,
        ]);
        return new HealthResult(true, $res->status);
    }

    /**
     * Shared transport: auth header, retry with backoff on 5xx/429/network, terminal throw on other 4xx.
     * Mirrors send() in the Node client. A body is JSON-serialized only when a payload is given (so a
     * bodyless health/verify sends no Content-Type).
     *
     * @param array<string,mixed>|null $payload
     */
    private function send(string $method, string $path, ?array $payload = null): Response
    {
        $url = $this->baseUrl . $path;
        $body = $payload !== null ? json_encode($payload) : null;
        $headers = ['Authorization' => 'Bearer ' . $this->apiKey];
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
        }

        $lastError = null;
        for ($attempt = 0; $attempt <= $this->maxRetries; $attempt++) {
            if ($attempt > 0) {
                usleep((int) (self::backoffMs($attempt) * 1000));
            }

            try {
                $res = $this->transport->send($method, $url, $headers, $body);
            } catch (TransportException $e) {
                $lastError = new RideBuilderException($e->getMessage(), retryable: true);
                continue;
            }

            $action = self::classify($res->status);
            if ($action === 'success') {
                return $res;
            }
            if ($action === 'retry') {
                $lastError = new RideBuilderException(
                    "RideBuilder request failed with {$res->status}",
                    retryable: true,
                    status: $res->status,
                );
                continue;
            }

            // Other 4xx (401 invalid_auth, 413 payload_too_large, 400): terminal.
            $code = self::errorCode($res);
            $message = $code !== null
                ? "RideBuilder request rejected ({$res->status}): {$code}"
                : "RideBuilder request rejected with {$res->status}";
            throw new RideBuilderException($message, retryable: false, status: $res->status, errorCode: $code);
        }

        throw $lastError ?? new RideBuilderException('RideBuilder request failed after retries', retryable: true);
    }

    private static function assertNonEmpty(string $value, string $field): void
    {
        if (trim($value) === '') {
            throw new RideBuilderException("{$field} must be a non-empty string", retryable: false);
        }
    }

    private static function assertCurrency(string $value): void
    {
        if (preg_match('/^[A-Z]{3}$/', $value) !== 1) {
            throw new RideBuilderException('currency must be a 3-letter uppercase ISO-4217 code', retryable: false);
        }
    }

    /**
     * Validate an amount and return it as a float for JSON-number emission. Accepts string|int|float;
     * rejects <= 0 and > 2 decimal places up front (matching the stricter .NET/Python clients) so an
     * over-precise amount fails here instead of being silently dropped server-side.
     */
    private static function normalizeAmount(string|int|float $value, string $field): float
    {
        if (is_int($value)) {
            $s = (string) $value;
        } elseif (is_float($value)) {
            if (!is_finite($value)) {
                throw new RideBuilderException("{$field} must be a positive number", retryable: false);
            }
            $s = (string) $value; // PHP's float->string uses `precision` (14) → clean for money
        } else {
            $s = trim($value);
        }

        if (!is_numeric($s) || (float) $s <= 0) {
            throw new RideBuilderException("{$field} must be a positive number", retryable: false);
        }
        if (preg_match('/^\d+(\.\d{1,2})?$/', $s) !== 1) {
            throw new RideBuilderException("{$field} must have at most 2 decimal places", retryable: false);
        }
        return (float) $s;
    }

    /** 250 * 2^(attempt-1) ms + up to 100 ms jitter — identical to the Node/.NET/Python backoff. */
    private static function backoffMs(int $attempt): float
    {
        return 250 * (2 ** ($attempt - 1)) + random_int(0, 99);
    }

    private static function classify(int $status): string
    {
        if ($status >= 200 && $status < 300) {
            return 'success';
        }
        if ($status >= 500 || $status === 429) {
            return 'retry';
        }
        return 'terminal';
    }

    private static function errorCode(Response $res): ?string
    {
        $body = $res->json();
        if (is_array($body) && isset($body['error']) && is_string($body['error'])) {
            return $body['error'];
        }
        return null;
    }
}
