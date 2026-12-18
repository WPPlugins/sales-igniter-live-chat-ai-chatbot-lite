<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Support;

use Silc\Vendor\Psr\Log\AbstractLogger;
use Silc\Vendor\Psr\Log\LogLevel;
use Stringable;

/**
 * The core's logger: warnings and worse go to the PHP error log (`silc:` prefix); everything goes there when
 * WP_DEBUG is on. Context values are summarised, never dumped (they can hold addresses).
 */
final class WpLogger extends AbstractLogger
{
    private const SERIOUS = [LogLevel::EMERGENCY, LogLevel::ALERT, LogLevel::CRITICAL, LogLevel::ERROR, LogLevel::WARNING];

    public function log($level, string|Stringable $message, array $context = []): void
    {
        if (! in_array($level, self::SERIOUS, true) && ! (defined('WP_DEBUG') && WP_DEBUG)) {
            return;
        }
        $keys = $context === [] ? '' : ' [' . implode(', ', array_map('strval', array_keys($context))) . ']';
        error_log('silc: ' . $level . ': ' . $message . $keys); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
    }
}
