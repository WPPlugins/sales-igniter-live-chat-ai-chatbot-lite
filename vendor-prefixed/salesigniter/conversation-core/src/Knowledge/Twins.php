<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Knowledge;

use Closure;

/**
 * Twins: the same doc on two websites (0.4; lifted from the WordPress live chat 1.1.0, where the 1a spike measured
 * all 12 rentalbookingsoftware.com ↔ salesigniterchat.com pairs). Text is compared as 5-word runs after the websites'
 * names are replaced by one placeholder, since the product name is often the only difference.
 * - Two docs are twins when ≥ 70% of the smaller one's 5-word runs are in the other (twins measured 84–99%, other
 *   pairs at most 29%). `detect()` finds them across websites, for the editor's marks.
 * - Two sections are twins when their headings match after the name change and ≥ 80% of their 5-word runs match.
 *   In an answer only one of two twin sections is passed (`HybridRetriever`): the copy on the visitor's website,
 *   else the better-ranked.
 */
final class Twins
{
    public const DOC_MIN = 0.7;

    public const SECTION_MIN = 0.8;

    /** Heading words (after names) the shorter heading must share with the longer one. */
    public const HEADING_MIN = 0.6;

    /** Doc fingerprints keep 1 in 4 runs (by hash), at most 400: enough to tell 70% from 30%, small in memory. */
    private const SAMPLE = 4;

    private const MAX_RUNS = 400;

    /** A doc whose sample keeps fewer runs than this is compared with all its runs (short pages). */
    private const MIN_SAMPLED = 8;

