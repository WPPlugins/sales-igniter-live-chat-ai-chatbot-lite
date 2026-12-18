<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Settings;

use Silc\Vendor\SalesIgniter\ConversationCore\Config;
use WP_Error;

/**
 * Reads and writes settings through the registry (PLAN §14.1). Plain settings live in one option `silc_settings`
 * (autoload off); the widget's public settings in a small autoloaded option `silc_widget`, so the visitor widget
 * loads with no extra queries; secrets go to `Secrets`. Only values that differ from the default are stored.
 */
final class Settings
{
    public const OPTION = 'silc_settings';

    public const PUBLIC_OPTION = 'silc_widget';

    /** @var array<string, mixed>|null */
    private ?array $private = null;

    /** @var array<string, mixed>|null */
    private ?array $public = null;

    /** The provider of a site that never chose one, worked out once (see freshProvider()). */
    private ?string $fresh = null;

    public function __construct(private readonly Registry $registry, private readonly Secrets $secrets)
    {
    }

    public function registry(): Registry
    {
        return $this->registry;
    }

    public function get(string $key): mixed
    {
        if ($this->registry->isSecret($key)) {
            throw new \LogicException('Secrets are read through Secrets::get().');
        }
        $stored = $this->registry->isPublic($key) ? $this->publicValues() : $this->privateValues();
        if (! array_key_exists($key, $stored) && $key === 'ai.provider') {
            return $this->freshProvider();
        }

        return array_key_exists($key, $stored) ? $stored[$key] : $this->registry->default($key);
    }

    /**
     * The AI provider of a site that never chose one: the WordPress AI Client when the site has a provider connected
     * there, no key of its own is saved here, and nothing needs tools (the AI Client's answers carry none here).
     * Everyone else keeps OpenRouter, as before, so a site that already runs on its own key never changes.
     */
    private function freshProvider(): string
    {
        if ($this->fresh !== null) {
            return $this->fresh;
        }
        $own = false;
        foreach (['ai.openrouter_key', 'ai.anthropic_key', 'ai.openai_key', 'ai.google_key', 'ai.compatible_key'] as $secret) {
            $own = $own || (string) $this->secrets->get($secret) !== '';
        }
        $wordpress = ! $own && has_filter('silc_ai_tools') === false && \SalesIgniter\LiveChat\Ai\WordPressClient::configured();

        return $this->fresh = $wordpress ? 'wordpress' : (string) $this->registry->default('ai.provider');
    }

    public function bool(string $key): bool
    {
        return (bool) $this->get($key);
    }

    public function int(string $key): int
    {
        return (int) $this->get($key);
    }

    public function string(string $key): string
    {
        return (string) $this->get($key);
    }

    /**
     * Every value of a screen (or all screens) as the admin app sees them: secrets as their description only.
     *
     * @return array<string, mixed>
     */
    public function values(?string $screen = null): array
    {
        $defs = $screen === null ? $this->registry->definitions() : $this->registry->forScreen($screen);
        $out = [];
        foreach ($defs as $key => $def) {
            $out[$key] = $def['type'] === 'secret' ? $this->secrets->describe($key) : $this->get($key);
        }

        return $out;
    }

    /** @return array<string, mixed> the public settings for the widget (defaults included) */
    public function widgetValues(): array
    {
        $out = [];
        foreach ($this->registry->definitions() as $key => $def) {
            if ($def['public'] && $def['type'] !== 'secret') {
                $out[$key] = $this->get($key);
            }
        }

        return $out;
    }

