<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent;

use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Audience;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Author;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Channel;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Message;

/**
 * A conversation's messages as the model's neutral history: the contact's messages (chat and email) as user turns,
 * the AI's own answers replayed (raw turns with tool calls when stored), a person's replies and system lines as app
 * events, "for the AI" lines as events. Private notes and flagged mail never reach the model.
 */
final class History
{
    /**
     * @param list<Message> $messages oldest first
     * @return list<array<string, mixed>>
     */
    public static function fromMessages(array $messages, int $limit = 60): array
    {
        $out = [];
        foreach ($messages as $m) {
            if ($m->audience === Audience::Internal || $m->channel === Channel::Note) {
                continue;
            }
            $text = $m->bodyText;
            if ($m->audience === Audience::Agent) {
                $out[] = ['role' => 'event', 'text' => $text];

                continue;
            }
            switch ($m->author) {
                case Author::Contact:
                    $out[] = ['role' => 'user', 'text' => $m->channel === Channel::Email ? '(sent by email) ' . $text : $text];
                    break;
                case Author::Ai:
                    $turns = is_array($m->meta['turns'] ?? null) ? $m->meta['turns'] : [];
                    if ($turns !== []) {
                        foreach ($turns as $t) {
                            if (is_array($t) && isset($t['role'])) {
                                $out[] = $t;
                            }
                        }
                    } else {
                        $out[] = ['role' => 'assistant', 'text' => $text];
                    }
                    break;
                case Author::Operator:
                    $name = is_string($m->meta['author_name'] ?? null) && $m->meta['author_name'] !== '' ? $m->meta['author_name'] : 'A team member';
                    $out[] = ['role' => 'event', 'text' => $name . ' from the team wrote to the visitor: ' . $text];
                    break;
                case Author::System:
                    $out[] = ['role' => 'event', 'text' => $text];
                    break;
            }
        }
        if (count($out) > $limit) {
            $out = array_slice($out, -$limit);
            // never start inside a tool round: drop leading tool results and assistant tool calls
            while ($out !== [] && in_array($out[0]['role'] ?? '', ['tool', 'assistant'], true)) {
                array_shift($out);
            }
        }

        return array_values($out);
    }
}