    /**
     * Names to replace, from website names and addresses: lower case, with and without "www.", 3+ characters,
     * longest first.
     *
     * @param list<string> $names
     * @return list<string>
     */
    public static function names(array $names): array
    {
        $out = [];
        foreach ($names as $name) {
            $name = mb_strtolower(trim($name));
            if (str_contains($name, '://')) {
                $host = (string) parse_url($name, PHP_URL_HOST);
                $name = $host;
            }
            $out[] = $name;
            $out[] = (string) preg_replace('/^www\./', '', $name);
        }
        $out = array_values(array_unique(array_filter($out, static fn (string $n): bool => mb_strlen($n) >= 3)));
        usort($out, static fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        return $out;
    }

    /**
     * Lower case, names replaced by "name", punctuation gone, single spaces.
     *
     * @param list<string> $names
     */
    public static function normalise(string $text, array $names): string
    {
        $text = mb_strtolower(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        foreach ($names as $name) {
            if (str_contains($text, $name)) {
                $text = (string) preg_replace('/(?<![\p{L}\p{N}])' . preg_quote($name, '/') . '(?![\p{L}\p{N}])/u', ' name ', $text);
            }
        }
        $text = (string) preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * The 5-word runs of a text, as hashes. `$sample` > 1 keeps 1 in `$sample` (by hash, so two texts keep the same
     * runs) and at most `$max` of them (the smallest hashes, again the same on both sides).
     *
     * @param list<string> $names
     * @return array<int, true>
     */
    public static function runs(string $text, array $names, int $sample = 1, int $max = 0): array
    {
        $words = explode(' ', self::normalise($text, $names));
        $out = [];
        $n = count($words);
        if ($n < 5) {
            if ($words !== [''] && $n > 0) {
                $out[crc32(implode(' ', $words))] = true;
            }

            return $out;
        }
        for ($i = 0; $i + 5 <= $n; $i++) {
            $h = crc32($words[$i] . ' ' . $words[$i + 1] . ' ' . $words[$i + 2] . ' ' . $words[$i + 3] . ' ' . $words[$i + 4]);
            if ($sample <= 1 || $h % $sample === 0) {
                $out[$h] = true;
            }
        }
        if ($max > 0 && count($out) > $max) {
            $keys = array_keys($out);
            sort($keys);
            $out = array_fill_keys(array_slice($keys, 0, $max), true);
        }

        return $out;
    }

    /**
     * How much of the smaller set is in the other (0 when either is empty).
     *
     * @param array<array-key, mixed> $a
     * @param array<array-key, mixed> $b
     */
    public static function containment(array $a, array $b): float
    {
        $min = min(count($a), count($b));
        if ($min === 0) {
            return 0.0;
        }
        [$small, $large] = count($a) <= count($b) ? [$a, $b] : [$b, $a];

        return count(array_intersect_key($small, $large)) / $min;
    }

    /** @param list<string> $names */
    public static function headingsMatch(string $a, string $b, array $names): bool
    {
        $wa = array_flip(array_diff(explode(' ', self::normalise($a, $names)), ['', 'name']));
        $wb = array_flip(array_diff(explode(' ', self::normalise($b, $names)), ['', 'name']));
        if ($wa === [] || $wb === []) {
            return $wa === $wb;
        }

        return self::containment($wa, $wb) >= self::HEADING_MIN;
    }

    /**
     * A section's fingerprint for many comparisons in a row (the retriever's pool): heading words and 5-word runs.
     *
     * @param list<string> $names
     * @return array{h: array<string, int>, r: array<int, true>}
     */
    public static function fingerprint(string $heading, string $text, array $names): array
    {
        return ['h' => array_flip(array_values(array_diff(explode(' ', self::normalise($heading, $names)), ['', 'name']))), 'r' => self::runs($text, $names)];
    }

    /**
     * `sameSection` on two fingerprints.
     *
     * @param array{h: array<string, int>, r: array<int, true>} $a
     * @param array{h: array<string, int>, r: array<int, true>} $b
     */
    public static function samePrint(array $a, array $b): bool
    {
        $headings = $a['h'] === [] || $b['h'] === [] ? $a['h'] === $b['h'] : self::containment($a['h'], $b['h']) >= self::HEADING_MIN;

        return $headings && self::containment($a['r'], $b['r']) >= self::SECTION_MIN;
    }

    /**
     * Two sections that say the same: matching headings and ≥ 80% of 5-word runs.
     *
     * @param array{heading: string, text: string} $a
     * @param array{heading: string, text: string} $b
     * @param list<string> $names
     */
    public static function sameSection(array $a, array $b, array $names): bool
    {
        return self::headingsMatch($a['heading'], $b['heading'], $names)
            && self::containment(self::runs($a['text'], $names), self::runs($b['text'], $names)) >= self::SECTION_MIN;
    }

    /**
     * Twin docs across websites: each doc its best twin, both ways, when they are each other's best. Cheap: one
     * fingerprint per doc, compared through shared runs only.
     *
     * @param Closure(int, int): list<array{doc_id: int, site: int, text: string}> $docs a page of docs with ids above
     *        the first argument, at most the second: each doc's whole text (its sections joined) and its website
     * @param list<string> $names from `names()`
     * @return array<int, int> doc id => its twin's doc id
     */
    public static function detect(Closure $docs, array $names, int $page = 200): array
    {
        $prints = [];
        $full = []; // short docs keep all their runs
        $size = []; // how many runs a doc's sample has
        $siteOf = [];
        $after = 0;
        do { // in pages, so memory stays small however big the index is
            $batch = $docs($after, $page);
            foreach ($batch as $doc) {
                $id = $doc['doc_id'];
                $after = max($after, $id);
                $siteOf[$id] = $doc['site'];
                $all = self::runs($doc['text'], $names);
                $sample = self::runs($doc['text'], $names, self::SAMPLE, self::MAX_RUNS);
                if (count($sample) >= self::MIN_SAMPLED) {
                    $prints[$id] = $sample;
                } elseif (count($all) >= 3) {
                    $prints[$id] = $all;
                    $full[$id] = true;
                }
                $size[$id] = count($sample);
            }
        } while (count($batch) === $page);
        if (count(array_unique($siteOf)) < 2) {
            return [];
        }

        // shared runs → candidate pairs on different websites
        $byRun = [];
        foreach ($prints as $id => $runs) {
            foreach ($runs as $h => $_) {
                $byRun[$h][] = $id;
            }
        }
        $shared = [];
        foreach ($byRun as $ids) {
            if (count($ids) < 2 || count($ids) > 50) {
                continue; // boilerplate every page carries says nothing
            }
            foreach ($ids as $i => $a) {
                for ($j = $i + 1, $n = count($ids); $j < $n; $j++) {
                    $b = $ids[$j];
                    if ($siteOf[$a] !== $siteOf[$b]) {
                        $key = $a < $b ? $a . ':' . $b : $b . ':' . $a;
                        $shared[$key] = ($shared[$key] ?? 0) + 1;
                    }
                }
            }
        }
        $best = [];
        foreach ($shared as $key => $n) {
            [$a, $b] = array_map('intval', explode(':', $key));
            $of = isset($full[$a], $full[$b]) ? min(count($prints[$a]), count($prints[$b])) : min($size[$a], $size[$b]);
            if ($of < 2) {
                continue;
            }
            $score = min(1.0, $n / $of);
            if ($score < self::DOC_MIN) {
                continue;
            }
            foreach ([[$a, $b], [$b, $a]] as [$x, $y]) {
                if (! isset($best[$x]) || $best[$x][1] < $score) {
                    $best[$x] = [$y, $score];
                }
            }
        }
        $twinOf = [];
        foreach ($best as $x => [$y, $score]) {
            if (($best[$y][0] ?? null) === $x) { // each other's best
                $twinOf[$x] = $y;
            }
        }
        ksort($twinOf);

        return $twinOf;
    }
}