    /**
     * Validates and saves a batch. Nothing is saved when any value is invalid; the error lists every problem by key.
     * A secret given as null or '' is left unchanged; `['delete' => true]` removes it.
     *
     * @param array<string, mixed> $changes
     * @return array<string, mixed>|WP_Error the saved values (as `values()`), or every problem
     */
    public function update(array $changes): array|WP_Error
    {
        $this->fresh = null;
        $clean = [];
        $secretSets = [];
        $secretDeletes = [];
        $errors = [];
        foreach ($changes as $key => $value) {
            $key = (string) $key;
            if ($this->registry->isSecret($key)) {
                if ($value === null || $value === '') {
                    continue;
                }
                if (is_array($value) && ! empty($value['delete'])) {
                    $secretDeletes[] = $key;
                    continue;
                }
            }
            $result = $this->registry->validate($key, $value);
            if ($result instanceof WP_Error) {
                $errors[$key] = $result->get_error_message();
                continue;
            }
            if ($this->registry->isSecret($key)) {
                $secretSets[$key] = (string) $result;
            } else {
                $clean[$key] = $result;
            }
        }
        if ($errors !== []) {
            return new WP_Error('silc_invalid_settings', __('Some settings need fixing.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400, 'fields' => $errors]);
        }

        $private = $this->privateValues();
        $public = $this->publicValues();
        foreach ($clean as $key => $value) {
            $isDefault = $value === $this->registry->default($key);
            if ($this->registry->isPublic($key)) {
                if ($isDefault) {
                    unset($public[$key]);
                } else {
                    $public[$key] = $value;
                }
            } elseif ($isDefault) {
                unset($private[$key]);
            } else {
                $private[$key] = $value;
            }
        }
        update_option(self::OPTION, $private, false);
        update_option(self::PUBLIC_OPTION, $public, true);
        $this->private = $private;
        $this->public = $public;
        foreach ($secretSets as $key => $value) {
            $this->secrets->set($key, $value);
        }
        foreach ($secretDeletes as $key) {
            $this->secrets->delete($key);
        }
        do_action('silc_settings_updated', array_keys($clean + $secretSets + array_flip($secretDeletes)), $this);

        return $this->values();
    }

    /**
     * Every non-secret setting that differs from its default, for moving a set-up from staging to live.
     *
     * @return array{plugin: string, version: string, exported_at: string, settings: array<string, mixed>}
     */
    public function export(): array
    {
        $settings = [];
        foreach ($this->registry->definitions() as $key => $def) {
            if ($def['type'] === 'secret') {
                continue;
            }
            $value = $this->get($key);
            if ($value !== $def['default']) {
                $settings[$key] = $value;
            }
        }
        ksort($settings);

        return ['plugin' => 'silivechat', 'version' => SILC_VERSION, 'exported_at' => gmdate('c'), 'settings' => $settings];
    }

    /**
     * Imports an export. Unknown keys and secrets are ignored (reported), invalid values stop the import.
     *
     * @param array<string, mixed> $data
     * @return array{imported: list<string>, ignored: list<string>}|WP_Error
     */
    public function import(array $data): array|WP_Error
    {
        $settings = $data['settings'] ?? null;
        if (($data['plugin'] ?? null) !== 'silivechat' || ! is_array($settings)) {
            return new WP_Error('silc_bad_import', __('This is not a Live chat settings export.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400]);
        }
        $changes = [];
        $ignored = [];
        foreach ($settings as $key => $value) {
            if (! $this->registry->has((string) $key) || $this->registry->isSecret((string) $key)) {
                $ignored[] = (string) $key;
                continue;
            }
            $changes[(string) $key] = $value;
        }
        // keys not in the export go back to their defaults, so the result matches the source site
        foreach ($this->registry->definitions() as $key => $def) {
            if ($def['type'] !== 'secret' && ! array_key_exists($key, $changes)) {
                $changes[$key] = $def['default'];
            }
        }
        $result = $this->update($changes);
        if ($result instanceof WP_Error) {
            return $result;
        }

        return ['imported' => array_keys(array_intersect_key($changes, $settings)), 'ignored' => $ignored];
    }

    /** The core's settings, from this plugin's settings. */
    public function coreConfig(): Config
    {
        $values = [];
        foreach ($this->registry->definitions() as $key => $def) {
            if (isset($def['core'])) {
                $values[(string) $def['core']] = $this->get($key);
            }
        }
        $values['brand.name'] = (string) ($values['brand.name'] ?? '') !== '' ? $values['brand.name'] : wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        $values['routing.operator_away_after_seconds'] = $this->int('operators.away_after_minutes') * 60;
        // the AI step-in: seconds (the setting is a list of choices); `silc_ai_step_in_seconds` shortens it for browser tests
        $values['routing.ai_step_in_seconds'] = max(0, (int) apply_filters('silc_ai_step_in_seconds', (int) $this->string('routing.ai_step_in_seconds')));
        // times in emails: the visitor's zone when known, else the site's (an offset like +02:00 works too)
        $values['site.timezone'] = function_exists('wp_timezone_string') && wp_timezone_string() !== '' ? wp_timezone_string() : 'UTC';
        // the footer of every email to a visitor links the site's privacy policy (Settings → Privacy in WordPress)
        $values['brand.privacy_url'] = function_exists('get_privacy_policy_url') ? (string) get_privacy_policy_url() : '';

        return Config::fromArray($values);
    }

    /** @return array<string, mixed> */
    private function privateValues(): array
    {
        if ($this->private === null) {
            $stored = get_option(self::OPTION, []);
            $this->private = is_array($stored) ? $stored : [];
        }

        return $this->private;
    }

    /** @return array<string, mixed> */
    private function publicValues(): array
    {
        if ($this->public === null) {
            $stored = get_option(self::PUBLIC_OPTION, []);
            $this->public = is_array($stored) ? $stored : [];
        }

        return $this->public;
    }
}
