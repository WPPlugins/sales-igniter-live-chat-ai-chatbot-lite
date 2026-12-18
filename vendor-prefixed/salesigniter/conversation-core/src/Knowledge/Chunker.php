<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Knowledge;

/**
 * Splits a page's HTML into sections at H2/H3 (lifted from the WordPress live chat in 0.3): each keeps its heading and anchor (for the citation link)
 * and is cut to at most 1,800 characters at paragraph, then sentence, boundaries. Text before the first heading is
 * the intro (no heading). Lists keep their bullets; scripts, styles and HTML comments are dropped.
 */
final class Chunker
{
    public const MAX = 1800;

    public const MIN = 40;

    /** @return list<array{heading: string, anchor: string, text: string}> */
    public function chunks(string $html): array
    {
        $html = (string) preg_replace('/<!--.*?-->/s', ' ', $html);
        $html = (string) preg_replace('#<(script|style|noscript|svg|form|iframe)\b[^>]*>.*?</\1>#is', ' ', $html);
        $parts = preg_split('#(<h[23]\b[^>]*>.*?</h[23]>)#is', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];
        $sections = [];
        $heading = '';
        $anchor = '';
        $buffer = '';
        foreach ($parts as $part) {
            if (preg_match('#^<h[23]\b([^>]*)>(.*?)</h[23]>$#is', $part, $m) === 1) {
                $sections[] = [$heading, $anchor, $buffer];
                $heading = self::inline($m[2]);
                $anchor = preg_match('/\bid\s*=\s*["\']([^"\']+)["\']/i', $m[1], $id) === 1 ? $id[1] : self::slug($heading);
                $buffer = '';
            } else {
                $buffer .= $part;
            }
        }
        $sections[] = [$heading, $anchor, $buffer];

        $out = [];
        foreach ($sections as [$h, $a, $body]) {
            $text = self::text($body);
            if (mb_strlen($text) < self::MIN && ($h === '' || $text === '')) {
                continue;
            }
            foreach (self::split($text) as $piece) {
                $out[] = ['heading' => $h, 'anchor' => $a, 'text' => $piece];
            }
        }

        return $out;
    }

    /** Plain text with paragraphs on their own lines and "- " for list items. */
    public static function text(string $html): string
    {
        // a struck-through old price stays readable as one ("$299 (was $499)"), and an info badge's tooltip text is
        // kept ("1 Year of Support & Updates (renews at $199/year)"): both are lost when the tags go
        $html = (string) preg_replace('#<(del|s|strike)\b[^>]*>(.*?)</\1>#is', ' (was $2)', $html);
        $html = (string) preg_replace('#<(span|div|p)\b[^>]*\bstyle\s*=\s*"[^"]*text-decoration\s*:\s*line-through[^"]*"[^>]*>([^<]*)</\1>#is', ' (was $2)', $html);
        $html = (string) preg_replace_callback('#<[a-z]+\b[^>]*\bdata-tooltip\s*=\s*"([^"]+)"[^>]*>#i', static fn (array $m): string => ' (' . $m[1] . ') ' . $m[0], $html);
        $html = (string) preg_replace('#<li\b[^>]*>#i', "\n- ", $html);
        $html = (string) preg_replace('#<(br|hr)\b[^>]*>#i', "\n", $html);
        $html = (string) preg_replace('#</(p|div|li|ul|ol|h[1-6]|tr|table|blockquote|pre|section|article|figure|dd|dt)>#i', "\n", $html);
        $html = (string) preg_replace('#</t[dh]>#i', ' | ', $html);
        $text = html_entity_decode(self::stripTags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text);
        $lines = array_map(static fn (string $l): string => trim((string) preg_replace('/[ \t]+/u', ' ', $l), " \t|"), explode("\n", $text));
        $lines = array_values(array_filter($lines, static fn (string $l): bool => $l !== '' && $l !== '-'));

        return implode("\n", $lines);
    }

    /** Tags out, script and style bodies with them (WordPress's wp_strip_all_tags without breaks removed). */
    public static function stripTags(string $html): string
    {
        $html = (string) preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', '', $html);

        return strip_tags($html);
    }

