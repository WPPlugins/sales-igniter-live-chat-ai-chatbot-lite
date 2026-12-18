<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Privacy;

use SalesIgniter\LiveChat\Module;
use SalesIgniter\LiveChat\Plugin;

/**
 * WordPress's privacy tools (PLAN §9 "Rights"): the personal-data exporter and eraser (Tools → Export / Erase
 * Personal Data, one contact per page so a big history never times out) and the suggested privacy-policy text.
 */
final class PrivacyModule implements Module
{
    public function register(Plugin $plugin): void
    {
        add_filter('wp_privacy_personal_data_exporters', static function (array $exporters): array {
            $exporters['silivechat'] = [
                'exporter_friendly_name' => __('Live chat', 'sales-igniter-live-chat-ai-chatbot-lite'),
                'callback' => static fn (string $email, int $page = 1): array => self::exportPage($email, $page),
            ];

            return $exporters;
        });
        add_filter('wp_privacy_personal_data_erasers', static function (array $erasers): array {
            $erasers['silivechat'] = [
                'eraser_friendly_name' => __('Live chat', 'sales-igniter-live-chat-ai-chatbot-lite'),
                'callback' => static fn (string $email, int $page = 1): array => self::erasePage($email),
            ];

            return $erasers;
        });
        add_action('admin_init', static function (): void {
            if (function_exists('wp_add_privacy_policy_content')) {
                wp_add_privacy_policy_content(__('Sales Igniter Live Chat & AI Chatbot', 'sales-igniter-live-chat-ai-chatbot-lite'), self::policyText());
            }
        });
    }

    /** @return array{data: list<array<string, mixed>>, done: bool} */
    public static function exportPage(string $email, int $page): array
    {
        $contacts = Plugin::instance()->personalData()->contactsForEmail($email);
        $index = max(1, $page) - 1;
        if (! isset($contacts[$index])) {
            return ['data' => [], 'done' => true];
        }
        $items = Plugin::instance()->personalData()->export($contacts[$index]);
        Plugin::instance()->personalData()->audit('contact.export', $contacts[$index], ['items' => count($items), 'via' => 'wordpress']);

        return ['data' => $items, 'done' => $index + 1 >= count($contacts)];
    }

    /**
     * Erases one contact per call; WordPress calls again until `done`.
     *
     * @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool}
     */
    public static function erasePage(string $email): array
    {
        $contacts = Plugin::instance()->personalData()->contactsForEmail($email);
        if ($contacts === []) {
            // last: the address on its own, where it is no contact
            $rest = Plugin::instance()->personalData()->eraseAddress($email, 'wordpress');

            return ['items_removed' => $rest !== [], 'items_retained' => false, 'messages' => [], 'done' => true];
        }
        $removed = Plugin::instance()->personalData()->erase($contacts[0], 'wordpress');

        return [
            'items_removed' => $removed !== [],
            'items_retained' => false,
            'messages' => [],
            'done' => count($contacts) <= 1,
        ];
    }

    /** Suggested text for the site's privacy policy (Settings → Privacy → Policy guide). */
    public static function policyText(): string
    {
        $p = static fn (string $text): string => '<p>' . $text . '</p>';
        $s = static fn (string $text): string => '<p class="privacy-policy-tutorial">' . $text . '</p>';
        $settings = Plugin::instance()->settings();

        $parts = [
            'intro' => $s(__('Suggested text for the live chat. Edit it to match your settings: whether the AI answers and how long you keep chats.', 'sales-igniter-live-chat-ai-chatbot-lite')),
            'title' => '<h3>' . esc_html__('Live chat', 'sales-igniter-live-chat-ai-chatbot-lite') . '</h3>',
            'chat' => $p(__('When you use the chat on this site we keep what you write, the files you send, the name and email address you give us, and the time of each message, so our team can answer you and pick the conversation up later. If you are logged in, the chat is linked to your account.', 'sales-igniter-live-chat-ai-chatbot-lite')),
            'cookie' => $p(__('The chat sets a cookie (silc_vid) that recognises this browser for up to 12 months, so your conversations are still there on your next visit. It is needed for the chat to work. It is set when you start a chat, when you choose Agree in the chat terms, or, if you are logged in, when you open the chat. A page view sets nothing. The cookie holds only a random code. A second cookie (silc_terms) keeps your answer to the chat terms for up to 12 months. It is set when you start a chat, or when you choose Agree or Withdraw in the chat terms.', 'sales-igniter-live-chat-ai-chatbot-lite')),
            'ai' => $p(__('An AI assistant may answer first. Your messages are then sent to the AI provider this site uses to write the answer. We ask them not to keep or train on your data. You can ask for a person at any time.', 'sales-igniter-live-chat-ai-chatbot-lite')),
            'keep' => $p(sprintf(
                /* translators: %d: months */
                __('We keep conversations for %d months after the last message, then delete them.', 'sales-igniter-live-chat-ai-chatbot-lite'),
                $settings->int('retention.conversations_months')
            )),
            'rights' => $p(__('You can ask for a copy of everything the chat holds about you, or for all of it to be deleted, with the contact details on this page.', 'sales-igniter-live-chat-ai-chatbot-lite')),
        ];

        // phone numbers (2026-12-08): only on a site that asks for them or offers call backs
        if ($settings->get('prechat.phone') !== 'off' || $settings->bool('phone.callback')) {
            $parts = array_slice($parts, 0, 3, true)
                + ['phone' => $p(__('If you give us your phone number in the chat, we keep it with your details and use it only to call or text you about your conversation, for example when you ask us to call you back.', 'sales-igniter-live-chat-ai-chatbot-lite'))]
                + array_slice($parts, 3, null, true);
        }

        return implode('', (array) apply_filters('silc_policy_parts', $parts, $p, $s));
    }
}
