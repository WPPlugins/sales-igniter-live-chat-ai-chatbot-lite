<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Settings;

use SalesIgniter\LiveChat\Capabilities;
use SalesIgniter\LiveChat\Plugin;

/**
 * The setup checklist (PLAN §14.1 "Easy start"; QA LC-QA-12): what a new owner should look at, each step done when
 * the site shows it was done (a screen saved, the AI able to answer). Shown to administrators in
 * the inbox until every required step is done or they hide it. The 3-step first-run wizard is P8 ("onboarding
 * wizard polish"); this list is what P0–P7 owed.
 */
final class SetupChecklist
{
    public const OPTION = 'silc_setup';

    public function __construct(private readonly Plugin $plugin)
    {
    }

    /** Remembers which settings screens were saved (the `silc_settings_updated` action). */
    public static function remember(array $keys, Settings $settings): void
    {
        $state = self::state();
        foreach ($keys as $key) {
            $def = $settings->registry()->get((string) $key);
            if ($def !== null && ! isset($state['saved'][$def['screen']])) {
                $state['saved'][$def['screen']] = time();
            }
        }
        update_option(self::OPTION, $state, false);
    }

    /** @return array{saved: array<string, int>, dismissed: bool} */
    public static function state(): array
    {
        $state = get_option(self::OPTION, []);
        $state = is_array($state) ? $state : [];

        return ['saved' => is_array($state['saved'] ?? null) ? $state['saved'] : [], 'dismissed' => ! empty($state['dismissed'])];
    }

    public function dismiss(bool $dismissed): void
    {
        $state = self::state();
        $state['dismissed'] = $dismissed;
        update_option(self::OPTION, $state, false);
    }

    /**
     * @return array{items: list<array{id: string, title: string, line: string, link: string, done: bool, optional: bool}>, done: int, required: int, requiredDone: int, complete: bool, dismissed: bool}
     */
    public function read(int $userId): array
    {
        $state = self::state();
        $settings = $this->plugin->settings();
        $tz = $settings->string('hours.timezone');
        $items = [
            ['widget', __('Choose how the chat looks', 'sales-igniter-live-chat-ai-chatbot-lite'), __('Colours, the greeting, the launcher and where it sits.', 'sales-igniter-live-chat-ai-chatbot-lite'), '#/widget/look', $this->saved('widget', $state), false],
            ['routing', __('Decide who answers, and when', 'sales-igniter-live-chat-ai-chatbot-lite'), sprintf(
                /* translators: %s: a time zone such as Europe/Rome */
                __('People or the AI first, and your office hours (time zone %s).', 'sales-igniter-live-chat-ai-chatbot-lite'),
                $tz !== '' ? $tz : 'UTC'
            ), '#/routing', $this->saved('routing', $state), false],
            ['privacy', __('Check privacy and consent', 'sales-igniter-live-chat-ai-chatbot-lite'), __('The chat terms line and the text for your privacy policy.', 'sales-igniter-live-chat-ai-chatbot-lite'), '#/settings/privacy', $this->saved('privacy', $state), false],
            ['ai', __('Switch on the AI Chatbot', 'sales-igniter-live-chat-ai-chatbot-lite'), __('It answers from your docs and pages, cites them and hands over to a person.', 'sales-igniter-live-chat-ai-chatbot-lite'), '#/ai', $this->plugin->ai()->available(), true],
            ['team', __('Add your team', 'sales-igniter-live-chat-ai-chatbot-lite'), __('Give colleagues the Chat operator role in Users.', 'sales-igniter-live-chat-ai-chatbot-lite'), admin_url('users.php'), count($this->plugin->operators()->users()) > 1, true],
        ];
        $items = (array) apply_filters('silc_setup_items', $items, $userId, $this->plugin);
        $out = [];
        foreach ($items as [$id, $title, $line, $link, $done, $optional]) {
            $out[] = ['id' => $id, 'title' => $title, 'line' => $line, 'link' => $link, 'done' => (bool) $done, 'optional' => $optional];
        }
        $required = array_values(array_filter($out, static fn (array $i): bool => ! $i['optional']));
        $requiredDone = count(array_filter($required, static fn (array $i): bool => $i['done']));

        return [
            'items' => $out,
            'done' => count(array_filter($out, static fn (array $i): bool => $i['done'])),
            'required' => count($required),
            'requiredDone' => $requiredDone,
            'complete' => $requiredDone === count($required),
            'dismissed' => $state['dismissed'],
        ];
    }

    /** A screen counts as set up once it was saved, or when a value on it differs from the default (older sites). */
    private function saved(string $screen, array $state): bool
    {
        if (isset($state['saved'][$screen])) {
            return true;
        }
        $stored = (array) get_option(Settings::OPTION, []) + (array) get_option(Settings::PUBLIC_OPTION, []);
        foreach (array_keys($this->plugin->registry()->forScreen($screen)) as $key) {
            if (array_key_exists($key, $stored)) {
                return true;
            }
        }

        return false;
    }

    public static function canSee(): bool
    {
        return current_user_can(Capabilities::MANAGE_SETTINGS);
    }
}