    /** An anchor from a heading: lower case, letters and digits joined by hyphens ("Late fees & damage" → "late-fees-damage"). */
    public static function slug(string $text): string
    {
        $text = mb_strtolower(trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $text = (string) preg_replace('/[^\p{L}\p{N}]+/u', '-', $text);

        return trim($text, '-');
    }

    private static function inline(string $html): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(self::stripTags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    /**
     * @return list<string> pieces of at most MAX characters: each product card on its own (see cards()), then cut
     *                      between paragraphs, else sentences, else words
     */
    public static function split(string $text, int $max = self::MAX): array
    {
        $out = [];
        foreach (self::cards($text) as $group) {
            array_push($out, ...self::bySize($group, $max));
        }

        return $out;
    }

    /**
     * Pricing grids are often plain boxes with no headings ("Refundable Security Deposits" / "$199" / features /
     * "Note: included in Pro"). A short title line right above a price line starts a new piece, so a card's notes
     * stay with that card and are not read as being about the next one.
     *
     * @return list<string>
     */
    public static function cards(string $text): array
    {
        $lines = explode("\n", $text);
        $groups = [];
        $current = [];
        foreach ($lines as $i => $line) {
            $title = self::isTitleLine($line) && self::isPriceLine(trim($lines[$i + 1] ?? ''));
            if ($title && $current !== [] && mb_strlen(implode("\n", $current)) >= self::MIN) {
                $groups[] = implode("\n", $current);
                $current = [];
            }
            $current[] = $line;
        }
        $groups[] = implode("\n", $current); // explode() always gives at least one line

        return $groups;
    }

    /**
     * The title of the price card a piece is, or null when it is not one. A card is a short title line right above a
     * price line. Short lines before the title stay with the card when cards() cuts the text (under MIN characters,
     * such as a pricing table's tab labels: "Rentals & Bookings / Add-ons / Regular / $199"), so the title is looked
     * for in that lead-in as well, not only on the first line (go-live 2026-10-12: the Regular card went unseen).
     */
    public static function cardTitle(string $text): ?string
    {
        $lines = explode("\n", $text);
        $lead = 0;
        foreach ($lines as $i => $line) {
            if ($i > 0 && $lead - 1 >= self::MIN) {
                break; // more than tab labels before it: prose that mentions a price
            }
            if (isset($lines[$i + 1]) && self::isTitleLine($line) && ! self::isPriceLine($line) && self::isPriceLine($lines[$i + 1])) {
                return trim($line);
            }
            $lead += mb_strlen($line) + 1;
        }

        return null;
    }

    /** A line that can be a card's title: short, not a list item, not ending like a sentence or a label ("Note:"). */
    private static function isTitleLine(string $line): bool
    {
        return mb_strlen($line) <= 80 && ! str_starts_with($line, '- ') && preg_match('/[.:!?,;]$/u', $line) !== 1;
    }

    /** A line that is only a price: "$199", "From €49", "$29/month", "£10 per day". */
    public static function isPriceLine(string $line): bool
    {
        return preg_match('/^(from\s+)?[$€£]\s?\d[\d,.]*(\s*(\/|per)\s*[\p{L} ]{1,12})?$/iu', trim($line)) === 1;
    }

    /** @return list<string> */
    private static function bySize(string $text, int $max): array
    {
        if (mb_strlen($text) <= $max) {
            return [$text];
        }
        $pieces = [];
        $current = '';
        foreach (self::units($text, $max) as $unit) {
            $joined = $current === '' ? $unit : $current . "\n" . $unit;
            if (mb_strlen($joined) <= $max) {
                $current = $joined;
                continue;
            }
            if ($current !== '') {
                $pieces[] = $current;
            }
            $current = $unit;
        }
        if ($current !== '') {
            $pieces[] = $current;
        }

        return $pieces;
    }

    /** @return list<string> paragraphs, with any paragraph longer than $max cut at sentences (and words) */
    private static function units(string $text, int $max): array
    {
        $out = [];
        foreach (explode("\n", $text) as $para) {
            if (mb_strlen($para) <= $max) {
                $out[] = $para;
                continue;
            }
            $sentences = preg_split('/(?<=[.!?])\s+/u', $para) ?: [$para];
            $buf = '';
            foreach ($sentences as $s) {
                while (mb_strlen($s) > $max) { // one enormous "sentence": cut at a word
                    $cut = mb_strrpos(mb_substr($s, 0, $max), ' ') ?: $max;
                    $out[] = trim(($buf !== '' ? $buf . ' ' : '') . mb_substr($s, 0, $cut));
                    $buf = '';
                    $s = trim(mb_substr($s, $cut));
                }
                if ($buf !== '' && mb_strlen($buf . ' ' . $s) > $max) {
                    $out[] = $buf;
                    $buf = $s;
                } else {
                    $buf = $buf === '' ? $s : $buf . ' ' . $s;
                }
            }
            if ($buf !== '') {
                $out[] = $buf;
            }
        }

        return $out;
    }
}
