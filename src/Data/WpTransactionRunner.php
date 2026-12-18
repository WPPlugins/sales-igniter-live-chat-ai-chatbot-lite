<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Data;

use Silc\Vendor\SalesIgniter\ConversationCore\Ports\TransactionRunner;

/** The core's TransactionRunner on the plugin's `Db` (nested runs join the outer transaction). */
final class WpTransactionRunner implements TransactionRunner
{
    public function __construct(private readonly Db $db)
    {
    }

    public function run(callable $fn): mixed
    {
        return $this->db->transaction($fn);
    }
}
