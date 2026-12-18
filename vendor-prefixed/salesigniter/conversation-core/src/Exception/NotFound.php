<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Exception;

final class NotFound extends CoreException
{
    public static function conversation(int|string $id): self
    {
        return new self('Conversation not found: ' . $id);
    }

    public static function contact(int|string $id): self
    {
        return new self('Contact not found: ' . $id);
    }

    public static function device(int|string $id): self
    {
        return new self('Device not found: ' . $id);
    }
}
