<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Routing;

/**
 * The system message texts. Platforms override any of them through `Config::$texts` (key => text); `{name}` and
 * other `{placeholders}` are filled from the message data.
 */
final class Texts
{
    public const DEFAULTS = [
        'asked_for_person' => 'Asked for a person from the team.',
        'nobody_available' => "We'll reply by email.",
        'nobody_available_no_email' => "We'll reply here in this chat, so please check back.",
        'joined' => '{name} joined.',
        'assigned' => 'Assigned to {name}.',
        'unassigned' => 'Unassigned.',
        'assistant_back' => 'The assistant is back.',
        'handback_note' => 'Hand-back note from {name}: {note}',
        'live_wait_expired' => "Nobody from the team could join in time. We'll reply by email.",
        'live_wait_expired_no_email' => "Nobody from the team could join in time. We'll reply here in this chat, so please check back.",
        'ai_step_in' => '{name} is busy right now, so our AI assistant is helping in the meantime. {name} can still join.',
        'ai_step_in_team' => 'The team is busy right now, so our AI assistant is helping in the meantime. A person can still join.',
        'ai_step_in_waiting' => 'Nobody joined in time, so the AI assistant is helping while they wait for a person.',
        'closed' => 'The chat was closed.',
        'snoozed' => 'Snoozed.',
    ];

    /** @param array<string, string> $overrides */
    public function __construct(private readonly array $overrides = [])
    {
    }

    /** @param array<string, scalar|null> $data */
    public function get(string $key, array $data = []): string
    {
        $text = $this->overrides[$key] ?? self::DEFAULTS[$key] ?? $key;
        foreach ($data as $name => $value) {
            $text = str_replace('{' . $name . '}', (string) $value, $text);
        }

        return $text;
    }
}
