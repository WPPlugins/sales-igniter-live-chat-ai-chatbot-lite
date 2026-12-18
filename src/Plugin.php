<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat;

use SalesIgniter\LiveChat\Admin\AdminApp;
use SalesIgniter\LiveChat\Chat\Attachments;
use SalesIgniter\LiveChat\Chat\ConversationData;
use SalesIgniter\LiveChat\Chat\Hours;
use SalesIgniter\LiveChat\Chat\Operators;
use SalesIgniter\LiveChat\Chat\RateLimiter;
use SalesIgniter\LiveChat\Chat\Routing;
use SalesIgniter\LiveChat\Chat\Tick;
use SalesIgniter\LiveChat\Chat\VisitorSession;
use SalesIgniter\LiveChat\Rest\EventsController;
use SalesIgniter\LiveChat\Rest\FileBody;
use SalesIgniter\LiveChat\Rest\InboxController;
use SalesIgniter\LiveChat\Rest\ShortcutsController;
use SalesIgniter\LiveChat\Rest\VisitorController;
use SalesIgniter\LiveChat\Data\Db;
use SalesIgniter\LiveChat\Data\SystemClock;
use Silc\Vendor\Psr\Clock\ClockInterface;
use SalesIgniter\LiveChat\Realtime\Outbox;
use SalesIgniter\LiveChat\Rest\NotificationsController;
use SalesIgniter\LiveChat\Notifications\Notifier;
use SalesIgniter\LiveChat\Ai\Agent;
use SalesIgniter\LiveChat\Ai\AiModule;
use SalesIgniter\LiveChat\Data\WpLock;
use SalesIgniter\LiveChat\Notifications\NotificationsModule;
use Silc\Vendor\SalesIgniter\ConversationCore\ChatCore;
use SalesIgniter\LiveChat\Install\Installer;
use SalesIgniter\LiveChat\Install\Schema;
use SalesIgniter\LiveChat\Rest\SettingsController;
use SalesIgniter\LiveChat\Settings\Registry;
use SalesIgniter\LiveChat\Settings\Secrets;
use SalesIgniter\LiveChat\Settings\Settings;
use SalesIgniter\LiveChat\Widget\Frontend;
use SalesIgniter\LiveChat\Contacts\Profiles;
use SalesIgniter\LiveChat\Rest\ContactsController;
use SalesIgniter\LiveChat\Visitors\Maintenance;

/**
 * The plugin's composition root. One instance per request; services are built on first use. Feature areas register
 * through the module list (`modules()`), so a later Lite build can leave modules out without code changes.
 */
final class Plugin
{
    private static ?self $instance = null;

    private ?Settings $settings = null;

    private ?Secrets $secrets = null;

    private ?Registry $registry = null;

    /** @var array<string, object> */
    private array $services = [];

    /** @var array<string, array{0: callable, 1: bool}> services added by `provide()`, kept over `reset()` */
    private static array $provided = [];

    public static function boot(): void
    {
        $plugin = self::instance();
        do_action('silc_before_boot', $plugin);
        Schema::maybeUpgrade();
        Installer::maybeUpgrade();
        foreach ($plugin->modules() as $module) {
            $module->register($plugin);
        }
        // resolved at registration time, so a reset instance (tests) gets fresh services
        add_action('rest_api_init', static fn () => self::instance()->registerRoutes());
        add_action('silc_event', static function (string $channel, string $event, array $payload) use ($plugin): void {
            $plugin->conversationData()->onEvent($channel, $event, $payload);
            $plugin->followups()->clearSnoozeOnOpen($channel, $event, $payload);
        }, 10, 3);
        add_action('silc_settings_updated', [\SalesIgniter\LiveChat\Settings\SetupChecklist::class, 'remember'], 10, 2);
        add_action(Installer::CRON_HOOK, static fn () => (new Tick($plugin))->run());
        add_action(Installer::DAILY_HOOK, static fn () => (new Maintenance(self::instance()))->run());
        FileBody::register();
        foreach (['user_register', 'profile_update', 'set_user_role', 'add_user_role', 'remove_user_role', 'deleted_user'] as $hook) {
            add_action($hook, static fn () => self::instance()->operators()->forget());
        }
        do_action('silc_booted', $plugin);
    }

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    /** Test helper: drop the cached services (settings changed under the plugin's feet). */
    public static function reset(): void
    {
        self::$instance = null;
    }

