<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore;

use Silc\Vendor\Psr\Clock\ClockInterface;
use Silc\Vendor\Psr\Log\LoggerInterface;
use Silc\Vendor\Psr\Log\NullLogger;
use Silc\Vendor\SalesIgniter\ConversationCore\Ports\ContactStore;
use Silc\Vendor\SalesIgniter\ConversationCore\Ports\ConversationStore;
use Silc\Vendor\SalesIgniter\ConversationCore\Ports\HttpStreamer;
use Silc\Vendor\SalesIgniter\ConversationCore\Ports\Lock;
use Silc\Vendor\SalesIgniter\ConversationCore\Ports\PresenceReader;
use Silc\Vendor\SalesIgniter\ConversationCore\Ports\RealtimePublisher;
use Silc\Vendor\SalesIgniter\ConversationCore\Ports\SecretProvider;
use Silc\Vendor\SalesIgniter\ConversationCore\Ports\TransactionRunner;

/**
 * What a platform hands `ChatCore` (0.6): chats, contacts and the plumbing under them. `presence` defaults to the
 * core's `Identity\DevicePresence`; `http` provides the HTTP POST transport for the AI drivers.
 */
class ChatPorts
{
    public function __construct(
        public readonly ConversationStore $conversations,
        public readonly ContactStore $contacts,
        public readonly TransactionRunner $transactions,
        public readonly Lock $lock,
        public readonly SecretProvider $secrets,
        public readonly ClockInterface $clock,
        public readonly RealtimePublisher $realtime,
        public readonly ?PresenceReader $presence = null,
        public readonly LoggerInterface $logger = new NullLogger(),
        public readonly ?HttpStreamer $http = null,
    ) {
    }
}
