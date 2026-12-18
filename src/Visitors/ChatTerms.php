<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Visitors;

use SalesIgniter\LiveChat\Chat\Present;
use SalesIgniter\LiveChat\Chat\RateLimiter;
use SalesIgniter\LiveChat\Data\Db;
use SalesIgniter\LiveChat\Plugin;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Device;

/**
 * The chat terms (2026-10-12, BUILD-QUESTIONS 88): the widget's "By chatting you agree to our chat terms" line
 * and its dialog. A browser's answer is kept on its device row (`silc_visitors.terms`, `terms_at`) and in the
 * `silc_terms` cookie (`<state>.<unix time>`, readable by the widget's loader on cached pages):
 *
 * - `chat`: the visitor started a chat while the line was shown. That is agreement to the chat terms, unless they
 *   explicitly declined the site's banner (see `Consent`);
 * - `agreed`: they clicked Agree in the dialog, an explicit yes for the chat only (it never changes `si_consent`, the
 *   banner's choice for analytics and ads). An audit row keeps the time;
 * - `withdrawn`: they clicked Withdraw. Starting another chat doesn't turn it back on; only Agree does.
 */
final class ChatTerms
{
    public const COOKIE = 'silc_terms';

    /** Test hook: the last value this request set as the terms cookie. */
    public static ?string $lastCookie = null;

    public function __construct(private readonly Plugin $plugin)
    {
    }

    /** Whether the line is shown (the setting), so starting a chat counts as agreement. */
    public function lineOn(): bool
    {
        return $this->plugin->settings()->bool('privacy.terms_line');
    }

    /**
     * The device's terms state, or null.
     *
     * @return array{state: string, at: \DateTimeImmutable|null}|null
     */
    public function of(?Device $device): ?array
    {
        if ($device === null) {
            return null;
        }
        $db = $this->plugin->db();
        $row = $db->row('SELECT terms, terms_at FROM ' . $db->table('visitors') . ' WHERE id = %d', (int) $device->id);
        $state = is_array($row) && is_string($row['terms'] ?? null) && $row['terms'] !== '' ? (string) $row['terms'] : null;

        return $state !== null ? ['state' => $state, 'at' => Db::date($row['terms_at'] ?? null)] : null;
    }

    public function stateOf(?Device $device): ?string
    {
        return $this->of($device)['state'] ?? null;
    }

    /**
     * A chat started (the first message): with the line on and no answer yet, that is the visitor's agreement to the
     * chat terms. What that allows is `Consent`'s call (never anything more for a visitor who declined the banner).
     */
    public function chatStarted(Device $device): void
    {
        if ($this->lineOn() && $this->stateOf($device) === null) {
            $this->set($device, Consent::TERMS_CHAT);
        }
    }

    /** The visitor clicked Agree: their device is made (or found) and remembers it, with an audit row. */
    public function agree(Device $device): void
    {
        $this->set($device, Consent::TERMS_AGREED);
        $this->audit('terms.agree', $device);
    }

    /** The visitor clicked Withdraw. Without a device only the cookie can remember it. */
    public function withdraw(?Device $device): void
    {
        if ($device === null) {
            $this->cookie(Consent::TERMS_WITHDRAWN, $this->plugin->clock()->now()->getTimestamp());

            return;
        }
        $this->set($device, Consent::TERMS_WITHDRAWN);
        $this->audit('terms.withdraw', $device);
    }

    /**
     * The state for the widget, and the cookie put back when the browser lost it (the device row is the record).
     *
     * @return array{state: string|null, at: string|null}
     */
    public function forWidget(?Device $device): array
    {
        $terms = $this->of($device);
        if ($terms !== null && $terms['at'] !== null && ! Plugin::outsideRequest()) {
            $value = $terms['state'] . '.' . $terms['at']->getTimestamp();
            $have = isset($_COOKIE[self::COOKIE]) && is_string($_COOKIE[self::COOKIE]) ? sanitize_text_field(wp_unslash($_COOKIE[self::COOKIE])) : '';
            if ($have !== $value) {
                $this->cookie($terms['state'], $terms['at']->getTimestamp());
            }
        }

        return ['state' => $terms['state'] ?? null, 'at' => Present::time($terms['at'] ?? null)];
    }

