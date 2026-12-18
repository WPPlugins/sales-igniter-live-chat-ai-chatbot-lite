<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Ai\Knowledge;

use SalesIgniter\LiveChat\Plugin;
use SalesIgniter\LiveChat\Website;
use Silc\Vendor\SalesIgniter\ConversationCore\Sources\LinkGuard as CoreLinkGuard;

/**
 * The link guard (the sources plan's safety layer 5, brought forward to 1.1.0, PLAN §8 "Links"). A web address the AI
 * writes in an answer stays a link only when its host is:
 * - one of the chat website's own addresses;
 * - a website its AI picks pages from (the set's websites, so a source passed with the answer is always one);
 * - or named in that website's own AI instructions (a website whose checkout is on another site names it there).
 * Any other address is shown as text, so a page that slipped an address into the index can't hand visitors a link.
 * Citation chips never need it: they use the stored address of the section, not one the AI wrote.
 *
 * Since 1.2.0 the answer is guarded where it is made (`guard()`, through core 0.4.1's `AiOptions::$rewrite`), so the
 * stored message, the widget, the inbox and the away digest by email get the same text; the widget and the inbox still
 * apply it when they show an answer (`linkHosts` in their boot data, plus the hosts of the answer's own sources), which
 * covers answers saved before 1.2.0. Added websites and single pages a set picks count as its websites.
 */
final class LinkGuard
{
    public function __construct(private readonly Plugin $plugin)
    {
    }

    /**
     * The host keys (`Website::hostKey`: no www., a port when not 80/443) a link in an AI answer on this website may
     * point to. Filter: `silc_ai_link_hosts` (list, Website).
     *
     * @return list<string>
     */
    public function hosts(Website $site): array
    {
        $keys = self::siteHosts($site); // site 1: home, site and REST addresses
        $instructions = $site->isHome() ? $this->plugin->settings()->string('ai.instructions') : (string) $site->setting('ai.instructions', '');
        $keys = array_merge($keys, self::named($instructions));
        $keys = (array) apply_filters('silc_ai_link_hosts', array_values(array_unique(array_filter($keys))), $site);

        return array_values(array_unique(array_filter(array_map('strval', $keys))));
    }

    /** Whether a link to this address may be shown as a link (`$also`: the hosts of the answer's own sources). */
    public static function allows(string $url, array $hosts, array $also = []): bool
    {
        return CoreLinkGuard::allows($url, $hosts, $also);
    }

    /**
     * Hosts named in a text: full addresses (https://example.com/…) and bare ones (www.example.com, example.com/path,
     * support@example.com names example.com too).
     *
     * @return list<string>
     */
    public static function named(string $text): array
    {
        return CoreLinkGuard::named($text);
    }

    /**
     * An AI answer with every link the guard doesn't allow made plain text (1.2.0, the core's `unlink`): the answer is
     * guarded where it is made, so the inbox, the widget and the away digest by email all get the same text.
     *
     * @param list<array<string, mixed>> $knowledge the sections the answer was given (their hosts are allowed)
     * @return array{text: string, unlinked: list<string>}
     */
    public function guard(string $text, Website $site, array $knowledge = []): array
    {
        return CoreLinkGuard::unlink($text, $this->hosts($site), CoreLinkGuard::sourceHosts($knowledge));
    }

    /** @return list<string> */
    public static function siteHosts(Website $site): array
    {
        $keys = [Website::hostKey($site->mainUrl)];
        foreach ($site->origins as $origin) {
            $keys[] = Website::hostKey((string) $origin);
        }

        return $keys;
    }
}
