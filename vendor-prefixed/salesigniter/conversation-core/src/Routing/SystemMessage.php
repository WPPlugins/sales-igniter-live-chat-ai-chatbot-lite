<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Routing;

use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Audience;

/** A system line a transition adds to the conversation ("Sam joined.", "The assistant is back."). */
final class SystemMessage
{
    /** @param array<string, scalar|null> $data */
    public function __construct(
        public readonly string $key,
        public readonly string $text,
        public readonly Audience $audience = Audience::Public,
        public readonly array $data = [],
    ) {
    }
}
