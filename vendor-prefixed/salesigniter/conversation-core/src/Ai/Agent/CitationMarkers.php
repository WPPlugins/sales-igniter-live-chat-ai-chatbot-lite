<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent;

/**
 * Our citation format for models without native citations: [[cite:DOCID#SECTION]]. Each marker is checked against
 * the knowledge given with the request (the doc and section must be there and share a key word with the sentence),
 * turned into a source chip, and removed from the text. Validity = valid ÷ all markers (an eval gate).
 */
final class CitationMarkers
{
    public const PATTERN = '/\s?\[\[\s*cite\s*:\s*(\d+)\s*#\s*(\d+)\s*\]\]/i';

    private const STOP = ['this', 'that', 'with', 'your', 'from', 'have', 'when', 'then', 'they', 'them', 'will', 'into', 'also', 'only', 'what', 'which', 'there', 'their', 'about'];

    /** @var array<string, array<string, mixed>> "doc#section" => knowledge row */
    private array $index = [];

    /** @param list<array<string, mixed>> $knowledge the request's knowledge rows */
    public function __construct(array $knowledge)
    {
        foreach ($knowledge as $k) {
            $this->index[(int) (is_numeric($k['doc_id'] ?? null) ? $k['doc_id'] : 0) . '#' . (int) (is_numeric($k['section'] ?? null) ? $k['section'] : 0)] = $k;
        }
    }

    /** @return array{text: string, citations: list<array<string, mixed>>, valid: int, invalid: int} */
    public function parse(string $text): array
    {
        $citations = [];
        $valid = 0;
        $invalid = 0;
        $seen = [];
        if (preg_match_all(self::PATTERN, $text, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) > 0) {
            foreach ($m as $match) {
                $key = (int) $match[1][0] . '#' . (int) $match[2][0];
                $s = $this->index[$key] ?? null;
                $sentence = $this->sentenceBefore($text, (int) $match[0][1]);
                $heading = is_scalar($s['heading'] ?? null) ? (string) $s['heading'] : '';
                $body = is_scalar($s['text'] ?? null) ? (string) $s['text'] : '';
                if ($s !== null && $this->related($sentence, $heading . ' ' . $body)) {
                    $valid++;
                    if (! isset($seen[$key])) {
                        $seen[$key] = true;
                        $citations[] = [
                            'doc_id' => (int) $match[1][0],
                            'section' => (int) $match[2][0],
                            'title' => is_scalar($s['title'] ?? null) ? (string) $s['title'] : '',
                            'heading' => $heading,
                            'url' => is_scalar($s['url'] ?? null) ? (string) $s['url'] : '',
                            'cited_text' => mb_substr($sentence, 0, 200),
                        ];
                    }
                } else {
                    $invalid++;
                }
            }
        }
        $clean = (string) preg_replace(self::PATTERN, '', $text);
        $clean = (string) preg_replace('/[ \t]+([.,;:!?])/', '$1', $clean);

        return ['text' => trim($clean), 'citations' => $citations, 'valid' => $valid, 'invalid' => $invalid];
    }

    private function sentenceBefore(string $text, int $offset): string
    {
        $before = mb_substr(substr($text, 0, $offset), -400);
        $parts = preg_split('/(?<=[.!?\n])\s+/', (string) preg_replace(self::PATTERN, '', $before)) ?: [];
        $last = trim((string) end($parts));

        return $last !== '' ? $last : trim($before);
    }

    /** At least one meaningful word (4+ letters, not a stop word) in common, or a very short sentence. */
    private function related(string $sentence, string $section): bool
    {
        $words = static fn (string $t): array => array_unique(array_filter(
            preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($t)) ?: [],
            static fn (string $w): bool => mb_strlen($w) >= 4 && ! in_array($w, self::STOP, true)
        ));
        $a = $words($sentence);
        if (count($a) <= 2) {
            return true;
        }

        return count(array_intersect($a, $words($section))) > 0;
    }
}