    /**
     * Every feature area, in boot order. Filterable so a build or a site can drop one.
     *
     * @return list<Module>
     */
    public function modules(): array
    {
        $modules = [
            new AdminApp(),
            new \SalesIgniter\LiveChat\Admin\MenuLinks(),
            new Frontend(),
            new NotificationsModule(),
            new AiModule(),
            new \SalesIgniter\LiveChat\Privacy\PrivacyModule(),
        ];

        /** @var list<Module> $modules */
        $modules = apply_filters('silc_modules', $modules);

        return $modules;
    }

    public function registerRoutes(): void
    {
        (new SettingsController($this))->register();
        (new VisitorController($this))->register();
        (new InboxController($this))->register();
        (new EventsController($this))->register();
        (new ShortcutsController($this))->register();
        (new ContactsController($this))->register();
        (new \SalesIgniter\LiveChat\Rest\TeamController($this))->register();
        (new NotificationsController($this))->register();
        (new \SalesIgniter\LiveChat\Rest\AuditController($this))->register();
        do_action('silc_register_routes', $this);
    }

    public function registry(): Registry
    {
        return $this->registry ??= new Registry();
    }

    public function secrets(): Secrets
    {
        return $this->secrets ??= new Secrets();
    }

    public function settings(): Settings
    {
        return $this->settings ??= new Settings($this->registry(), $this->secrets());
    }

    /** The clock everything uses (UTC). Tests swap it with the `silc_clock` filter. */
    public function clock(): ClockInterface
    {
        return $this->service(ClockInterface::class, static function (): ClockInterface {
            $clock = apply_filters('silc_clock', new SystemClock());

            return $clock instanceof ClockInterface ? $clock : new SystemClock();
        });
    }

    public function db(): Db
    {
        return Db::for();
    }

    public function outbox(): Outbox
    {
        return $this->service(Outbox::class, fn (): Outbox => new Outbox($this->db()));
    }

    public function notifier(): Notifier
    {
        return $this->service(Notifier::class, fn (): Notifier => new Notifier($this));
    }

    /**
     * How browsers get updates: `{driver: 'polling'}` unless a filter gives another driver.
     *
     * @return array{driver: string, url?: string}
     */
    public function realtimeClient(): array
    {
        return (array) apply_filters('silc_realtime_client', ['driver' => 'polling']);
    }

    /** This WordPress site, or what a filter says stands for it. */
    public function website(): Website
    {
        $site = apply_filters('silc_home_website', null);

        return $site instanceof Website ? $site : Website::own();
    }

    /** The website a conversation belongs to. */
    public function websiteOf(int $conversationId): Website
    {
        $site = apply_filters('silc_conversation_website', null, $conversationId);

        return $site instanceof Website ? $site : $this->website();
    }

    /** A website by id; null when there is none (or it was removed). */
    public function websiteById(int $id): ?Website
    {
        $site = apply_filters('silc_website_by_id', $id === Website::HOME ? $this->website() : null, $id);

        return $site instanceof Website ? $site : null;
    }

    /** The website of the current request, by id. */
    public static function siteId(): int
    {
        return (int) apply_filters('silc_current_site_id', Website::HOME);
    }

    /** Whether the current request comes from a page outside this WordPress site. */
    public static function outsideRequest(): bool
    {
        return (bool) apply_filters('silc_outside_request', false);
    }

    public function operators(): Operators
    {
        return $this->service(Operators::class, fn (): Operators => new Operators($this));
    }

    public function routing(): Routing
    {
        return $this->service(Routing::class, fn (): Routing => new Routing($this, $this->operators()));
    }

    /** The AI steps in when a person is online but silent (Routing → Who answers). */
    public function stepIn(): \SalesIgniter\LiveChat\Chat\StepIn
    {
        return $this->service(\SalesIgniter\LiveChat\Chat\StepIn::class, fn (): \SalesIgniter\LiveChat\Chat\StepIn => new \SalesIgniter\LiveChat\Chat\StepIn($this));
    }

