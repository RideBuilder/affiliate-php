<?php

declare(strict_types=1);

namespace RideBuilder\Affiliate;

/**
 * Framework-free capture helpers — turn an incoming request into a validated click_id (or null). Every
 * helper enforces ref == "ridebuilder" and the UUID-v4 click_id, the same rules the browser snippet uses.
 */
final class Capture
{
    /** Read a validated click_id from a raw URL (absolute or relative like `/landing?...`). */
    public static function fromUrl(string $url): ?string
    {
        if ($url === '') {
            return null;
        }
        $query = parse_url($url, PHP_URL_QUERY);
        if (!is_string($query) || $query === '') {
            return null;
        }
        parse_str($query, $params);
        return self::fromQuery($params);
    }

    /** Read a validated click_id from a decoded query map. */
    public static function fromQuery(array $query): ?string
    {
        if (($query['ref'] ?? null) !== ClickId::REF) {
            return null;
        }
        $clickId = $query['click_id'] ?? null;
        return ClickId::isValid($clickId) ? $clickId : null;
    }

    /** Recover the click_id from the `ridebuilder_attribution` cookie the browser snippet set. */
    public static function fromCookieHeader(?string $cookieHeader): ?string
    {
        if ($cookieHeader === null || $cookieHeader === '') {
            return null;
        }
        $raw = self::parseCookieHeader($cookieHeader)[ClickId::COOKIE_NAME] ?? null;
        if ($raw === null || $raw === '') {
            return null;
        }
        return self::parseAttributionCookie($raw)?->clickId;
    }

    /**
     * Read a validated click_id off a forwarding header (case-insensitive; default `X-RideBuilder-Click-Id`).
     * Paves the decoupled path where a separate frontend forwards the click_id to your backend.
     *
     * @param array<string,string|array<string>> $headers
     */
    public static function fromHeaders(array $headers, string $name = 'X-RideBuilder-Click-Id'): ?string
    {
        $target = strtolower($name);
        foreach ($headers as $key => $value) {
            if (strtolower((string) $key) === $target) {
                $val = is_array($value) ? ($value[0] ?? null) : $value;
                return ClickId::isValid($val) ? $val : null;
            }
        }
        return null;
    }

    /** Parse the raw `ridebuilder_attribution` cookie value (URL-encoded JSON the snippet wrote). */
    public static function parseAttributionCookie(string $rawValue): ?Attribution
    {
        $parsed = json_decode(rawurldecode($rawValue), true);
        if (
            is_array($parsed)
            && ClickId::isValid($parsed['click_id'] ?? null)
            && ($parsed['ref'] ?? null) === ClickId::REF
        ) {
            return new Attribution($parsed['click_id'], $parsed['ref'], $parsed['clicked_at'] ?? null);
        }
        return null;
    }

    /** Split a Cookie header ("a=1; b=2") into a name=>value map (first '=' separates). */
    public static function parseCookieHeader(string $cookieHeader): array
    {
        $out = [];
        foreach (explode(';', $cookieHeader) as $part) {
            $i = strpos($part, '=');
            if ($i !== false && $i > 0) {
                $out[trim(substr($part, 0, $i))] = trim(substr($part, $i + 1));
            }
        }
        return $out;
    }
}
