<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent;

/**
 * Hides our `[[cite:…]]` and `[[HANDOFF: …]]` markers from the live text stream: they become source chips and a
 * hand-over at the end. A marker split across deltas is held back until it closes (at most 60 characters).
 */
final class MarkerStreamFilter
{
    public const PATTERN = '/\s?\[\[\s*(?:cite|handoff)\s*:[^\]]*\]\]/i';

    private string $held = '';

    public function push(string $chunk): string
    {
        $buf = (string) preg_replace(self::PATTERN, '', $this->held . $chunk);
        $this->held = '';
        $open = strrpos($buf, '[[');
        if ($open === false && str_ends_with($buf, '[')) {
            $open = strlen($buf) - 1;
        }
        if ($open !== false && strpos($buf, ']]', $open) === false && strlen($buf) - $open < 60) {
            while ($open > 0 && ($buf[$open - 1] === ' ' || $buf[$open - 1] === "\t")) {
                $open--; // the space before a marker goes with it
            }
            $this->held = substr($buf, $open);
            $buf = substr($buf, 0, $open);
        }

        return $buf;
    }

    public function flush(): string
    {
        $out = (string) preg_replace(self::PATTERN, '', $this->held);
        $this->held = '';

        return $out;
    }
}
