<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Support;

use Silc\Vendor\SalesIgniter\ConversationCore\Ports\SecretProvider;

/** Derives purpose-bound keys from the platform's master secret with HKDF-SHA256 (labels `conversation-core:*`). */
final class Keys
{
    public const LINKS = 'conversation-core:links';

    public const CODES = 'conversation-core:codes';

    public const REPLY_TOKENS = 'conversation-core:reply-tokens';

    public const THREAD_SIGNATURE = 'conversation-core:thread-signature';

    public function __construct(private readonly SecretProvider $secrets)
    {
    }

    public function derive(string $label): string
    {
        $master = $this->secrets->masterSecret();
        if (strlen($master) < 16) {
            throw new \LogicException('The master secret is too short (at least 16 bytes).');
        }

        return hash_hkdf('sha256', $master, 32, $label);
    }

    public function hmac(string $label, string $data): string
    {
        return hash_hmac('sha256', $data, $this->derive($label));
    }
}
