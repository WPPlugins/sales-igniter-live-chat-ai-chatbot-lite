<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Admin;

use SalesIgniter\LiveChat\Capabilities;
use SalesIgniter\LiveChat\Module;
use SalesIgniter\LiveChat\Plugin;
use Silc\Vendor\SalesIgniter\ConversationCore\ChatCore;

/**
 * The full-screen admin app at `admin.php?page=silc` (PLAN §4, questions Q7). The WordPress menu, bar and footer are
 * hidden on this page; the app's rail has "Back to WordPress". React comes from WordPress (`wp-element`), so there
 * is no second React.
 */
final class AdminApp implements Module
{
    public const SLUG = 'silc';

    /** Below Settings (80), the last core item, so the menu entry never competes with core's own. */
    public const MENU_POSITION = 85;

    private const HANDLE = 'silc-admin';

    /** The window the inbox opens in from the WordPress menu and bar: one named tab, reused on the next click. */
    public const INBOX_WINDOW = 'silc-inbox';

    private const TAB_HANDLE = 'silc-inbox-tab';

    public function register(Plugin $plugin): void
    {
        add_action('admin_menu', [$this, 'menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue']);
        add_filter('admin_body_class', [$this, 'bodyClass']);
        add_action('admin_head', [$this, 'manifestLink']);
        // the inbox opens in its own tab from the WordPress menu and the admin bar (2026-10-12)
        add_action('admin_enqueue_scripts', [$this, 'inboxTab']);
        add_action('wp_enqueue_scripts', [$this, 'inboxTab']);
        // WooCommerce sends users without edit_posts to My account; chat operators need wp-admin for the inbox
        add_filter('woocommerce_prevent_admin_access', [$this, 'allowOperators']);
    }

    public function allowOperators(mixed $prevent): mixed
    {
        return current_user_can(Capabilities::ANSWER) ? false : $prevent;
    }

    public function menu(): void
    {
        $icon = 'data:image/svg+xml;base64,' . base64_encode(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#a7aaad" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.4 8.4 0 0 1-9 8.4 8.6 8.6 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 1 1 16.1-3.8z"/></svg>'
        );
        add_menu_page(
            __('Live chat', 'sales-igniter-live-chat-ai-chatbot-lite'),
            __('Live chat', 'sales-igniter-live-chat-ai-chatbot-lite'),
            Capabilities::ANSWER,
            self::SLUG,
            [$this, 'render'],
            $icon,
            self::MENU_POSITION
        );
    }

    /**
     * Links to the inbox in the WordPress menu, the admin bar and dashboard widgets open in one named tab
     * (`silc-inbox`), so a second click goes back to that tab instead of opening another. The address stays the same;
     * settings links (`#/settings/…`) and other pages stay in the current tab. Screen readers hear "(opens in a new
     * tab)". No `rel="noopener"`: it would put the tab in a new browsing context group, where the name can't be found
     * again (a new tab per click), and the inbox is this site's own admin page.
     */
    public function inboxTab(): void
    {
        if (! is_user_logged_in() || ! current_user_can(Capabilities::ANSWER) || (! is_admin() && ! is_admin_bar_showing())) {
            return;
        }
        wp_register_script(self::TAB_HANDLE, false, [], SILC_VERSION, ['in_footer' => true]);
        wp_enqueue_script(self::TAB_HANDLE);
        wp_add_inline_script(self::TAB_HANDLE, self::inboxTabScript());
    }

    public static function inboxTabScript(): string
    {
        $config = wp_json_encode(['name' => self::INBOX_WINDOW, 'label' => __('(opens in a new tab)', 'sales-igniter-live-chat-ai-chatbot-lite')]);

        return implode("\n", [
            '(function (c) {',
            '  // the inbox: admin.php?page=silc, or a link into a conversation (#/inbox/…); not settings or other screens',
            '  var inbox = /[?&]page=silc(?:$|&|#$|#\\/inbox)/;',
            '  function mark() {',
            '    var links = document.querySelectorAll(\'#adminmenu a[href*="page=silc"], #wpadminbar a[href*="page=silc"], #dashboard-widgets a[href*="page=silc"]\');',
            '    Array.prototype.forEach.call(links, function (a) {',
            '      if (a.getAttribute(\'data-silc-tab\') || !inbox.test(a.getAttribute(\'href\') || \'\')) { return; }',
            '      a.setAttribute(\'data-silc-tab\', \'1\');',
            '      a.setAttribute(\'target\', c.name);',
            '      var sr = document.createElement(\'span\');',
            '      sr.className = \'screen-reader-text\';',
            '      sr.textContent = \' \' + c.label;',
            '      a.appendChild(sr);',
            '    });',
            '  }',
            '  if (document.readyState === \'loading\') { document.addEventListener(\'DOMContentLoaded\', mark); } else { mark(); }',
            '})(' . $config . ');',
        ]);
    }

