<?php

declare(strict_types=1);

namespace VPNDetection\Symfony;

use Psr\Log\LoggerInterface;

/**
 * @internal
 *
 * Where the middleware's error-level messages go: the app's `logger` service, so a
 * `quota_exceeded` carrying an answer reaches whatever channel the app already watches.
 */
final class Loggers
{
    /** @return (\Closure(string): void)|null Null leaves the middleware to PHP's error log. */
    public static function error(?LoggerInterface $logger): ?\Closure
    {
        return $logger === null
            ? null
            : static function (string $message) use ($logger): void {
                $logger->error("[vpndetection] {$message}");
            };
    }
}