    public function personalData(): \SalesIgniter\LiveChat\Privacy\PersonalData
    {
        return $this->service(\SalesIgniter\LiveChat\Privacy\PersonalData::class, fn (): \SalesIgniter\LiveChat\Privacy\PersonalData => new \SalesIgniter\LiveChat\Privacy\PersonalData($this));
    }

    public function followups(): \SalesIgniter\LiveChat\Inbox\Followups
    {
        return $this->service(\SalesIgniter\LiveChat\Inbox\Followups::class, fn (): \SalesIgniter\LiveChat\Inbox\Followups => new \SalesIgniter\LiveChat\Inbox\Followups($this));
    }

    public function hours(): Hours
    {
        return $this->service(Hours::class, fn (): Hours => new Hours($this->settings()));
    }

    public function visitorSession(): VisitorSession
    {
        return $this->service(VisitorSession::class, fn (): VisitorSession => new VisitorSession($this));
    }

    public function attachments(): Attachments
    {
        return $this->service(Attachments::class, fn (): Attachments => new Attachments($this));
    }

    public function conversationData(): ConversationData
    {
        return $this->service(ConversationData::class, fn (): ConversationData => new ConversationData($this->db()));
    }

    public function rateLimiter(): RateLimiter
    {
        return $this->service(RateLimiter::class, static fn (): RateLimiter => new RateLimiter());
    }

    public function chatTerms(): \SalesIgniter\LiveChat\Visitors\ChatTerms
    {
        return $this->service(\SalesIgniter\LiveChat\Visitors\ChatTerms::class, fn (): \SalesIgniter\LiveChat\Visitors\ChatTerms => new \SalesIgniter\LiveChat\Visitors\ChatTerms($this));
    }

    public function profiles(): Profiles
    {
        return $this->service(Profiles::class, fn (): Profiles => new Profiles($this));
    }

    public function phones(): \SalesIgniter\LiveChat\Contacts\Phones
    {
        return $this->service(\SalesIgniter\LiveChat\Contacts\Phones::class, fn (): \SalesIgniter\LiveChat\Contacts\Phones => new \SalesIgniter\LiveChat\Contacts\Phones($this));
    }

    /** Named locks (GET_LOCK, or the table fallback) shared with the core. */
    public function lock(): WpLock
    {
        return $this->service(WpLock::class, fn (): WpLock => new WpLock($this->db()));
    }

    /** The AI agent: models, knowledge, prompts, usage and budget (P5). */
    public function ai(): Agent
    {
        return $this->service(Agent::class, fn (): Agent => new Agent($this));
    }

    /** The conversation core on the WordPress adapters, built once per request. */
    public function core(): ChatCore
    {
        return $this->service(ChatCore::class, static fn (self $plugin): ChatCore => CoreFactory::create($plugin));
    }

    /**
     * A lazily built service shared for the request.
     *
     * @template T of object
     * @param class-string<T>|string $id
     * @param callable(self): T $factory
     * @return T
     */
    public function service(string $id, callable $factory): object
    {
        if (! isset($this->services[$id])) {
            $this->services[$id] = $factory($this);
        }

        /** @var T */
        return $this->services[$id];
    }

    /**
     * Adds a named service, called as `$plugin->name()`. Built on first use and kept for the request, unless `$shared`
     * is false.
     *
     * @param callable(self): mixed $factory
     */
    public static function provide(string $name, callable $factory, bool $shared = true): void
    {
        self::$provided[$name] = [$factory, $shared];
    }

    public static function provides(string $name): bool
    {
        return isset(self::$provided[$name]);
    }

    /** @param array<int, mixed> $args */
    public function __call(string $name, array $args): mixed
    {
        if (! isset(self::$provided[$name])) {
            throw new \BadMethodCallException(esc_html(self::class . '::' . $name . '()'));
        }
        [$factory, $shared] = self::$provided[$name];

        return $shared ? $this->service('provided:' . $name, $factory) : $factory($this);
    }

    public static function url(string $path = ''): string
    {
        return plugins_url($path, SILC_FILE);
    }

    public static function path(string $path = ''): string
    {
        return SILC_DIR . ltrim($path, '/');
    }
}