    public static function isAppScreen(): bool
    {
        if (! is_admin()) {
            return false;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin screen slug check
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash((string) $_GET['page'])) : '';

        return $page === self::SLUG;
    }

    public function bodyClass(string $classes): string
    {
        return self::isAppScreen() ? $classes . ' silc-fullscreen' : $classes;
    }

    public function manifestLink(): void
    {
        if (self::isAppScreen()) {
            echo '<meta name="theme-color" content="#10243D">' . "\n";
        }
    }

    public function enqueue(string $hook): void
    {
        if ($hook !== 'toplevel_page_' . self::SLUG) {
            return;
        }
        $asset = $this->asset('assets/build/admin/index.asset.php');
        // each file's own hash, so a new build always changes the addresses (go-live 2026-10-12)
        wp_enqueue_style(self::HANDLE, Plugin::url('assets/build/admin/index.css'), [], \SalesIgniter\LiveChat\Assets::version('assets/build/admin/index.css'));
        wp_enqueue_script(self::HANDLE, Plugin::url('assets/build/admin/index.js'), $asset['dependencies'], \SalesIgniter\LiveChat\Assets::version('assets/build/admin/index.js'), ['in_footer' => true]);
        // the app's words: language packs hold them as JSON next to the .mo (assets/src/admin uses wp.i18n)
        wp_set_script_translations(self::HANDLE, 'sales-igniter-live-chat-ai-chatbot-lite');
        wp_add_inline_script(self::HANDLE, 'window.silcAdmin = ' . wp_json_encode($this->bootData()) . ';', 'before');
        do_action('silc_admin_enqueue');
    }

    public function render(): void
    {
        if (! current_user_can(Capabilities::ANSWER)) {
            wp_die(esc_html__('You are not allowed to use the live chat.', 'sales-igniter-live-chat-ai-chatbot-lite'), 403);
        }
        echo '<div id="silc-app" class="silc-app" aria-live="polite"><div class="silc-boot">'
            . esc_html__('Loading the live chat…', 'sales-igniter-live-chat-ai-chatbot-lite')
            . '</div></div>';
        echo '<noscript><p>' . esc_html__('The live chat needs JavaScript.', 'sales-igniter-live-chat-ai-chatbot-lite') . '</p></noscript>';
    }

    /** @return array<string, mixed> */
    public function bootData(): array
    {
        $user = wp_get_current_user();
        $caps = [];
        foreach (array_keys(Capabilities::all()) as $cap) {
            $caps[$cap] = current_user_can($cap);
        }

        return (array) apply_filters('silc_admin_boot', [
            'version' => SILC_VERSION,
            'coreVersion' => ChatCore::VERSION,
            'restUrl' => esc_url_raw(rest_url('silc/v1/')),
            'nonce' => wp_create_nonce('wp_rest'),
            'adminUrl' => esc_url_raw(admin_url()),
            'siteName' => wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES),
            'siteUrl' => esc_url_raw(home_url('/')),
            'assetsUrl' => esc_url_raw(Plugin::url('assets/')),
            'realtime' => Plugin::instance()->realtimeClient(),
            'docs' => DocsMap::bootData(),
            // phone numbers typed in a chat without a country code are read in this site's country ("Save to contact")
            'phoneCountry' => \SalesIgniter\LiveChat\Contacts\Phone::siteCountry(),
            'notify' => [
                'sound' => Plugin::instance()->settings()->bool('notify.sound'),
                'browser' => Plugin::instance()->settings()->bool('notify.browser'),
            ],
            'inbox' => [
                'replyPreview' => Plugin::instance()->settings()->string('inbox.reply_preview'),
            ],
            'user' => [
                'id' => $user->ID,
                'name' => $user->display_name,
                'firstName' => $user->first_name !== '' ? $user->first_name : $user->display_name,
                'avatar' => get_avatar_url($user->ID, ['size' => 64]),
                'caps' => $caps,
                'sidebar' => \SalesIgniter\LiveChat\Inbox\SidebarLayout::read($user->ID),
            ],
        ]);
    }

    /** @return array{dependencies: list<string>, version: string} */
    private function asset(string $relative): array
    {
        $file = Plugin::path($relative);
        $asset = is_file($file) ? require $file : null;
        if (! is_array($asset)) {
            return ['dependencies' => ['wp-element', 'wp-api-fetch', 'wp-i18n'], 'version' => SILC_VERSION];
        }

        return ['dependencies' => array_values((array) ($asset['dependencies'] ?? [])), 'version' => (string) ($asset['version'] ?? SILC_VERSION)];
    }
}
