<?php

declare(strict_types=1);

namespace RideBuilder\Affiliate\Transport;

/**
 * HTTP transport seam — the analog of the injected fetch (Node) / HttpClient (.NET). The client depends on
 * this interface, so tests inject a recording transport and apps can wrap their own PSR-18 client.
 */
interface Transport
{
    /**
     * Perform one HTTP request. Return a Response for ANY status (including 4xx/5xx); throw
     * TransportException only for network-level failures (connect/timeout).
     *
     * @param array<string,string> $headers name => value
     */
    public function send(string $method, string $url, array $headers, ?string $body): Response;
}
