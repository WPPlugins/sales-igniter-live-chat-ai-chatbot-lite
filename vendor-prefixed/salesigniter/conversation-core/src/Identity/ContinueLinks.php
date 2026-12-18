<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Identity;

use DateTimeImmutable;
use Silc\Vendor\Psr\Clock\ClockInterface;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Ids;
use Silc\Vendor\SalesIgniter\ConversationCore\Support\Base64Url;
use Silc\Vendor\SalesIgniter\ConversationCore\Support\Keys;

/**
 * Signed Continue-in-chat tokens (CORE-SPEC §5.3): base64url of `v1.{conversation}.{contact}.{exp}.{nonce}.{mac}`,
 * the mac being HMAC-SHA256 (first 32 hex characters) under the `links` key. Valid `continue_ttl_days`; opening one
 * gives the device a link grant for that conversation only. Revocation (deleted conversation, blocked contact) is
 * checked by the caller when it looks them up.
 */
final class ContinueLinks
{
    private const VERSION = 'v1';

    public function __construct(
        private readonly Keys $keys,
        private readonly ClockInterface $clock,
        private readonly int $ttlDays = 7,
    ) {
    }

    public function create(string $conversationPublicId, string $contactPublicId, ?DateTimeImmutable $now = null): string
    {
        $now ??= $this->clock->now();
        $payload = implode('.', [self::VERSION, $conversationPublicId, $contactPublicId, (string) $now->modify('+' . $this->ttlDays . ' days')->getTimestamp(), Ids::random(8)]);

        return Base64Url::encode($payload . '.' . $this->mac($payload));
    }

    public function verify(string $token): ?LinkClaims
    {
        if (strlen($token) > 400) {
            return null;
        }
        $raw = Base64Url::decode($token);
        if ($raw === null) {
            return null;
        }
        $parts = explode('.', $raw);
        if (count($parts) !== 6 || $parts[0] !== self::VERSION) {
            return null;
        }
        [$version, $conversation, $contact, $exp, $nonce, $mac] = $parts;
        $payload = implode('.', [$version, $conversation, $contact, $exp, $nonce]);
        if (! hash_equals($this->mac($payload), $mac) || ! ctype_digit($exp)) {
            return null;
        }
        $expiresAt = (new DateTimeImmutable('@' . $exp))->setTimezone(new \DateTimeZone('UTC'));
        if ($expiresAt <= $this->clock->now()) {
            return null;
        }

        return new LinkClaims($conversation, $contact, $expiresAt);
    }

    private function mac(string $payload): string
    {
        return substr($this->keys->hmac(Keys::LINKS, $payload), 0, 32);
    }
}
