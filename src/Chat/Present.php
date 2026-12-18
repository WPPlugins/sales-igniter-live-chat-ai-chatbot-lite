<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Chat;

use DateTimeInterface;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Author;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Conversation;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Message;

/**
 * How records look in REST responses. Text is returned raw and escaped by the clients (Preact and React escape by
 * default); no HTML from visitors or operators is ever sent as HTML.
 */
final class Present
{
    public const AI_NAME = 'AI assistant';

    /** Seen this recently counts as here now. */
    public const ONLINE_SECONDS = 90;

    public static function time(?DateTimeInterface $at): ?string
    {
        return $at?->format('Y-m-d\TH:i:s\Z');
    }

    public static function initials(string $name): string
    {
        // "Visitor 7F3A" → "7F", like the mockups
        if (preg_match('/^Visitor ([0-9A-Z]{4})$/', $name, $m) === 1) {
            return substr($m[1], 0, 2);
        }
        $words = preg_split('/[\s._@-]+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $letters = '';
        foreach (array_slice($words, 0, 2) as $word) {
            $letters .= mb_strtoupper(mb_substr($word, 0, 1));
        }

        return $letters !== '' ? $letters : '?';
    }

    /** A stable colour slot (0–5) for an avatar, from any id. */
    public static function tone(string $seed): int
    {
        return (int) (hexdec(substr(md5($seed), 0, 4)) % 6);
    }

    /** "Visitor 7F3A" for people without a name. */
    public static function visitorLabel(string $publicId): string
    {
        /* translators: %s: text filled in by the plugin. */
        return sprintf(__('Visitor %s', 'sales-igniter-live-chat-ai-chatbot-lite'), substr(strtoupper($publicId), -4));
    }

    /**
     * A message as the visitor sees it (public audience only; the caller filters).
     *
     * @param list<array<string, mixed>> $attachments
     * @return array<string, mixed>
     */
    public static function messageForVisitor(Message $m, array $attachments = []): array
    {
        return [
            'seq' => $m->seq,
            'author' => $m->author->value,
            'name' => self::authorName($m),
            'initials' => $m->author === Author::Operator ? self::initials(self::authorName($m) ?? '') : null,
            'text' => $m->bodyText,
            'channel' => $m->channel->value,
            'at' => self::time($m->createdAt),
            'attachments' => $attachments,
            'sources' => $m->author === Author::Ai ? self::sources($m->meta['citations'] ?? null) : [],
        ] + self::extras($m);
    }

    /**
     * What an extension adds to a message.
     *
     * @return array<string, mixed>
     */
    private static function extras(Message $m): array
    {
        return (array) apply_filters('silc_message_extras', [], $m);
    }

    /**
     * The docs an AI answer used, as links (title › heading). Only web addresses; at most 5.
     *
     * @return list<array{title: string, heading: string, url: string}>
     */
    public static function sources(mixed $citations): array
    {
        $out = [];
        $seen = [];
        foreach (is_array($citations) ? $citations : [] as $c) {
            $url = is_array($c) && is_string($c['url'] ?? null) ? $c['url'] : '';
            if (! preg_match('#^https?://#i', $url) || isset($seen[$url])) {
                continue;
            }
            $seen[$url] = true;
            $out[] = ['title' => (string) ($c['title'] ?? ''), 'heading' => (string) ($c['heading'] ?? ''), 'url' => $url];
            if (count($out) === 5) {
                break;
            }
        }

        return $out;
    }

    /**
     * What operators see about an AI answer: model, cost, timing, sources, hand-over, a blocked draft, errors.
     *
     * @param array<string, mixed> $meta
     * @return array<string, mixed>
     */
    public static function aiMeta(array $meta): array
    {
        $usage = is_array($meta['usage'] ?? null) ? $meta['usage'] : [];

        return [
            'model' => isset($meta['model']) ? (string) $meta['model'] : null,
            'modelName' => isset($meta['model']) ? \SalesIgniter\LiveChat\Ai\Models::label((string) $meta['model']) : null,
            'costUsd' => isset($meta['cost_usd']) ? round((float) $meta['cost_usd'], 6) : null,
            'tokens' => $usage !== [] ? ['in' => (int) ($usage['input'] ?? 0), 'out' => (int) ($usage['output'] ?? 0)] : null,
            'ttftMs' => isset($meta['ttft_ms']) ? (int) $meta['ttft_ms'] : null,
            'durationMs' => isset($meta['duration_ms']) ? (int) $meta['duration_ms'] : null,
            'sources' => self::sources($meta['citations'] ?? null),
            'handoff' => isset($meta['handoff']) ? (string) $meta['handoff'] : null,
            'blocked' => isset($meta['blocked']) ? (string) $meta['blocked'] : null,
            'blockedText' => isset($meta['blocked_text']) ? (string) $meta['blocked_text'] : null,
            'fellBack' => ! empty($meta['fell_back']),
            'error' => isset($meta['error']) ? (string) $meta['error'] : null,
            'review' => isset($meta['review']) ? (string) $meta['review'] : null,
        ];
    }

    /**
     * A message as operators see it (every audience, delivery state, AI meta).
     *
     * @param list<array<string, mixed>> $attachments
     * @return array<string, mixed>
     */
    public static function messageForOperator(Message $m, array $attachments = []): array
    {
        $meta = $m->meta;

        return [
            'id' => $m->id,
            'seq' => $m->seq,
            'author' => $m->author->value,
            'authorId' => $m->authorId,
            'name' => self::authorName($m),
            'text' => $m->bodyText,
            'channel' => $m->channel->value,
            'audience' => $m->audience->value,
            'delivery' => $m->delivery->value,
            'deliveredVia' => $m->deliveredVia?->value,
            'readAt' => self::time($m->readAt),
            'at' => self::time($m->createdAt),
            'flag' => $m->flag(),
            // a message with likely secrets (`flagged`, then `moved` or `kept`); kinds only, never a value
            'secrets' => $m->secretsState(),
            'sendAs' => isset($meta['send_as']) ? (string) $meta['send_as'] : null,
            'ai' => $m->author === Author::Ai ? self::aiMeta($meta) : null,
            'system' => $m->author === Author::System ? (isset($meta['key']) ? (string) $meta['key'] : null) : null,
            'reminder' => ($meta['key'] ?? null) === 'reminder_set' && isset($meta['due']) ? ['due' => (string) $meta['due'], 'by' => (string) ($meta['by'] ?? ''), 'note' => (string) ($meta['note'] ?? '')] : null,
            'attachments' => $attachments,
            'email' => $m->inboundId !== null || isset($meta['from']) ? [
                'original' => $m->inboundId !== null,
                'from' => isset($meta['from']) ? (string) $meta['from'] : null,
                'verified' => ! empty($meta['sender_verified']),
                'replyCut' => ! empty($meta['reply_cut']),
                'subject' => isset($meta['subject']) ? (string) $meta['subject'] : null,
                'dropped' => isset($meta['attachments_dropped']) && is_array($meta['attachments_dropped']) ? array_values($meta['attachments_dropped']) : [],
            ] : null,
        ] + self::extras($m);
    }

    public static function authorName(Message $m): ?string
    {
        return match ($m->author) {
            Author::Ai => self::AI_NAME,
            Author::Operator => isset($m->meta['author_name']) ? (string) $m->meta['author_name'] : __('Support', 'sales-igniter-live-chat-ai-chatbot-lite'),
            default => null,
        };
    }

    /**
     * The conversation as the visitor sees it.
     *
     * @param array<string, mixed> $extra WordPress-only columns (operator_last_read_seq) and computed values
     * @return array<string, mixed>
     */
    public static function conversationForVisitor(Conversation $c, array $extra = []): array
    {
        return [
            'id' => $c->publicId,
            'ref' => $c->ref,
            'status' => $c->status->value,
            'handler' => $c->handler->value,
            'agent' => $extra['agent'] ?? null,
            'seenUpto' => (int) ($extra['operator_last_read_seq'] ?? 0),
            'readUpto' => $c->contactLastReadSeq,
            'unread' => (int) ($extra['unread'] ?? 0),
            'preview' => $extra['preview'] ?? null,
            'lastMessageAt' => self::time($c->lastMessageAt ?? $c->createdAt),
            'liveWait' => $c->liveWaitUntil !== null,
            // the AI stepped in for a person who didn't reply in time: the widget asks it for the answer
            'aiHelping' => $c->aiSteppedIn && $c->status === \Silc\Vendor\SalesIgniter\ConversationCore\Domain\Status::Open,
            'offerPerson' => (bool) ($extra['offerPerson'] ?? false),
            // asked for a person and nobody can answer live: the widget asks for an email (ReplyLater)
            'replyLater' => (bool) ($extra['replyLater'] ?? false),
            'rating' => $extra['rating'] ?? null,
            'canRate' => (bool) ($extra['canRate'] ?? false),
            // the visitor's call-back request still waiting: {when, phone} (their own number, from this chat)
            'callback' => $extra['callback'] ?? null,
        ];
    }
}
