<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent;

/**
 * The model asks for a person with `[[HANDOFF: reason]]` (refunds and billing, bugs, a request for a person, no
 * answer in the sources, an upset visitor). The marker is removed from the text; the platform offers or starts the
 * hand-over (`ConversationService::askForPerson`).
 */
final class Handoff
{
    public const RULES = <<<'TXT'
Handing over
- When the visitor needs a person (refunds, billing, licence or account changes, discounts, a bug, they ask for a
  person, the sources don't answer it, or they are upset), say so in one short sentence and end your answer with
  [[HANDOFF: reason]], where reason is a few plain words for the team. Never promise what the team will decide.
TXT;

    /** @return array{0: string, 1: ?string} the text without markers, and the first reason (null: no hand-over) */
    public static function extract(string $text): array
    {
        $reason = null;
        if (preg_match('/\[\[\s*handoff\s*:\s*([^\]]*)\]\]/i', $text, $m) === 1) {
            $reason = trim($m[1]) !== '' ? mb_substr(trim($m[1]), 0, 200) : 'asked for a person';
        }
        $clean = (string) preg_replace('/\s?\[\[\s*handoff\s*:[^\]]*\]\]/i', '', $text);

        return [trim($clean), $reason];
    }
}
