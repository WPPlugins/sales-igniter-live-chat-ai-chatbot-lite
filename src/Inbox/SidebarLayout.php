<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Inbox;

/**
 * The order of the profile sidebar's cards and which ones are folded, per operator (PLAN §4 "Sidebar cards are
 * collapsible and reorderable per operator (user meta)"; QA LC-QA-14). The contact card itself stays on top.
 */
final class SidebarLayout
{
    public const META = 'silc_sidebar';

    /** The cards under the contact card, in their default order. */
    public const CARDS = ['past'];

    /**
     * The cards this install knows: the built-in ones plus any an extension adds with the filter `silc_sidebar_cards`
     * (a key of lowercase letters, digits, `-` or `_`; the admin app skips keys it has no renderer for). An added card
     * keeps its place in the filtered list (after the card in front of it there, or first); built-in cards can't be
     * removed this way.
     *
     * @return list<string>
     */
    public static function cards(): array
    {
        $out = array_values((array) apply_filters('silc_sidebar_builtin_cards', self::CARDS));
        $extra = apply_filters('silc_sidebar_cards', $out);
        $before = null;
        foreach (is_array($extra) ? $extra : [] as $card) {
            if (! is_string($card) || preg_match('/^[a-z0-9_-]{1,40}$/', $card) !== 1) {
                continue;
            }
            if (! in_array($card, $out, true)) {
                $at = $before !== null ? (int) array_search($before, $out, true) + 1 : 0;
                array_splice($out, $at, 0, [$card]);
            }
            $before = $card;
        }

        return $out;
    }

    /** @return array{order: list<string>, collapsed: list<string>} */
    public static function read(int $userId): array
    {
        $stored = get_user_meta($userId, self::META, true);

        return self::clean(is_array($stored) ? $stored : []);
    }

    /**
     * @param array<string, mixed> $in
     * @return array{order: list<string>, collapsed: list<string>}
     */
    public static function save(int $userId, array $in): array
    {
        $clean = self::clean($in);
        update_user_meta($userId, self::META, $clean);

        return $clean;
    }

    /**
     * Unknown cards are dropped; a missing one (a card added in a later version) goes after the card it follows in
     * the default order, or first.
     *
     * @param array<string, mixed> $in
     * @return array{order: list<string>, collapsed: list<string>}
     */
    public static function clean(array $in): array
    {
        $cards = self::cards();
        $order = array_values(array_unique(array_intersect(array_map('strval', is_array($in['order'] ?? null) ? $in['order'] : []), $cards)));
        foreach ($cards as $i => $card) {
            if (in_array($card, $order, true)) {
                continue;
            }
            $at = 0;
            for ($j = $i - 1; $j >= 0; $j--) {
                $before = array_search($cards[$j], $order, true);
                if ($before !== false) {
                    $at = (int) $before + 1;
                    break;
                }
            }
            array_splice($order, $at, 0, [$card]);
        }
        $collapsed = array_values(array_unique(array_intersect(array_map('strval', is_array($in['collapsed'] ?? null) ? $in['collapsed'] : []), $cards)));

        return ['order' => $order, 'collapsed' => $collapsed];
    }
}
