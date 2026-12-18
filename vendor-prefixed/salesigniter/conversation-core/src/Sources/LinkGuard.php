<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Sources;

use Silc\Vendor\SalesIgniter\ConversationCore\Sources\Crawl\UrlRules;

/**
 * The link guard (safety layer 5; lifted from the WordPress live chat 1.1.0). A web address the AI writes in an answer
 * stays a link only when its host is one the platform allows for the chat's website (its own addresses, the websites
 * its AI reads, hosts named in its own AI instructions: `named()`) or the host of one of the answer's own sources
 * (`sourceHosts()`). Any other address is shown as text (`unlink()`), so a page that slipped an address into the
 * index can't hand visitors a link. Citation chips never need it: they use the stored address of the section.
 *
 * Host keys are `UrlRules::hostKey` (lower case, no "www.", a port when not 80/443).
 */
final class LinkGuard
{
    /** Endings that name a file, not a website ("see index.php"). */
    private const NOT_HOSTS = ['php', 'html', 'htm', 'js', 'css', 'png', 'jpg', 'jpeg', 'gif', 'svg', 'webp', 'pdf', 'txt', 'json', 'xml', 'zip', 'csv', 'md'];

    /**
     * Whether a link to this address may be shown as a link.
     *
     * @param list<string> $hosts the hosts the platform allows for this website
     * @param list<string> $also the hosts of the answer's own sources
     */
    public static function allows(string $url, array $hosts, array $also = []): bool
    {
        if (preg_match('#^https?://#i', $url) !== 1) {
            return false;
        }
        $key = UrlRules::hostKey($url);

        return $key !== '' && (in_array($key, $hosts, true) || in_array($key, $also, true));
    }

    /**
     * Hosts named in a text: full addresses (https://example.com/…) and bare ones (www.example.com, example.com/path,
     * support@example.com names example.com too).
     *
     * @return list<string>
     */
    public static function named(string $text): array
    {
        $out = [];
        if (preg_match_all('#\bhttps?://[^\s<>"\'()]+#i', $text, $m) > 0) {
            foreach ($m[0] as $url) {
                $out[] = UrlRules::hostKey(rtrim($url, '.,;:!?'));
            }
        }
        if (preg_match_all('#(?<![\w.-])((?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+([a-z]{2,24}))(?=[/:\s,;)!?]|\.(?:\s|$)|$)#i', $text, $m, PREG_SET_ORDER) > 0) {
            foreach ($m as $hit) {
                if (! in_array(strtolower($hit[2]), self::NOT_HOSTS, true)) {
                    $out[] = UrlRules::hostKey('https://' . $hit[1]);
                }
            }
        }

        return array_values(array_unique(array_filter($out)));
    }

    /**
     * The hosts of the sections an answer was given.
     *
     * @param list<array<string, mixed>> $knowledge
     * @return list<string>
     */
    public static function sourceHosts(array $knowledge): array
    {
        $out = [];
        foreach ($knowledge as $k) {
            $url = is_string($k['url'] ?? null) ? $k['url'] : '';
            if ($url !== '') {
                $out[] = UrlRules::hostKey($url);
            }
        }

        return array_values(array_unique(array_filter($out)));
    }

    /**
     * The answer with every link the guard doesn't allow made plain text: a Markdown link keeps its words, a bare
     * address loses its "https://" (so no widget turns it back into a link).
     *
     * @param list<string> $hosts
     * @param list<string> $also
     * @return array{text: string, unlinked: list<string>} the addresses taken out
     */
    public static function unlink(string $text, array $hosts, array $also = []): array
    {
        $unlinked = [];
        $text = (string) preg_replace_callback('#\[([^\]\n]{1,300})\]\((https?://[^\s)]+)\)#i', static function (array $m) use ($hosts, $also, &$unlinked): string {
            if (self::allows($m[2], $hosts, $also)) {
                return $m[0];
            }
            $unlinked[] = $m[2];

            return $m[1];
        }, $text);
        $text = (string) preg_replace_callback('#(?<!\]\()(?<![\w/])https?://([^\s<>"\'()\]]+)#i', static function (array $m) use ($hosts, $also, &$unlinked): string {
            $url = rtrim($m[0], '.,;:!?');
            if (self::allows($url, $hosts, $also)) {
                return $m[0];
            }
            $unlinked[] = $url;

            return $m[1];
        }, $text);

        return ['text' => $text, 'unlinked' => array_values(array_unique($unlinked))];
    }
}
