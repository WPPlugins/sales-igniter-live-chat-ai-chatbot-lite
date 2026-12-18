<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent;

use Closure;
use Silc\Vendor\SalesIgniter\ConversationCore\Sources\Trust;

/**
 * Ready-made answer reviews for `AiOptions::$review`.
 *
 * `uncitedAmounts()`: an answer may only state a money amount ($, €, £, or a number followed by USD/EUR/GBP/dollars)
 * whose number appears in the knowledge or the context it was given (the platform's price facts). Anything else is
 * a guess, and a guessed price becomes a promise: the answer is blocked and handed to a person. Since 0.4 (safety layer
 * 6) sections whose trust never quotes prices (`Trust::quotesPrices`: another site's single page) don't count as a
 * source of amounts.
 */
final class AnswerReview
{
    public const AMOUNT = '/(?:[$€£]\s?(\d[\d,]*(?:\.\d+)?))|(?:(\d[\d,]*(?:\.\d+)?)\s?(?:USD|EUR|GBP|dollars?|euros?|pounds?)\b)/iu';

    /** @return Closure(string, TurnResult, PromptParts): ?string */
    public static function uncitedAmounts(): Closure
    {
        return static function (string $text, TurnResult $result, PromptParts $prompt): ?string {
            $amounts = self::amounts($text);
            if ($amounts === []) {
                return null;
            }
            $given = $prompt->context;
            foreach ($prompt->knowledge as $k) {
                if (is_string($k['trust'] ?? null) && ! Trust::quotesPrices($k['trust'])) {
                    continue;
                }
                $given .= "\n" . (is_scalar($k['heading'] ?? null) ? (string) $k['heading'] : '') . "\n" . (is_scalar($k['text'] ?? null) ? (string) $k['text'] : '');
            }
            foreach ($result->toolCalls as $call) {
                $given .= "\n" . (string) json_encode($call['result']);
            }
            $known = self::numbers($given);
            $missing = array_values(array_filter($amounts, static fn (string $n): bool => ! isset($known[$n])));

            return $missing === [] ? null : 'a price the sources do not give (' . implode(', ', array_slice($missing, 0, 3)) . ')';
        };
    }

    /** @return list<string> the money amounts in a text, as normalised numbers ("1299", "49.5") */
    public static function amounts(string $text): array
    {
        $out = [];
        if (preg_match_all(self::AMOUNT, $text, $m, PREG_SET_ORDER) > 0) {
            foreach ($m as $match) {
                $n = ($match[1] ?? '') !== '' ? $match[1] : ($match[2] ?? '');
                if ($n !== '') {
                    $out[] = self::normalise($n);
                }
            }
        }

        return array_values(array_unique($out));
    }

    /** @return array<string, true> every number in a text, normalised */
    public static function numbers(string $text): array
    {
        $out = [];
        if (preg_match_all('/\d[\d,]*(?:\.\d+)?/', $text, $m) > 0) {
            foreach ($m[0] as $n) {
                $out[self::normalise($n)] = true;
            }
        }

        return $out;
    }

    private static function normalise(string $n): string
    {
        $n = str_replace(',', '', $n);
        if (str_contains($n, '.')) {
            $n = rtrim(rtrim($n, '0'), '.');
        }

        return $n === '' ? '0' : $n;
    }
}
