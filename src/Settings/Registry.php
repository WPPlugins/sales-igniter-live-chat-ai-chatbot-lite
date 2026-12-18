<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Settings;

use SalesIgniter\LiveChat\Ai\WordPressClient;
use WP_Error;

/**
 * The one list of settings (PLAN §14.1). Each setting is declared once here: key, type, default, allowed values,
 * secret or not, public (sent to the visitor widget) or not, and which screen shows it. It drives the defaults,
 * REST validation, the admin app's forms (through `schema()`), export/import and the setup checklist, so the UI and
 * the server can't drift apart. Lists such as saved replies live in the plugin's own tables, not here.
 *
 * Types: bool, int, number, string, text, html (limited HTML, `wp_kses`), enum, color, list (strings), hours (weekly
 * office hours), secret.
 */
final class Registry
{
    /** @var array<string, array<string, mixed>>|null */
    private ?array $definitions = null;

    /** @return array<string, array{label: string, description: string}> screen id => label, in menu order */
    public function screens(): array
    {
        return (array) apply_filters('silc_settings_screens', [
            'widget' => ['label' => __('Widget look', 'sales-igniter-live-chat-ai-chatbot-lite'), 'description' => __('Colours, texts, position and the questions asked before a chat.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'routing' => ['label' => __('Routing and hours', 'sales-igniter-live-chat-ai-chatbot-lite'), 'description' => __('Who answers first, office hours and what happens when nobody is online.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'ai' => ['label' => __('AI Chatbot', 'sales-igniter-live-chat-ai-chatbot-lite'), 'description' => __('Answers from your docs and pages, cites them, and hands over to a person when it should.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'knowledge' => ['label' => __('Knowledge', 'sales-igniter-live-chat-ai-chatbot-lite'), 'description' => __('What the AI may read, and how fresh it must be.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'operators' => ['label' => __('Operators', 'sales-igniter-live-chat-ai-chatbot-lite'), 'description' => __('Presence, collisions and how chats are shared out.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'notifications' => ['label' => __('Notifications', 'sales-igniter-live-chat-ai-chatbot-lite'), 'description' => __('Sounds, browser notifications and email alerts to the team.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'privacy' => ['label' => __('Privacy', 'sales-igniter-live-chat-ai-chatbot-lite'), 'description' => __('Consent, retention and spam limits.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'realtime' => ['label' => __('Realtime', 'sales-igniter-live-chat-ai-chatbot-lite'), 'description' => __('How often browsers check for new messages.', 'sales-igniter-live-chat-ai-chatbot-lite')],
        ]);
    }

    /** The site's time zone: an identifier such as Europe/Rome, an offset such as +05:30, or UTC. */
    public static function siteZone(): string
    {
        $zone = function_exists('wp_timezone_string') ? wp_timezone_string() : 'UTC';

        return self::isZone($zone) && $zone !== '+00:00' && $zone !== '-00:00' ? $zone : 'UTC';
    }

    /** A host name (live.example.com, localhost) or an IP address (QA LC-QA-21). */
    public static function isHost(string $value): bool
    {
        if (filter_var($value, FILTER_VALIDATE_IP) !== false) {
            return true;
        }

        return strlen($value) <= 253
            && preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$/i', $value) === 1;
    }

    /** A time zone identifier, or a fixed offset from UTC (WordPress allows "UTC+5:30" in Settings → General). */
    public static function isZone(string $value): bool
    {
        return in_array($value, timezone_identifiers_list(), true) || preg_match('/^[+-](0\d|1[0-4]):(00|15|30|45)$/', $value) === 1;
    }

    /** @return array<string, array<string, mixed>> */
    public function definitions(): array
    {
        if ($this->definitions !== null) {
            return $this->definitions;
        }
        $weekdays = [['08:00', '18:00']];
        $defs = [
            // ---- Widget look (public: sent to the widget) ------------------------------------------------------
            'widget.enabled' => ['type' => 'bool', 'default' => true, 'screen' => 'widget', 'section' => 'Widget', 'public' => true,
                'label' => __('Show the chat on the site', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'widget.accent' => ['type' => 'color', 'default' => '#F85112', 'screen' => 'widget', 'section' => 'Look', 'public' => true,
                'label' => __('Accent colour', 'sales-igniter-live-chat-ai-chatbot-lite'), 'help' => __('The launcher, buttons and unread counts.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'widget.header' => ['type' => 'color', 'default' => '#10243D', 'screen' => 'widget', 'section' => 'Look', 'public' => true,
                'label' => __('Header colour', 'sales-igniter-live-chat-ai-chatbot-lite'), 'help' => __('The header and the visitor’s own messages.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'widget.position' => ['type' => 'enum', 'default' => 'right', 'screen' => 'widget', 'section' => 'Look', 'public' => true,
                'options' => ['right' => __('Bottom right', 'sales-igniter-live-chat-ai-chatbot-lite'), 'left' => __('Bottom left', 'sales-igniter-live-chat-ai-chatbot-lite')],
                'label' => __('Position', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'widget.title' => ['type' => 'string', 'default' => 'Hi, how can we help?', 'max_length' => 80, 'screen' => 'widget', 'section' => 'Texts', 'public' => true,
                'label' => __('Greeting', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'widget.reply_time' => ['type' => 'string', 'default' => 'Usually replies in a few minutes', 'max_length' => 80, 'screen' => 'widget', 'section' => 'Texts', 'public' => true,
                'label' => __('Reply time line', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'widget.launcher_label' => ['type' => 'string', 'default' => '', 'max_length' => 30, 'screen' => 'widget', 'section' => 'Look', 'public' => true,
                'label' => __('Words next to the launcher', 'sales-igniter-live-chat-ai-chatbot-lite'), 'help' => __('For example "Chat with us". Empty: the round button only.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'widget.show_team' => ['type' => 'bool', 'default' => true, 'screen' => 'widget', 'section' => 'Look', 'public' => true,
                'label' => __('Show who is online in the header', 'sales-igniter-live-chat-ai-chatbot-lite'), 'help' => __('First names and initials only, never photos.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'widget.away_text' => ['type' => 'string', 'default' => "Nobody from the team is online right now. Leave your email and your question, and they'll write to you.", 'max_length' => 160, 'screen' => 'widget', 'section' => 'Texts', 'public' => true,
                'label' => __('When nobody is online', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'widget.phones' => ['type' => 'bool', 'default' => true, 'screen' => 'widget', 'section' => 'Where it shows', 'public' => true,
                'label' => __('Show the chat on phones', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'widget.hide_on' => ['type' => 'list', 'default' => [], 'max_items' => 30, 'max_length' => 200, 'screen' => 'widget', 'section' => 'Where it shows',
                'label' => __('Hide on these pages', 'sales-igniter-live-chat-ai-chatbot-lite'), 'help' => __('Addresses that contain any of these, one per line, e.g. /checkout/ or /wp-login.php.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'csat.enabled' => ['type' => 'bool', 'default' => true, 'screen' => 'widget', 'section' => 'After the chat', 'public' => true,
                'label' => __('Ask visitors to rate the chat when it is resolved', 'sales-igniter-live-chat-ai-chatbot-lite'), 'help' => __('Good or bad, with an optional comment. Ratings show in the inbox.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'csat.question' => ['type' => 'string', 'default' => 'How was this chat?', 'max_length' => 80, 'screen' => 'widget', 'section' => 'After the chat', 'public' => true,
                'label' => __('Question', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'prechat.enabled' => ['type' => 'bool', 'default' => true, 'screen' => 'routing', 'section' => 'Questions before the chat', 'public' => true,
                'label' => __('Ask questions before the chat', 'sales-igniter-live-chat-ai-chatbot-lite'), 'help' => __('Logged-in WordPress users always skip them.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'prechat.name' => ['type' => 'enum', 'default' => 'optional', 'screen' => 'routing', 'section' => 'Questions before the chat', 'public' => true,
                'options' => ['off' => __('Off', 'sales-igniter-live-chat-ai-chatbot-lite'), 'optional' => __('Optional', 'sales-igniter-live-chat-ai-chatbot-lite'), 'required' => __('Required', 'sales-igniter-live-chat-ai-chatbot-lite')],
                'label' => __('Name', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'prechat.email' => ['type' => 'enum', 'default' => 'required_offline', 'screen' => 'routing', 'section' => 'Questions before the chat', 'public' => true,
                'options' => ['off' => __('Off', 'sales-igniter-live-chat-ai-chatbot-lite'), 'optional' => __('Optional', 'sales-igniter-live-chat-ai-chatbot-lite'), 'required_offline' => __('Optional, but required when nobody is online', 'sales-igniter-live-chat-ai-chatbot-lite'), 'required' => __('Required', 'sales-igniter-live-chat-ai-chatbot-lite')],
                'label' => __('Email', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'prechat.phone' => ['type' => 'enum', 'default' => 'off', 'screen' => 'routing', 'section' => 'Questions before the chat', 'public' => true,
                'options' => ['off' => __('Off', 'sales-igniter-live-chat-ai-chatbot-lite'), 'optional' => __('Optional', 'sales-igniter-live-chat-ai-chatbot-lite'), 'required_offline' => __('Optional, but required when nobody is online', 'sales-igniter-live-chat-ai-chatbot-lite'), 'required' => __('Required', 'sales-igniter-live-chat-ai-chatbot-lite')],
                'label' => __('Phone', 'sales-igniter-live-chat-ai-chatbot-lite'), 'help' => __('With a country code picker. Saved on the contact in international form (+1 555 123 4567 becomes +15551234567).', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'prechat.topic' => ['type' => 'bool', 'default' => false, 'screen' => 'routing', 'section' => 'Questions before the chat', 'public' => true,
                'label' => __('Ask "What is it about?"', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'prechat.allow_skip' => ['type' => 'bool', 'default' => true, 'screen' => 'routing', 'section' => 'Questions before the chat', 'public' => true,
                'label' => __('Let visitors skip and just chat', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'prechat.privacy_text' => ['type' => 'string', 'default' => 'We use your email only to reply.', 'max_length' => 160, 'screen' => 'routing', 'section' => 'Questions before the chat', 'public' => true,
                'label' => __('Privacy line', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'phone.callback' => ['type' => 'bool', 'default' => false, 'screen' => 'routing', 'section' => 'Phone numbers', 'public' => true,
                'label' => __('Offer "Call me back" when nobody can answer', 'sales-igniter-live-chat-ai-chatbot-lite'), 'help' => __('The message form then asks for a phone number and a good time to call. Call-back requests show in the inbox until someone marks them done.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'phone.country' => ['type' => 'enum', 'default' => 'site', 'screen' => 'routing', 'section' => 'Phone numbers', 'public' => true,
                'options' => ['site' => __("This site's country", 'sales-igniter-live-chat-ai-chatbot-lite'), 'visitor' => __("The visitor's country (from their browser)", 'sales-igniter-live-chat-ai-chatbot-lite')],
                'label' => __('Country code to start with', 'sales-igniter-live-chat-ai-chatbot-lite'), 'help' => __("This site's country comes from WooCommerce's store address, else the site language.", 'sales-igniter-live-chat-ai-chatbot-lite')],
            'phone.consent_text' => ['type' => 'string', 'default' => 'We use your number only to call or text you about this chat.', 'max_length' => 160, 'screen' => 'routing', 'section' => 'Phone numbers', 'public' => true,
                'label' => __('Line under the phone field', 'sales-igniter-live-chat-ai-chatbot-lite')],

            // ---- Routing and hours -----------------------------------------------------------------------------
            'routing.default' => ['type' => 'enum', 'default' => 'person_then_ai', 'screen' => 'routing', 'section' => 'Who answers',
                'options' => [
                    'person_then_ai' => __('A person if one is online, else the AI, else the message form', 'sales-igniter-live-chat-ai-chatbot-lite'),
                    'ai_first' => __('The AI first; a person when asked', 'sales-igniter-live-chat-ai-chatbot-lite'),
                    'person_then_email' => __('A person if one is online, else the message form (no AI)', 'sales-igniter-live-chat-ai-chatbot-lite'),
                    'email_only' => __('Message form only', 'sales-igniter-live-chat-ai-chatbot-lite'),
                ],
                'label' => __('Default rule', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'routing.assign_strategy' => ['type' => 'enum', 'default' => 'round_robin', 'screen' => 'routing', 'section' => 'Who answers',
                'options' => ['round_robin' => __('Round robin', 'sales-igniter-live-chat-ai-chatbot-lite'), 'least_busy' => __('Least busy', 'sales-igniter-live-chat-ai-chatbot-lite'), 'none' => __('Nobody: operators pick chats up', 'sales-igniter-live-chat-ai-chatbot-lite')],
                'label' => __('Share chats between operators', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'routing.live_wait_minutes' => ['type' => 'int', 'default' => 5, 'min' => 1, 'max' => 60, 'screen' => 'routing', 'section' => 'Who answers', 'core' => 'routing.live_wait_minutes',
                'label' => __('Wait for a person (minutes)', 'sales-igniter-live-chat-ai-chatbot-lite'), 'help' => __('After that, the visitor is asked to leave their email.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'routing.reassign_minutes' => ['type' => 'int', 'default' => 5, 'min' => 0, 'max' => 120, 'screen' => 'routing', 'section' => 'Who answers',
                'label' => __('Move a chat to the next operator after (minutes)', 'sales-igniter-live-chat-ai-chatbot-lite'), 'help' => __('When its operator went away or offline and the visitor is still waiting. 0: never.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            // the AI steps in for a person who is online but silent (2026-10-12; core 0.3 AI step-in)
            'routing.ai_step_in_seconds' => ['type' => 'enum', 'default' => '60', 'screen' => 'routing', 'section' => 'Who answers',
                'options' => ['0' => __('Off', 'sales-igniter-live-chat-ai-chatbot-lite'), '30' => __('30 seconds', 'sales-igniter-live-chat-ai-chatbot-lite'), '60' => __('1 minute', 'sales-igniter-live-chat-ai-chatbot-lite'), '120' => __('2 minutes', 'sales-igniter-live-chat-ai-chatbot-lite'), '300' => __('5 minutes', 'sales-igniter-live-chat-ai-chatbot-lite')],
                'label' => __('Let the AI step in when nobody replies within', 'sales-igniter-live-chat-ai-chatbot-lite'),
                'help' => __('Someone is online but hasn’t answered yet: the AI helps in the meantime and says they can still join. Their first reply takes over. Also when a visitor asked for a person.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'routing.ai_step_in_after_reply' => ['type' => 'bool', 'default' => false, 'screen' => 'routing', 'section' => 'Who answers', 'core' => 'routing.ai_step_in_after_reply',
                'label' => __('Also after an operator has replied', 'sales-igniter-live-chat-ai-chatbot-lite'),
                'help' => __('Off: once a person has answered, the AI leaves the chat to them however long the next reply takes.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'hours.enabled' => ['type' => 'bool', 'default' => true, 'screen' => 'routing', 'section' => 'Office hours',
                'label' => __('Use office hours', 'sales-igniter-live-chat-ai-chatbot-lite'), 'help' => __('Outside hours operators show as away unless they switch themselves on.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            // the site's own zone (Settings → General) until the owner picks one (QA LC-QA-31)
            'hours.timezone' => ['type' => 'string', 'default' => self::siteZone(), 'max_length' => 64, 'screen' => 'routing', 'section' => 'Office hours', 'timezone' => true,
                'label' => __('Time zone', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'hours.week' => ['type' => 'hours', 'default' => ['mon' => $weekdays, 'tue' => $weekdays, 'wed' => $weekdays, 'thu' => $weekdays, 'fri' => $weekdays, 'sat' => [], 'sun' => []],
                'screen' => 'routing', 'section' => 'Office hours', 'label' => __('Weekly hours', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'hours.holidays' => ['type' => 'list', 'default' => ['12-24', '12-25', '12-26', '01-01'], 'pattern' => '/^(\d{4}-)?\d{2}-\d{2}$/', 'max_items' => 60,
                'screen' => 'routing', 'section' => 'Office hours', 'label' => __('Holidays', 'sales-igniter-live-chat-ai-chatbot-lite'), 'help' => __('MM-DD every year, or YYYY-MM-DD once.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'hours.closed' => ['type' => 'enum', 'default' => 'ai', 'screen' => 'routing', 'section' => 'Office hours',
                'options' => ['ai' => __('Closed: the AI answers', 'sales-igniter-live-chat-ai-chatbot-lite'), 'email' => __('Closed: show the message form', 'sales-igniter-live-chat-ai-chatbot-lite')],
                'label' => __('Outside hours', 'sales-igniter-live-chat-ai-chatbot-lite')],

            // ---- AI agent --------------------------------------------------------------------------------------
            'ai.enabled' => ['type' => 'bool', 'default' => false, 'screen' => 'ai', 'section' => 'Agent',
                'label' => __('AI Chatbot on', 'sales-igniter-live-chat-ai-chatbot-lite'), 'help' => __('Needs a key for the answer model (Keys, below). Until then, chats go to people and the message form.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'ai.provider' => ['type' => 'enum', 'default' => 'openrouter', 'screen' => 'ai', 'section' => 'Model',
                'options' => ['openrouter' => 'OpenRouter', 'anthropic' => __('Anthropic API', 'sales-igniter-live-chat-ai-chatbot-lite'), 'openai' => 'OpenAI', 'google' => 'Google', 'compatible' => __('Any OpenAI-compatible URL', 'sales-igniter-live-chat-ai-chatbot-lite')]
                    + (WordPressClient::available() ? ['wordpress' => __('WordPress AI Client (Settings > Connectors)', 'sales-igniter-live-chat-ai-chatbot-lite')] : []),
                'label' => __('Provider', 'sales-igniter-live-chat-ai-chatbot-lite'),
                'help' => WordPressClient::available() ? __('The WordPress AI Client answers with the provider you connected there, so the models below aren’t used. It is the choice for a new site that has one connected. Answers arrive whole, and the monthly budget can’t count them. Searching your pages with embeddings still needs your own key below; without one, search is keyword-only. Other providers use the key you enter here.', 'sales-igniter-live-chat-ai-chatbot-lite') : ''],
            'ai.model' => ['type' => 'string', 'default' => 'deepseek/deepseek-v4.1-flash', 'max_length' => 191, 'required' => true, 'screen' => 'ai', 'section' => 'Model',
                'label' => __('Answer model', 'sales-igniter-live-chat-ai-chatbot-lite'), 'help' => __('DeepSeek V4.1 Flash: $0.30 / $1.20 per million tokens, best score per dollar in our test.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'ai.fallback_model' => ['type' => 'string', 'default' => 'anthropic/claude-haiku-5.5', 'max_length' => 191, 'screen' => 'ai', 'section' => 'Model',
                'label' => __('Fallback model', 'sales-igniter-live-chat-ai-chatbot-lite'), 'help' => __('Used on an error or when the first word takes more than 8 seconds.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'ai.embed_model' => ['type' => 'string', 'default' => 'voyageai/voyage-4-lite', 'max_length' => 191, 'screen' => 'ai', 'section' => 'Model',
                'label' => __('Embeddings model', 'sales-igniter-live-chat-ai-chatbot-lite'), 'help' => __('Needs your own OpenRouter, OpenAI or compatible key; the WordPress AI Client is not used for it. Without embeddings, keyword search only.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'ai.base_url' => ['type' => 'string', 'default' => '', 'max_length' => 255, 'url' => true, 'screen' => 'ai', 'section' => 'Model',
                'label' => __('API URL (OpenAI-compatible)', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'ai.openrouter_key' => ['type' => 'secret', 'screen' => 'ai', 'section' => 'Keys', 'label' => __('OpenRouter key', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'ai.anthropic_key' => ['type' => 'secret', 'screen' => 'ai', 'section' => 'Keys', 'label' => __('Anthropic API key', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'ai.openai_key' => ['type' => 'secret', 'screen' => 'ai', 'section' => 'Keys', 'label' => __('OpenAI key', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'ai.google_key' => ['type' => 'secret', 'screen' => 'ai', 'section' => 'Keys', 'label' => __('Google key', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'ai.compatible_key' => ['type' => 'secret', 'screen' => 'ai', 'section' => 'Keys', 'label' => __('Key for the compatible URL', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'ai.zero_retention' => ['type' => 'bool', 'default' => true, 'screen' => 'ai', 'section' => 'Privacy',
                'label' => __('Zero-data-retention hosts only', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'ai.mask_pii' => ['type' => 'bool', 'default' => true, 'screen' => 'ai', 'section' => 'Privacy',
                'label' => __('Hide emails and phone numbers from the model', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'ai.budget_month_usd' => ['type' => 'number', 'default' => 20.0, 'min' => 0, 'max' => 10000, 'screen' => 'ai', 'section' => 'Budget',
                'label' => __('Monthly budget (US$)', 'sales-igniter-live-chat-ai-chatbot-lite'), 'help' => __('When it is reached, new chats go to a person or the message form, and admins get an email.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'ai.tone' => ['type' => 'enum', 'default' => 'friendly', 'screen' => 'ai', 'section' => 'Tone and instructions',
                'options' => ['friendly' => __('Friendly and brief', 'sales-igniter-live-chat-ai-chatbot-lite'), 'neutral' => __('Neutral', 'sales-igniter-live-chat-ai-chatbot-lite'), 'formal' => __('Formal', 'sales-igniter-live-chat-ai-chatbot-lite')],
                'label' => __('Tone', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'ai.language' => ['type' => 'enum', 'default' => 'visitor', 'screen' => 'ai', 'section' => 'Tone and instructions',
                'options' => ['visitor' => __("The visitor's language", 'sales-igniter-live-chat-ai-chatbot-lite'), 'site' => __("The site's language", 'sales-igniter-live-chat-ai-chatbot-lite')],
                'label' => __('Reply language', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'ai.instructions' => ['type' => 'text', 'default' => '', 'max_length' => 4000, 'screen' => 'ai', 'section' => 'Tone and instructions',
                'label' => __('Extra instructions', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'ai.handoff_after_replies' => ['type' => 'int', 'default' => 6, 'min' => 1, 'max' => 50, 'screen' => 'ai', 'section' => 'When the AI hands over',
                'label' => __('Offer a person after this many AI replies', 'sales-igniter-live-chat-ai-chatbot-lite')],

            // ---- Knowledge -------------------------------------------------------------------------------------
            'kb.auto_reindex' => ['type' => 'bool', 'default' => true, 'screen' => 'knowledge', 'section' => 'Index',
                'label' => __('Re-index a page when it is updated', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'kb.stale_months' => ['type' => 'int', 'default' => 12, 'min' => 1, 'max' => 120, 'screen' => 'knowledge', 'section' => 'Index',
                'label' => __('Flag pages older than (months)', 'sales-igniter-live-chat-ai-chatbot-lite'), 'help' => __('Flagged pages need an operator to allow them before the AI uses them.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'kb.rendered_pages' => ['type' => 'bool', 'default' => true, 'screen' => 'knowledge', 'section' => 'Index',
                'label' => __('Read page-builder pages as visitors see them', 'sales-igniter-live-chat-ai-chatbot-lite'), 'help' => __('On: a page drawn by a page builder (Elementor, Divi, Beaver Builder, WPBakery, Bricks, Oxygen, Breakdance, Thrive), or a page with little text in the editor, is read from the published page, without its menus and comments. Off: only the text in the editor.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'kb.confidence' => ['type' => 'bool', 'default' => true, 'screen' => 'knowledge', 'section' => 'Index',
                'label' => __('Say “I don’t know” when nothing matches the question well', 'sales-igniter-live-chat-ai-chatbot-lite'), 'help' => __('On: when no page, Answer or website section is close to the question, the AI gets no sources, says it doesn’t know and offers a person instead of stretching a poor match.', 'sales-igniter-live-chat-ai-chatbot-lite')],

            // ---- Email -----------------------------------------------------------------------------------------
            'identity.trust_wp_emails' => ['type' => 'bool', 'default' => false, 'screen' => 'privacy', 'section' => 'Identity', 'core' => 'identity.trust_platform_account_emails',
                'label' => __('Trust WordPress account emails as verified', 'sales-igniter-live-chat-ai-chatbot-lite'), 'help' => __('Off by default: shops create accounts at checkout without confirming the address.', 'sales-igniter-live-chat-ai-chatbot-lite')],

            // ---- Operators -------------------------------------------------------------------------------------
            'operators.away_after_minutes' => ['type' => 'int', 'default' => 5, 'min' => 1, 'max' => 120, 'screen' => 'operators', 'section' => 'Presence',
                'label' => __('Away after no activity (minutes)', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'operators.max_chats' => ['type' => 'int', 'default' => 0, 'min' => 0, 'max' => 100, 'screen' => 'operators', 'section' => 'Presence',
                'label' => __('Default maximum chats per operator', 'sales-igniter-live-chat-ai-chatbot-lite'), 'help' => __('0 means no limit.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'operators.confirm_second_reply' => ['type' => 'bool', 'default' => true, 'screen' => 'operators', 'section' => 'Collisions',
                'label' => __('Ask before replying when someone else is replying', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'inbox.reply_preview' => ['type' => 'enum', 'default' => 'last_reply', 'screen' => 'operators', 'section' => 'Inbox',
                'options' => [
                    'last_reply' => __('Show my last reply (↩ You: …)', 'sales-igniter-live-chat-ai-chatbot-lite'),
                    'customer_message' => __('Keep the customer’s last message', 'sales-igniter-live-chat-ai-chatbot-lite'),
                ],
                'label' => __('Inbox list preview when you replied last', 'sales-igniter-live-chat-ai-chatbot-lite'),
                'help' => __('Choose what the left column shows after your team replies: your latest reply text (default) or the customer’s last message alongside the “You replied” badge.', 'sales-igniter-live-chat-ai-chatbot-lite')],

            // ---- Notifications ---------------------------------------------------------------------------------
            'notify.sound' => ['type' => 'bool', 'default' => true, 'screen' => 'notifications', 'section' => 'In the app', 'label' => __('Play a sound', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'notify.browser' => ['type' => 'bool', 'default' => true, 'screen' => 'notifications', 'section' => 'In the app', 'label' => __('Browser notifications while any admin tab is open', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'notify.email_message_left' => ['type' => 'bool', 'default' => true, 'screen' => 'notifications', 'section' => 'Email alerts',
                'label' => __('Email the team when a visitor leaves a message', 'sales-igniter-live-chat-ai-chatbot-lite'), 'help' => __('Goes out when nobody can answer. Press Reply on the email to write to the visitor.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            // two emails, a switch each: "has waited N minutes", and the one for a visitor who asked for a person; both
            // wait until the visitor's last message is N minutes old (EmailAlerts)
            'notify.email_waiting' => ['type' => 'bool', 'default' => true, 'screen' => 'notifications', 'section' => 'Email alerts',
                'label' => __('Email operators when a chat waits for an answer', 'sales-igniter-live-chat-ai-chatbot-lite'), 'help' => __('The “… has waited 3 minutes for an answer” email: once per chat, when the visitor’s last message still has no reply after the minutes below. Off: no such emails.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'notify.email_waiting_minutes' => ['type' => 'int', 'default' => 3, 'min' => 1, 'max' => 120, 'screen' => 'notifications', 'section' => 'Email alerts',
                'label' => __('Minutes a chat waits before an email', 'sales-igniter-live-chat-ai-chatbot-lite'), 'help' => __('How long the visitor’s last message goes unanswered first. Both emails here wait this long.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'notify.email_escalation' => ['type' => 'bool', 'default' => true, 'screen' => 'notifications', 'section' => 'Email alerts',
                'label' => __('Email when a visitor asks for a person and nobody answers', 'sales-igniter-live-chat-ai-chatbot-lite'), 'help' => __('A different email from the waiting one: “… asked for a person and nobody has answered”, to the whole team, once a request for a person has run out of time and the minutes above have passed. It has its own switch, so it still goes when the waiting email is off.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'notify.admin_alerts' => ['type' => 'bool', 'default' => true, 'screen' => 'notifications', 'section' => 'Email alerts',
                'label' => __('Email admins when the AI budget is reached (once a month at most)', 'sales-igniter-live-chat-ai-chatbot-lite')],

            // ---- Privacy ---------------------------------------------------------------------------------------
            'privacy.consent' => ['type' => 'enum', 'default' => 'auto', 'screen' => 'privacy', 'section' => 'Consent',
                'options' => [
                    'auto' => __('Automatic: si_consent cookie, else the WP Consent API, else allowed', 'sales-igniter-live-chat-ai-chatbot-lite'),
                    'si_consent' => __('The si_consent cookie', 'sales-igniter-live-chat-ai-chatbot-lite'),
                    'wp_consent_api' => __('The WP Consent API', 'sales-igniter-live-chat-ai-chatbot-lite'),
                    'always' => __('Always allowed (no consent banner here)', 'sales-igniter-live-chat-ai-chatbot-lite'),
                    'never' => __('Never: keep only what people write in the chat', 'sales-igniter-live-chat-ai-chatbot-lite'),
                ],
                'label' => __('Visitor consent comes from', 'sales-igniter-live-chat-ai-chatbot-lite'), 'help' => __('Global Privacy Control counts as no unless the visitor said yes on the banner. Starting a chat counts as yes while the chat terms line is on, except for visitors who declined the banner: they can still chat.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'privacy.terms_line' => ['type' => 'bool', 'default' => true, 'screen' => 'privacy', 'section' => 'Chat terms', 'public' => true,
                'label' => __('Show the chat terms line', 'sales-igniter-live-chat-ai-chatbot-lite'),
                'help' => __('“By chatting you agree to our chat terms” under the Start chat button, with a dialog to read them, agree or withdraw. Off: only the banner decides.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'privacy.terms_text' => ['type' => 'html', 'default' => \SalesIgniter\LiveChat\Visitors\ChatTerms::defaultText(), 'max_length' => 4000, 'screen' => 'privacy', 'section' => 'Chat terms',
                'label' => __('Chat terms', 'sales-igniter-live-chat-ai-chatbot-lite'),
                'help' => __('Shown in the dialog, with a link to your privacy policy page. Paragraphs, bold, italics, lists and links. {conversations_months} becomes the number under “Keep data for”. Empty: the default text.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'receipts.enabled' => ['type' => 'bool', 'default' => true, 'screen' => 'privacy', 'section' => 'Read receipts',
                'label' => __('Read receipts: show when customers open your emails and see your chat messages', 'sales-igniter-live-chat-ai-chatbot-lite'),
                'help' => __('Shows the time each message was seen, in the chat and by email. Emails carry a tiny image from your own site that records when it is opened, never an IP address. Off: no image is added and no seen times are recorded; times already stored stay visible.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'analytics.gtag' => ['type' => 'bool', 'default' => false, 'screen' => 'privacy', 'section' => 'Analytics',
                'label' => __('Send chat events to Google Analytics (gtag)', 'sales-igniter-live-chat-ai-chatbot-lite'),
                'help' => __('chat_started when a visitor sends their first message (chat_source: launcher or operator) and chat_lead when they give their email in the chat, once per conversation, with no message text, email or name. It only does anything when your site already loads gtag (many sites hold it until the visitor accepts cookies, and then nothing is sent). Never sent for staff. Mark them as key events in Google Analytics to use them in Google Ads.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'privacy.rate_visitor_10min' => ['type' => 'int', 'default' => 20, 'min' => 1, 'max' => 1000, 'screen' => 'privacy', 'section' => 'Spam and limits',
                'label' => __('Messages per visitor in 10 minutes', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'privacy.rate_ip_hour' => ['type' => 'int', 'default' => 60, 'min' => 1, 'max' => 10000, 'screen' => 'privacy', 'section' => 'Spam and limits',
                'label' => __('Messages per network address in an hour', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'retention.anonymous_days' => ['type' => 'int', 'default' => 180, 'min' => 1, 'max' => 3650, 'screen' => 'privacy', 'section' => 'Keep data for', 'label' => __('Anonymous visitors with no conversation (days)', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'retention.conversations_months' => ['type' => 'int', 'default' => 24, 'min' => 1, 'max' => 240, 'screen' => 'privacy', 'section' => 'Keep data for', 'label' => __('Conversations after the last message (months)', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'retention.audit_days' => ['type' => 'int', 'default' => 365, 'min' => 1, 'max' => 3650, 'screen' => 'privacy', 'section' => 'Keep data for', 'label' => __('Audit log (days)', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'retention.ai_usage_months' => ['type' => 'int', 'default' => 13, 'min' => 1, 'max' => 120, 'screen' => 'privacy', 'section' => 'Keep data for', 'label' => __('AI usage ledger (months)', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'privacy.delete_data_on_uninstall' => ['type' => 'bool', 'default' => false, 'screen' => 'privacy', 'section' => 'Uninstall',
                'label' => __('Delete all chat data when the plugin is deleted', 'sales-igniter-live-chat-ai-chatbot-lite'),
                'help' => __('Its tables, settings, saved views and the private files (chat files). Off: deleting the plugin keeps them, so a reinstall picks up where you left off.', 'sales-igniter-live-chat-ai-chatbot-lite')],

            // ---- Realtime --------------------------------------------------------------------------------------
            'realtime.poll_active_seconds' => ['type' => 'int', 'default' => 3, 'min' => 1, 'max' => 60, 'screen' => 'realtime', 'section' => 'Polling', 'public' => true,
                'label' => __('Poll while a chat is active (seconds)', 'sales-igniter-live-chat-ai-chatbot-lite')],
            'realtime.poll_idle_seconds' => ['type' => 'int', 'default' => 10, 'min' => 2, 'max' => 120, 'screen' => 'realtime', 'section' => 'Polling', 'public' => true,
                'label' => __('Poll while a chat is open but quiet (seconds)', 'sales-igniter-live-chat-ai-chatbot-lite')],

        ];
        /** @var array<string, array<string, mixed>> $defs */
        $defs = (array) apply_filters('silc_settings_definitions', $defs);
        foreach ($defs as $key => &$def) {
            $def['key'] = $key;
            $def['public'] ??= false;
            if ($def['type'] === 'secret') {
                $def['default'] = null;
            }
        }
        unset($def);

        /** @var array<string, array<string, mixed>> $defs */
        $defs = apply_filters('silc_settings_registry', $defs);

        return $this->definitions = $defs;
    }

    /** @return array<string, mixed>|null */
    public function get(string $key): ?array
    {
        return $this->definitions()[$key] ?? null;
    }

    public function has(string $key): bool
    {
        return isset($this->definitions()[$key]);
    }

    public function isSecret(string $key): bool
    {
        return ($this->get($key)['type'] ?? null) === 'secret';
    }

    public function isPublic(string $key): bool
    {
        return (bool) ($this->get($key)['public'] ?? false);
    }

    public function default(string $key): mixed
    {
        return $this->get($key)['default'] ?? null;
    }

    /** @return array<string, array<string, mixed>> */
    public function forScreen(string $screen): array
    {
        return array_filter($this->definitions(), static fn (array $d): bool => $d['screen'] === $screen);
    }

    /**
     * Cleans and checks one value against its declaration. Returns the clean value or a WP_Error that says how to
     * fix it (shown next to the field).
     */
    public function validate(string $key, mixed $value): mixed
    {
        $def = $this->get($key);
        if ($def === null) {
            /* translators: %s: text filled in by the plugin. */
            return new WP_Error('silc_unknown_setting', sprintf(__('There is no setting called %s.', 'sales-igniter-live-chat-ai-chatbot-lite'), $key), ['status' => 400, 'key' => $key]);
        }
        $label = (string) $def['label'];
        switch ($def['type']) {
            case 'bool':
                if (is_bool($value)) {
                    return $value;
                }
                if (in_array($value, [0, 1, '0', '1', 'true', 'false'], true)) {
                    return in_array($value, [1, '1', 'true'], true);
                }

                /* translators: %s: text filled in by the plugin. */
                return $this->error($key, sprintf(__('%s must be on or off.', 'sales-igniter-live-chat-ai-chatbot-lite'), $label));
            case 'int':
                if (is_string($value) && preg_match('/^\s*-?\d+\s*$/', $value) === 1) {
                    $value = (int) $value;
                } elseif (is_float($value) && floor($value) === $value) {
                    $value = (int) $value;
                }
                if (! is_int($value)) {
                    /* translators: %s: text filled in by the plugin. */
                    return $this->error($key, sprintf(__('%s must be a whole number.', 'sales-igniter-live-chat-ai-chatbot-lite'), $label));
                }

                return $this->range($key, $def, $value);
            case 'number':
                if (! is_numeric($value)) {
                    /* translators: %s: text filled in by the plugin. */
                    return $this->error($key, sprintf(__('%s must be a number.', 'sales-igniter-live-chat-ai-chatbot-lite'), $label));
                }

                return $this->range($key, $def, round((float) $value, 4));
            case 'html':
                // the chat terms: limited HTML (Visitors\ChatTerms::allowedHtml), sanitised again when shown
                if (! is_string($value)) {
                    /* translators: %s: text filled in by the plugin. */
                    return $this->error($key, sprintf(__('%s must be text.', 'sales-igniter-live-chat-ai-chatbot-lite'), $label));
                }
                $value = trim(wp_kses($value, \SalesIgniter\LiveChat\Visitors\ChatTerms::allowedHtml()));
                $max = (int) ($def['max_length'] ?? 4000);
                if (mb_strlen($value) > $max) {
                    /* translators: %1$s: text filled in by the plugin; %2$d: a number. */
                    return $this->error($key, sprintf(__('%1$s can be at most %2$d characters.', 'sales-igniter-live-chat-ai-chatbot-lite'), $label, $max));
                }

                return $value;
            case 'string':
            case 'text':
                if (! is_string($value)) {
                    /* translators: %s: the name of a setting. */
                    return $this->error($key, sprintf(__('%s must be text.', 'sales-igniter-live-chat-ai-chatbot-lite'), $label));
                }
                $value = $def['type'] === 'text' ? sanitize_textarea_field($value) : sanitize_text_field($value);
                $max = (int) ($def['max_length'] ?? 191);
                if (mb_strlen($value) > $max) {
                    /* translators: 1: the name of a setting, 2: a number of characters. */
                    return $this->error($key, sprintf(__('%1$s can be at most %2$d characters.', 'sales-igniter-live-chat-ai-chatbot-lite'), $label, $max));
                }
                if (! empty($def['required']) && trim($value) === '') {
                    /* translators: %s: text filled in by the plugin. */
                    return $this->error($key, sprintf(__('%s can’t be empty.', 'sales-igniter-live-chat-ai-chatbot-lite'), $label));
                }
                if (! empty($def['url']) && $value !== '' && ! wp_http_validate_url($value)) {
                    /* translators: %s: text filled in by the plugin. */
                    return $this->error($key, sprintf(__('%s must be a full https:// address.', 'sales-igniter-live-chat-ai-chatbot-lite'), $label));
                }
                if (! empty($def['host']) && $value !== '') {
                    // "https://live.example.com/" is understood (the client strips it too); anything else must be a host
                    $value = strtolower((string) preg_replace('~^[a-z]+://~i', '', rtrim(trim($value), '/')));
                    if (! self::isHost($value)) {
                        /* translators: %s: text filled in by the plugin. */
                        return $this->error($key, sprintf(__('%s must be a host name such as live.example.com or an IP address, without a path or port.', 'sales-igniter-live-chat-ai-chatbot-lite'), $label));
                    }
                }
                if (! empty($def['timezone']) && ! self::isZone($value)) {
                    /* translators: %s: text filled in by the plugin. */
                    return $this->error($key, sprintf(__('%s must be a time zone such as Europe/London, UTC or +05:30.', 'sales-igniter-live-chat-ai-chatbot-lite'), $label));
                }

                return $value;
            case 'enum':
                $options = array_map('strval', array_keys((array) $def['options']));
                if (! is_string($value) || ! in_array($value, $options, true)) {
                    /* translators: %1$s: text filled in by the plugin; %2$s: text filled in by the plugin. */
                    return $this->error($key, sprintf(__('%1$s must be one of: %2$s.', 'sales-igniter-live-chat-ai-chatbot-lite'), $label, implode(', ', $options)));
                }

                return $value;
            case 'color':
                if (! is_string($value) || preg_match('/^#[0-9a-fA-F]{6}$/', $value) !== 1) {
                    /* translators: %s: text filled in by the plugin. */
                    return $this->error($key, sprintf(__('%s must be a colour like #F85112.', 'sales-igniter-live-chat-ai-chatbot-lite'), $label));
                }

                return strtoupper($value);
            case 'list':
                if (is_string($value)) {
                    $value = preg_split('/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                }
                if (! is_array($value)) {
                    /* translators: %s: text filled in by the plugin. */
                    return $this->error($key, sprintf(__('%s must be a list.', 'sales-igniter-live-chat-ai-chatbot-lite'), $label));
                }
                $clean = [];
                foreach ($value as $item) {
                    if (! is_scalar($item)) {
                        /* translators: %s: text filled in by the plugin. */
                        return $this->error($key, sprintf(__('%s must be a list of words.', 'sales-igniter-live-chat-ai-chatbot-lite'), $label));
                    }
                    $item = sanitize_text_field((string) $item);
                    if ($item === '') {
                        continue;
                    }
                    if (isset($def['pattern']) && preg_match((string) $def['pattern'], $item) !== 1) {
                        /* translators: %1$s: text filled in by the plugin; %2$s: text filled in by the plugin. */
                        return $this->error($key, sprintf(__('"%1$s" is not valid in %2$s.', 'sales-igniter-live-chat-ai-chatbot-lite'), $item, $label));
                    }
                    $clean[] = $item;
                }
                if (count($clean) > (int) ($def['max_items'] ?? 100)) {
                    /* translators: %s: text filled in by the plugin. */
                    return $this->error($key, sprintf(__('%s has too many entries.', 'sales-igniter-live-chat-ai-chatbot-lite'), $label));
                }

                return array_values(array_unique($clean));
            case 'hours':
                return $this->validateHours($key, $label, $value);
            case 'secret':
                if (! is_string($value) || trim($value) === '' || strlen($value) > 4096) {
                    /* translators: %s: text filled in by the plugin. */
                    return $this->error($key, sprintf(__('%s must be the key as text.', 'sales-igniter-live-chat-ai-chatbot-lite'), $label));
                }

                return trim($value);
        }

        return $this->error($key, 'Unknown type');
    }

    /**
     * A JSON-schema description of every setting for the admin app (labels, help, options, limits). Secrets carry
     * no value here; their state comes from the settings endpoint. A setting that does nothing on this site comes
     * `disabled` with a `notice` saying what it needs (the form shows it greyed out; the stored value is kept).
     *
     * @return array<string, mixed>
     */
    public function schema(): array
    {
        $fields = [];
        $unavailable = $this->unavailable();
        foreach ($this->definitions() as $key => $def) {
            $field = [
                'key' => $key,
                'type' => $def['type'],
                'screen' => $def['screen'],
                'section' => $def['section'] ?? '',
                'label' => $def['label'],
                'help' => $def['help'] ?? '',
                'default' => $def['default'] ?? null,
                'public' => (bool) $def['public'],
            ];
            foreach (['options', 'min', 'max', 'max_length', 'max_items'] as $extra) {
                if (isset($def[$extra])) {
                    $field[$extra] = $def[$extra];
                }
            }
            if (! empty($def['timezone'])) {
                // picked from a list, like Settings → General (QA LC-QA-34); offsets are added by the app
                $field['zones'] = timezone_identifiers_list();
            }
            if (isset($unavailable[$key])) {
                $field['disabled'] = true;
                $field['notice'] = $unavailable[$key];
            }
            $fields[] = $field;
        }

        return ['screens' => $this->screens(), 'fields' => $fields];
    }

    /**
     * Settings that do nothing on this site, with what they need.
     *
     * @return array<string, string>
     */
    private function unavailable(): array
    {
        return (array) apply_filters('silc_settings_unavailable', []);
    }

    /** @param array<string, mixed> $def */
    private function range(string $key, array $def, int|float $value): mixed
    {
        if (isset($def['min']) && $value < $def['min'] || isset($def['max']) && $value > $def['max']) {
            /* translators: %1$s: text filled in by the plugin; %2$s: text filled in by the plugin; %3$s: text filled in by the plugin. */
            return $this->error($key, sprintf(__('%1$s must be between %2$s and %3$s.', 'sales-igniter-live-chat-ai-chatbot-lite'), (string) $def['label'], (string) ($def['min'] ?? '…'), (string) ($def['max'] ?? '…')));
        }

        return $value;
    }

    private function validateHours(string $key, string $label, mixed $value): mixed
    {
        if (! is_array($value)) {
            /* translators: %s: text filled in by the plugin. */
            return $this->error($key, sprintf(__('%s must list hours for each day.', 'sales-igniter-live-chat-ai-chatbot-lite'), $label));
        }
        $clean = [];
        foreach (['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as $day) {
            $ranges = $value[$day] ?? [];
            if (! is_array($ranges)) {
                /* translators: %s: text filled in by the plugin. */
                return $this->error($key, sprintf(__('%s: each day needs a list of from–to times.', 'sales-igniter-live-chat-ai-chatbot-lite'), $label));
            }
            $clean[$day] = [];
            foreach ($ranges as $range) {
                if (! is_array($range) || count($range) !== 2) {
                    /* translators: %s: text filled in by the plugin. */
                    return $this->error($key, sprintf(__('%s: each range needs a start and an end.', 'sales-igniter-live-chat-ai-chatbot-lite'), $label));
                }
                [$from, $to] = array_values($range);
                foreach ([$from, $to] as $t) {
                    if (! is_string($t) || preg_match('/^([01]\d|2[0-3]):[0-5]\d$|^24:00$/', $t) !== 1) {
                        /* translators: %s: text filled in by the plugin. */
                        return $this->error($key, sprintf(__('%s: times look like 08:00 or 17:30.', 'sales-igniter-live-chat-ai-chatbot-lite'), $label));
                    }
                }
                if (strcmp((string) $from, (string) $to) >= 0) {
                    /* translators: %s: text filled in by the plugin. */
                    return $this->error($key, sprintf(__('%s: each range must end after it starts.', 'sales-igniter-live-chat-ai-chatbot-lite'), $label));
                }
                $clean[$day][] = [(string) $from, (string) $to];
            }
        }

        return $clean;
    }

    private function error(string $key, string $message): WP_Error
    {
        return new WP_Error('silc_invalid_setting', $message, ['status' => 400, 'key' => $key]);
    }
}
