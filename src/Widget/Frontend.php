<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Widget;

use SalesIgniter\LiveChat\Module;
use SalesIgniter\LiveChat\Plugin;

/**
 * Puts the widget loader on the site (PLAN §5.3). The page carries only public, non-personal settings, so it is
 * safe in cached HTML (Cloudflare APO); everything about the visitor comes from REST with `no-store`.
 */
final class Frontend implements Module
{
    public const HANDLE = 'silc-widget';

    private ?Plugin $plugin = null;

    public function register(Plugin $plugin): void
    {
        $this->plugin = $plugin;
        add_action('wp_enqueue_scripts', [$this, 'enqueue']);
        \SalesIgniter\LiveChat\Assets::excludeFromOptimisers(self::HANDLE, 'assets/build/widget/');
    }

    public function enqueue(): void
    {
        $settings = ($this->plugin ?? Plugin::instance())->settings();
        if (! $settings->bool('widget.enabled') || $this->hiddenHere((array) $settings->get('widget.hide_on')) || ! apply_filters('silc_show_widget', true)) {
            return;
        }
        // versions are hashes of the files themselves, so a new build always changes the addresses (go-live 2026-10-12)
        $loader = \SalesIgniter\LiveChat\Assets::version('assets/build/widget/loader.js');
        $chat = \SalesIgniter\LiveChat\Assets::version('assets/build/widget/chat.js');
        // scripts that run before the loader, each adding a function to window.silcExtras
        $deps = (array) apply_filters('silc_widget_script_deps', []);
        wp_enqueue_script(self::HANDLE, Plugin::url('assets/build/widget/loader.js'), $deps, $loader, ['in_footer' => true, 'strategy' => 'defer']);
        wp_add_inline_script(self::HANDLE, 'window.silcWidget = ' . wp_json_encode($this->bootDataFor($this->plugin ?? Plugin::instance(), $chat)) . ';', 'before');
    }

    /** @return array<string, mixed> */
    public function bootDataFor(Plugin $plugin, ?string $chatVersion = null): array
    {
        $chatVersion ??= \SalesIgniter\LiveChat\Assets::version('assets/build/widget/chat.js');

        return (array) apply_filters('silc_widget_boot', [
            'version' => SILC_VERSION,
            'restUrl' => esc_url_raw(rest_url('silc/v1/')),
            // a logged-in visitor's widget fetches a REST nonce from here (only when the page says it is logged in)
            'ajaxUrl' => esc_url_raw(admin_url('admin-ajax.php')),
            // the website's name in the widget
            'siteName' => $plugin->website()->name,
            // the hosts a link in an AI answer may point to (the link guard); others are shown as text
            'linkHosts' => $plugin->ai()->linkGuard()->hosts($plugin->website()),
            'chatUrl' => esc_url_raw(add_query_arg('ver', $chatVersion, Plugin::url('assets/build/widget/chat.js'))),
            'settings' => $plugin->settings()->widgetValues(),
            'consent' => (string) $plugin->settings()->get('privacy.consent'),
            // polling, or another driver (PLAN §5.2); the chat bundle connects, the loader always polls
            'realtime' => $plugin->realtimeClient(),
            // GA4 chat events through the site's own gtag: the setting, never for staff (they test the chat all day)
            'analytics' => $plugin->settings()->bool('analytics.gtag') && ! $this->isStaff(),
            // where a phone number typed without its country code is read, unless the setting picks the visitor's
            'phoneCountry' => $plugin->settings()->get('prechat.phone') !== 'off' || $plugin->settings()->bool('phone.callback') ? \SalesIgniter\LiveChat\Contacts\Phone::siteCountry() : '',
        ] + self::words(), $plugin);
    }

    /**
     * The widget's words in the page's language (`words`, and `plurals` when a plural is among them), only those that
     * differ from the English: an English site gets no extra key. The widget loads no WordPress i18n (it is on every
     * page): src/I18n/Words.php.
     *
     * @return array{words?: array<string, string|list<string>>, plurals?: string}
     */
    public static function words(): array
    {
        return \SalesIgniter\LiveChat\I18n\Words::boot(\SalesIgniter\LiveChat\I18n\WidgetWords::class);
    }

    private function isStaff(): bool
    {
        return is_user_logged_in() && (current_user_can(\SalesIgniter\LiveChat\Capabilities::ANSWER)
            || current_user_can(\SalesIgniter\LiveChat\Capabilities::MANAGE_CHATS)
            || current_user_can(\SalesIgniter\LiveChat\Capabilities::MANAGE_SETTINGS));
    }

    /**
     * "Hide on these pages": the request address contains one of the patterns.
     *
     * @param array<array-key, mixed> $patterns
     */
    private function hiddenHere(array $patterns): bool
    {
        if ($patterns === []) {
            return false;
        }
        $rawUri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_URI'])) : '/';
        $path = mb_strtolower($rawUri !== '' ? $rawUri : '/');
        foreach ($patterns as $p) {
            $p = mb_strtolower(trim((string) $p));
            if ($p !== '' && str_contains($path, \SalesIgniter\LiveChat\Chat\ChatContext::pathOf($p))) {
                return true;
            }
        }

        return false;
    }
}
