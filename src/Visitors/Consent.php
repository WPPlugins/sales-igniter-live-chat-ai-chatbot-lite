<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Visitors;

use SalesIgniter\LiveChat\Plugin;

/**
 * Whether the chat may do more than keep what a visitor writes, PLAN §9, with the chat terms (2026-10-12,
 * BUILD-QUESTIONS 88). The widget works the yes out in the browser (the `si_consent` cookie and country rule, the WP
 * Consent API, Global Privacy Control, the chat's own `silc_terms` cookie), because cached pages can't ask PHP; the
 * server enforces "never", vetoes a yes the request contradicts (see `serverSaysNo()`), and the
 * `silc_visitor_consent` filter has the last word. Visitors who say no can still chat.
 *
 * The rules, in order (the widget's `consent.ts` follows the same ones; `tests/fixtures/consent-matrix.json` checks
 * both against one table):
 * 1. Mode "never": no.
 * 2. The visitor withdrew in the chat terms: no. They clicked Agree there: yes (their own explicit yes for the chat).
 * 3. They explicitly declined (`si_consent=denied`, or the WP Consent API's own "deny" cookie, in the modes that read
 *    them): no. Starting a chat never turns that into a yes.
 * 4. They started a chat while the chat terms line was shown (terms state "chat"): yes, whatever GPC says.
 * 5. Before a chat, the site's banner or the WP Consent API decide as before, and Global Privacy Control counts as no
 *    in every mode unless the visitor said yes on the banner.
 *
 * On another website the mode is that site's own, and the request carries none of its cookies
 * (the widget calls this site without them): the widget's answer, worked out on that website's page by the same
 * rules, is taken as it is ("never" and Withdraw still win).
 */
final class Consent
{
    /** The terms states a device can have (`silc_visitors.terms`, the `silc_terms` cookie). */
    public const TERMS_CHAT = 'chat';

    public const TERMS_AGREED = 'agreed';

    public const TERMS_WITHDRAWN = 'withdrawn';

    /**
     * Does this request's visitor allow it?
     *
     * @param bool $browserSays what the widget worked out (`consent: true` in a request)
     * @param string|null $terms the device's chat terms state (null: none, or no device yet)
     */
    public static function allowed(Plugin $plugin, bool $browserSays, ?string $terms = null): bool
    {
        $mode = self::mode($plugin);
        if (Plugin::outsideRequest()) {
            $allowed = $mode !== 'never' && $terms !== self::TERMS_WITHDRAWN && ($mode === 'always' ? ! self::gpc() || $browserSays : $browserSays);

            return (bool) apply_filters('silc_visitor_consent', $allowed, $mode);
        }
        $allowed = match (true) {
            $mode === 'never', $terms === self::TERMS_WITHDRAWN => false,
            $terms === self::TERMS_AGREED => $browserSays,
            self::declined($mode) => false,
            $terms === self::TERMS_CHAT => $browserSays,
            $mode === 'always' => ! self::gpcSaysNo($mode),
            default => $browserSays && ! self::serverSaysNo($mode),
        };

        return (bool) apply_filters('silc_visitor_consent', $allowed, $mode);
    }

    /** The consent mode that applies to this request. */
    public static function mode(Plugin $plugin): string
    {
        return (string) apply_filters('silc_consent_mode', $plugin->settings()->string('privacy.consent'));
    }

    /**
     * What the request itself says no to before any chat agreement: a "denied" `si_consent` cookie, the
     * WP Consent API's answer (when that plugin is active), or Global Privacy Control without an explicit yes. The
     * server can only say no; a yes always comes from the browser.
     */
    public static function serverSaysNo(string $mode): bool
    {
        if (self::declined($mode)) {
            return true;
        }
        if (in_array($mode, ['auto', 'wp_consent_api'], true) && self::siChoice() !== 'granted' && self::wpHasConsent() === false) {
            return true;
        }

        return self::gpcSaysNo($mode);
    }

    /**
     * The visitor explicitly said no to the banner of this mode: `si_consent=denied` (automatic and si_consent modes)
     * or the WP Consent API's "deny" cookie for statistics (automatic without a si_consent choice, and the WP Consent
     * API mode). No choice yet is not a no.
     */
    public static function declined(string $mode): bool
    {
        $choice = self::siChoice();
        if (in_array($mode, ['auto', 'si_consent'], true) && $choice === 'denied') {
            return true;
        }

        return ($mode === 'wp_consent_api' || ($mode === 'auto' && $choice !== 'granted')) && self::wpChoice() === 'deny';
    }

    /**
     * An explicit yes on a banner this mode reads: `si_consent=granted` (every mode but the WP Consent API's) or the
     * WP Consent API's "allow" cookie (every mode but si_consent's).
     */
    public static function explicitYes(string $mode): bool
    {
        return ($mode !== 'wp_consent_api' && self::siChoice() === 'granted') || ($mode !== 'si_consent' && self::wpChoice() === 'allow');
    }

    /** Global Privacy Control (the `Sec-GPC: 1` header), which counts as no unless the visitor said yes (2026-10-12). */
    public static function gpcSaysNo(string $mode): bool
    {
        return self::gpc() && ! self::explicitYes($mode);
    }

    public static function gpc(): bool
    {
        return isset($_SERVER['HTTP_SEC_GPC']) && sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_SEC_GPC'])) === '1';
    }

    public static function dnt(): bool
    {
        return isset($_SERVER['HTTP_DNT']) && sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_DNT'])) === '1';
    }

    private static function siChoice(): string
    {
        return isset($_COOKIE['si_consent']) && is_string($_COOKIE['si_consent']) ? sanitize_key(wp_unslash($_COOKIE['si_consent'])) : '';
    }

    /** The WP Consent API's own cookie for the statistics category: allow, deny or '' (no choice). */
    private static function wpChoice(): string
    {
        $prefix = (string) apply_filters('silc_wp_consent_cookie_prefix', 'wp_consent');
        $name = $prefix . '_statistics';

        return isset($_COOKIE[$name]) && is_string($_COOKIE[$name]) ? sanitize_key(wp_unslash($_COOKIE[$name])) : '';
    }

    /** The WP Consent API's answer for statistics, or null when no consent plugin provides the API. */
    private static function wpHasConsent(): ?bool
    {
        $answer = function_exists('wp_has_consent') ? (bool) wp_has_consent('statistics') : null;
        /** @var bool|null $answer */
        $answer = apply_filters('silc_wp_has_consent', $answer);

        return $answer;
    }
}
