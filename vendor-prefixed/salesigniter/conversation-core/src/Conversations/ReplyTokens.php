<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Conversations;

use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Conversation;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Ids;
use Silc\Vendor\SalesIgniter\ConversationCore\Support\Keys;

/**
 * Per-conversation reply tokens (`support+c-{token}@…`). The token is derived from the conversation's public id with
 * the `reply-tokens` key, so it never needs storing: the store keeps only its sha256 and a 4-character prefix for
 * lookup (CORE-SPEC §4.1). If the master secret changes, new emails carry a new token and the stored hash is
 * replaced; replies to older emails still thread by Message-ID or the subject reference.
 */
final class ReplyTokens
{
    public function __construct(private readonly Keys $keys)
    {
    }

    public function tokenFor(string $conversationPublicId): string
    {
        $mac = hash_hmac('sha256', $conversationPublicId, $this->keys->derive(Keys::REPLY_TOKENS), true);
        $token = '';
        for ($i = 0; $i < Ids::REPLY_TOKEN_LENGTH; $i++) {
            $token .= Ids::ALPHABET[ord($mac[$i]) & 31];
        }

        return $token;
    }

    /** The conversation with its token columns set for the current key. */
    public function apply(Conversation $conversation): Conversation
    {
        $token = $this->tokenFor($conversation->publicId);

        return $conversation->with([
            'replyTokenHash' => Ids::tokenHash($token),
            'replyTokenPrefix' => Ids::tokenPrefix($token),
        ]);
    }

    public function isCurrent(Conversation $conversation): bool
    {
        return $conversation->replyTokenHash === Ids::tokenHash($this->tokenFor($conversation->publicId));
    }
}
