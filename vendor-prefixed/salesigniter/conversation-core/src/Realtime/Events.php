<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Realtime;

use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Conversation;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Message;
use Silc\Vendor\SalesIgniter\ConversationCore\Ports\RealtimePublisher;

/**
 * The realtime events the core emits (CORE-SPEC §9): ids, sequence numbers and states, never message text. A
 * message event carries its audience so a platform can drop non-public events for contact subscribers.
 */
final class Events
{
    public const OPERATORS = 'operators';

    public function __construct(private readonly RealtimePublisher $publisher)
    {
    }

    public static function conversationChannel(string $publicId): string
    {
        return 'conversation.' . $publicId;
    }

    public function messageCreated(Conversation $conversation, Message $message): void
    {
        $this->publisher->publish(self::conversationChannel($conversation->publicId), 'message.created', [
            'seq' => $message->seq,
            'author' => $message->author->value,
            'channel' => $message->channel->value,
            'audience' => $message->audience->value,
        ]);
        $this->conversationChanged($conversation);
    }

    public function statusChanged(Conversation $conversation): void
    {
        $this->publisher->publish(self::conversationChannel($conversation->publicId), 'status.changed', [
            'status' => $conversation->status->value,
            'handler' => $conversation->handler->value,
        ]);
        $this->conversationChanged($conversation);
    }

    public function deliveryChanged(Conversation $conversation, int $seq, string $delivery): void
    {
        $this->publisher->publish(self::conversationChannel($conversation->publicId), 'delivery.changed', [
            'seq' => $seq,
            'delivery' => $delivery,
        ]);
    }

    /** Ephemeral (never stored by the platform's outbox): who is typing, plus the contact's preview for operators. */
    public function typing(Conversation $conversation, string $who, ?string $preview = null): void
    {
        $payload = ['who' => $who];
        if ($who === 'contact' && $preview !== null) {
            $payload['preview'] = $preview;
        }
        $this->publisher->publish(self::conversationChannel($conversation->publicId), 'typing', $payload);
    }

    public function conversationChanged(Conversation $conversation): void
    {
        $this->publisher->publish(self::OPERATORS, 'conversation.changed', [
            'id' => $conversation->publicId,
            'status' => $conversation->status->value,
            'handler' => $conversation->handler->value,
            'last_channel' => $conversation->lastChannel->value,
        ]);
    }

    public function emailReceived(Conversation $conversation, bool $senderVerified, bool $flagged): void
    {
        $this->publisher->publish(self::OPERATORS, 'email.received', [
            'conversation' => $conversation->publicId,
            'sender_verified' => $senderVerified,
            'flagged' => $flagged,
        ]);
    }

    public function escalationCreated(Conversation $conversation, string $kind, ?string $id = null): void
    {
        $this->publisher->publish(self::OPERATORS, 'escalation.created', [
            'id' => $id,
            'conversation' => $conversation->publicId,
            'kind' => $kind,
        ]);
    }
}
