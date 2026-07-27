<?php

declare(strict_types=1);

namespace RideBuilder\Affiliate;

/** Integration-protocol identity reported on register/heartbeat. */
final class Sdk
{
    public const TYPE = 'php_sdk';

    /** @var list<string> */
    public const DEFAULT_CAPABILITIES = ['click_capture', 'order_events', 'refund_events'];

    private const FALLBACK_VERSION = '0.1.0';

    /** Version from the installed Composer package metadata; falls back when run from source. */
    public static function version(): string
    {
        if (class_exists('\Composer\InstalledVersions')) {
            try {
                $v = \Composer\InstalledVersions::getPrettyVersion('ridebuilder/affiliate');
                if (is_string($v) && $v !== '') {
                    return ltrim($v, 'v');
                }
            } catch (\Throwable) {
                // not installed as a package
            }
        }

        return self::FALLBACK_VERSION;
    }
}