    /**
     * What the widget's dialog needs (in `GET /widget/status`): whether the line is shown, the terms (sanitised
     * HTML), the privacy policy page, and the dialog's words (translatable).
     *
     * @return array<string, mixed>
     */
    public function widgetText(): array
    {
        // another website has its own privacy policy, unknown here
        $privacy = function_exists('get_privacy_policy_url') && ! Plugin::outsideRequest() ? (string) get_privacy_policy_url() : '';

        return [
            'line' => $this->lineOn(),
            'html' => $this->html(),
            'privacyUrl' => $privacy !== '' ? esc_url_raw($privacy) : null,
            'text' => (array) apply_filters('silc_terms_words', [
                /* translators: %s: the "chat terms" link */
                'line' => __('By chatting you agree to our %s.', 'sales-igniter-live-chat-ai-chatbot-lite'),
                'link' => __('chat terms', 'sales-igniter-live-chat-ai-chatbot-lite'),
                'title' => __('Chat terms', 'sales-igniter-live-chat-ai-chatbot-lite'),
                'privacy' => __('Privacy policy', 'sales-igniter-live-chat-ai-chatbot-lite'),
                'agree' => __('Agree', 'sales-igniter-live-chat-ai-chatbot-lite'),
                'withdraw' => __('Withdraw', 'sales-igniter-live-chat-ai-chatbot-lite'),
                'close' => __('Close', 'sales-igniter-live-chat-ai-chatbot-lite'),
                /* translators: %s: a date */
                'agreedOn' => __('You agreed on %s.', 'sales-igniter-live-chat-ai-chatbot-lite'),
                /* translators: %s: a date */
                'withdrewOn' => __('You withdrew on %s.', 'sales-igniter-live-chat-ai-chatbot-lite'),
                'declined' => __('You declined cookies on this site, so the chat keeps only what you write.', 'sales-igniter-live-chat-ai-chatbot-lite'),
            ]),
        ];
    }

    /** The terms as shown: the saved text (or the default), placeholders filled in, sanitised again. */
    public function html(): string
    {
        $settings = $this->plugin->settings();
        $text = trim((string) $settings->get('privacy.terms_text'));
        if ($text === '') {
            $text = self::defaultText();
        }
        $text = strtr($text, (array) apply_filters('silc_terms_numbers', [
            '{conversations_months}' => (string) $settings->int('retention.conversations_months'),
        ], $settings));

        return wp_kses($text, self::allowedHtml());
    }

    /**
     * The default terms, from what the plugin really records (the policy guide, `PrivacyModule::policyText()`).
     * `{conversations_months}` becomes the Privacy setting's number.
     */
    public static function defaultText(): string
    {
        $p = static fn (string $text): string => '<p>' . $text . "</p>\n";

        return (string) apply_filters('silc_terms_default', trim(
            $p(__('We keep what you write in the chat, the files you send, and the name and email address you give us, so our team can answer you and pick the conversation up again.', 'sales-igniter-live-chat-ai-chatbot-lite'))
            . $p(__('A small cookie keeps your conversation open in this browser. We use nothing else to recognise you.', 'sales-igniter-live-chat-ai-chatbot-lite'))
            . $p(__('We delete conversations {conversations_months} months after the last message.', 'sales-igniter-live-chat-ai-chatbot-lite'))
        ));
    }

    /**
     * Limited HTML for the terms: paragraphs, line breaks, bold, italics, lists and links.
     *
     * @return array<string, array<string, bool>>
     */
    public static function allowedHtml(): array
    {
        return [
            'p' => [],
            'br' => [],
            'strong' => [],
            'b' => [],
            'em' => [],
            'i' => [],
            'ul' => [],
            'ol' => [],
            'li' => [],
            'a' => ['href' => true, 'title' => true, 'target' => true, 'rel' => true],
        ];
    }

    private function set(Device $device, string $state): void
    {
        $now = $this->plugin->clock()->now();
        $this->plugin->db()->update('visitors', ['terms' => $state, 'terms_at' => Db::dt($now)], ['id' => (int) $device->id]);
        $this->cookie($state, $now->getTimestamp());
    }

    /** Ids only (the audit log never holds personal data): the person's contact, else the browser. */
    private function audit(string $action, Device $device): void
    {
        $db = $this->plugin->db();
        $contactId = $db->var('SELECT contact_id FROM ' . $db->table('visitors') . ' WHERE id = %d', (int) $device->id);
        $db->insert('audit', [
            'user_id' => get_current_user_id() ?: null,
            'action' => $action,
            'object' => $contactId !== null ? 'contact' : 'visitor',
            'object_id' => $contactId !== null ? (int) $contactId : (int) $device->id,
            'data' => null,
            'ip_hash' => RateLimiter::ipHash(),
            'created_at' => Db::dt($this->plugin->clock()->now()),
        ]);
    }

    /**
     * Not HttpOnly: the loader reads it on cached pages. Lax, 12 months, like `silc_vid`. On another connected
     * website the widget writes it there itself, from the `terms` in the answer.
     */
    private function cookie(string $state, int $at): void
    {
        $value = $state . '.' . $at;
        self::$lastCookie = $value;
        if (Plugin::outsideRequest()) {
            return;
        }
        $_COOKIE[self::COOKIE] = $value;
        if (headers_sent() || ! apply_filters('silc_send_cookie', true)) {
            return;
        }
        $options = apply_filters('silc_cookie_options', [
            'expires' => time() + YEAR_IN_SECONDS,
            'path' => COOKIEPATH ?: '/',
            'domain' => COOKIE_DOMAIN ?: '',
            'secure' => is_ssl(),
            'httponly' => false,
            'samesite' => 'Lax',
        ]);
        $options['httponly'] = false;
        setcookie(self::COOKIE, $value, $options);
    }
}
