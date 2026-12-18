<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ports;

/** Runs a callable in one database transaction: commit on return, roll back and rethrow on an exception. */
interface TransactionRunner
{
    /**
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    public function run(callable $fn): mixed;
}
