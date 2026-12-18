<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Data;

use RuntimeException;

/** A database error from a query the plugin ran (wpdb's own output is suppressed). */
final class DbError extends RuntimeException
{
}
