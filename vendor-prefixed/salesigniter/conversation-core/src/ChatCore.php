<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore;

use DateTimeImmutable;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent\AiResponder;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\LlmFactory;
use Silc\Vendor\SalesIgniter\ConversationCore\Ai\Llm\Pricing;
use Silc\Vendor\SalesIgniter\ConversationCore\Conversations\ConversationService;
use Silc\Vendor\SalesIgniter\ConversationCore\Conversations\ReplyTokens;
use Silc\Vendor\SalesIgniter\ConversationCore\Identity\AccessPolicy;
use Silc\Vendor\SalesIgniter\ConversationCore\Identity\Contacts;
use Silc\Vendor\SalesIgniter\ConversationCore\Identity\ContinueLinks;
use Silc\Vendor\SalesIgniter\ConversationCore\Identity\DevicePresence;
use Silc\Vendor\SalesIgniter\ConversationCore\Identity\MergeRules;
use Silc\Vendor\SalesIgniter\ConversationCore\Ports\PresenceReader;
use Silc\Vendor\SalesIgniter\ConversationCore\Realtime\Events;
use Silc\Vendor\SalesIgniter\ConversationCore\Routing\OperatorAvailability;
use Silc\Vendor\SalesIgniter\ConversationCore\Routing\Texts;
use Silc\Vendor\SalesIgniter\ConversationCore\Routing\Transitions;
use Silc\Vendor\SalesIgniter\ConversationCore\Routing\TurnGuard;
use Silc\Vendor\SalesIgniter\ConversationCore\Support\Keys;

/**
 * The chat facade (0.6): wires the conversation, contact, identity, AI and realtime services from the platform's
 * ports once per request or worker. No container, no static state (safe under Octane). `tick()` is called every minute
 * by the platform's scheduler.
 *
 * A chat-only plugin ships this and the files in `lite-subset.txt`, and nothing else from the core. Everything here
 * stays inside that list (`tests/Unit/Lite/LiteSubsetTest.php`).
 *
 * @template-covariant TPorts of ChatPorts = ChatPorts
 */
class ChatCore
{
    public const VERSION = '0.6.2';

    protected readonly Keys $keys;

    protected readonly Contacts $contacts;

    protected readonly ConversationService $conversations;

    protected readonly PresenceReader $presence;

    protected readonly Events $events;

    protected readonly ReplyTokens $replyTokens;

    private readonly AccessPolicy $access;

    private readonly ContinueLinks $links;

    private readonly Transitions $transitions;

    private readonly OperatorAvailability $availability;

    private ?AiResponder $ai = null;

    /** @param TPorts $ports */
    protected function __construct(public readonly ChatPorts $ports, public readonly Config $config)
    {
        $this->keys = new Keys($ports->secrets);
        $this->events = new Events($ports->realtime);
        $this->transitions = new Transitions(new Texts($config->texts), $config->liveWaitMinutes, $config->aiStepInSeconds, $config->aiStepInAfterReply);
        $this->availability = new OperatorAvailability($config->operatorHeartbeatSeconds, $config->operatorAwayAfterSeconds);
        $this->contacts = new Contacts($ports->contacts, $ports->transactions, $ports->clock, new MergeRules(), $config->trustPlatformAccountEmails, $ports->logger, $ports->conversations);
        $this->access = new AccessPolicy($ports->contacts, $this->contacts, $ports->clock);
        $this->presence = $ports->presence ?? new DevicePresence($ports->contacts, $this->contacts, $ports->clock);
        $this->links = new ContinueLinks($this->keys, $ports->clock, $config->continueTtlDays);
        $this->replyTokens = new ReplyTokens($this->keys);
        $this->conversations = new ConversationService(
            $ports->conversations,
            $this->transitions,
            $this->events,
            $ports->transactions,
            $ports->clock,
            $this->replyTokens,
            new TurnGuard(),
            $ports->logger,
        );
    }

    /**
     * A chat-only core. Given a full `Ports` it still uses only the chat ports: for the rest, `Core::create()`.
     *
     * @return self<ChatPorts>
     */
    public static function create(ChatPorts $ports, ?Config $config = null): self
    {
        return new self($ports, $config ?? new Config());
    }

    /** A chat-only core has no email channel: nothing is delivered by email and `tick()` has no mail work. */
    public function hasEmail(): bool
    {
        return false;
    }

    public function conversations(): ConversationService
    {
        return $this->conversations;
    }

    public function contacts(): Contacts
    {
        return $this->contacts;
    }

    public function access(): AccessPolicy
    {
        return $this->access;
    }

    public function presence(): PresenceReader
    {
        return $this->presence;
    }

    public function links(): ContinueLinks
    {
        return $this->links;
    }

    public function transitions(): Transitions
    {
        return $this->transitions;
    }

    public function availability(): OperatorAvailability
    {
        return $this->availability;
    }

    public function events(): Events
    {
        return $this->events;
    }

    public function replyTokens(): ReplyTokens
    {
        return $this->replyTokens;
    }

    public function keys(): Keys
    {
        return $this->keys;
    }

    /** The AI's answers in conversations (0.2): history, the turn loop, markers, and the post through the turn guard. */
    public function ai(): AiResponder
    {
        return $this->ai ??= new AiResponder($this->conversations, $this->ports->conversations, new TurnGuard(), $this->ports->logger);
    }

    /**
     * Model clients by "provider:model" id (0.2), streaming over the platform's `HttpStreamer` (or curl).
     *
     * @param array<string, array<string, mixed>> $providers name => api_key, base_url, app_url, app_name, headers, cache_ttl
     * @param array<string, array<string, mixed>> $models "provider:model" => context, pii_allowed, provider, first_token_seconds, reasoning
     * @param array<string, array<string, float|int>> $prices model => USD per million tokens (input, output, cache_read, cache_write_5m, cache_write_1h)
     */
    public function llm(array $providers, array $models = [], array $prices = []): LlmFactory
    {
        return new LlmFactory($providers, $models, $this->ports->http, new Pricing($prices));
    }

    public function turnGuard(): TurnGuard
    {
        return new TurnGuard();
    }

    /** Runs what is due (every minute): live-wait timeouts. Guarded by the `conversation-core:tick` lock so overlapping runs skip. */
    public function tick(?DateTimeImmutable $now = null): ChatTickReport
    {
        $now ??= $this->ports->clock->now();
        if (! $this->ports->lock->acquire('conversation-core:tick', 300)) {
            return new ChatTickReport(skipped: true);
        }
        try {
            return new ChatTickReport(liveWaitsExpired: $this->conversations->expireLiveWaits($now));
        } finally {
            $this->ports->lock->release('conversation-core:tick');
        }
    }
}
