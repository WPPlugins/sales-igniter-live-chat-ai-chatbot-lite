<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ports;

use DateTimeImmutable;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Conversation;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\DeliveredVia;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Delivery;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Message;

/**
 * Conversations and their messages (CORE-SPEC §3). The store is dumb: the core generates public ids, references and
 * reply-token hashes and decides every state change; the store persists them. Contract: `Testing\Contract\ConversationStoreContract`.
 */
interface ConversationStore
{
    /** Inserts and returns the conversation with its id. */
    public function create(Conversation $conversation): Conversation;

    public function find(int $id): ?Conversation;

    /** Inside a transaction: reads and locks the row (SELECT … FOR UPDATE) so state changes serialise. */
    public function findForUpdate(int $id): ?Conversation;

    public function findByPublicId(string $publicId): ?Conversation;

    public function findByRef(string $ref): ?Conversation;

    /** The conversation whose reply token has this prefix and sha256 hash. */
    public function findByReplyToken(string $prefix, string $hash): ?Conversation;

    /** The conversation holding a message (ours or inbound) with this email Message-ID (without angle brackets). */
    public function findByEmailMessageId(string $messageId): ?Conversation;

    public function refExists(string $ref): bool;

    /** Writes every core column of an existing conversation and returns it as stored. */
    public function update(Conversation $conversation): Conversation;

    /**
     * Appends a message with the next `seq` of its conversation (1, 2, 3… gap-free and unique, also under
     * concurrent appends from two processes), sets the conversation's `last_message_at` to the message's
     * `created_at`, and returns the stored message with its id and seq. The `seq` passed in is ignored.
     */
    public function appendMessage(Message $message): Message;

    public function findMessage(int $id): ?Message;

    public function findMessageBySeq(int $conversationId, int $seq): ?Message;

    /** @return list<Message> messages with seq > $afterSeq, ordered by seq, at most $limit */
    public function messages(int $conversationId, int $afterSeq = 0, int $limit = 500): array;

    public function lastSeq(int $conversationId): int;

    /** Writes a message's mutable fields: audience, meta, delivery, delivered_via, read_at, email ids, inbound id. */
    public function updateMessage(Message $message): Message;

    /** @param list<int> $seqs */
    public function setDelivery(int $conversationId, array $seqs, Delivery $delivery, ?DeliveredVia $via = null): void;

    /** @return list<Conversation> conversations with `email_due_at <= $now`, earliest first */
    public function dueDigests(DateTimeImmutable $now, int $limit = 50): array;

    /** @return list<Conversation> conversations with `transcript_due_at <= $now`, earliest first (0.2) */
    public function dueTranscripts(DateTimeImmutable $now, int $limit = 50): array;

    /** @return list<Conversation> open, unassigned conversations with `live_wait_until <= $now`, earliest first */
    public function expiredLiveWaits(DateTimeImmutable $now, int $limit = 50): array;

    /**
     * @return list<Conversation> open conversations with `ai_step_in_at <= $now` (the AI step-in is due), earliest
     *         first (0.3)
     */
    public function dueAiStepIns(DateTimeImmutable $now, int $limit = 50): array;

    /** @return list<Conversation> a contact's conversations, newest message first */
    public function forContact(int $contactId, int $limit = 50): array;

    /** @return list<Conversation> conversations a device started (`origin_device_id`), newest message first */
    public function forDevice(int $deviceId, int $limit = 50): array;
}
