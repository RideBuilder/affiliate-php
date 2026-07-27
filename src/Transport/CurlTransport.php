<?php

declare(strict_types=1);

namespace RideBuilder\Affiliate\Transport;

/** Default transport, backed by ext-curl (bundled with virtually every PHP) — zero Composer dependencies. */
final class CurlTransport implements Transport
{
    public function __construct(private readonly int $timeoutMs = 10000)
    {
    }

    public function send(string $method, string $url, array $headers, ?string $body): Response
    {
        $curlHeaders = [];
        foreach ($headers as $name => $value) {
            $curlHeaders[] = $name . ': ' . $value;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $curlHeaders,
            CURLOPT_TIMEOUT_MS => $this->timeoutMs,
            CURLOPT_CONNECTTIMEOUT_MS => $this->timeoutMs,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $responseBody = curl_exec($ch);
        if ($responseBody === false) {
            $error = curl_error($ch);
            // curl_close() is a no-op since PHP 8.0 (and deprecated in 8.5) — intentionally omitted.
            throw new TransportException($error !== '' ? $error : 'curl request failed');
        }

        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        return new Response($status, (string) $responseBody);
    }
}
