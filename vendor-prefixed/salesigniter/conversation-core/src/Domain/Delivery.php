<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Domain;

/**
 * Delivery state of one message (CORE-SPEC §4.3).
 *
 * Operator and AI messages: pending_chat → read, or pending_chat → queued_email → emailed → bounced / failed;
 * suppressed when an email was planned but the message was read in chat first or the address is suppressed.
 * Contact messages: received (chat) or received_email. Notes and agent-only events: none.
 */
enum Delivery: string
{
    case PendingChat = 'pending_chat';
    case Read = 'read';
    case QueuedEmail = 'queued_email';
    case Emailed = 'emailed';
    case Bounced = 'bounced';
    case Failed = 'failed';
    case Suppressed = 'suppressed';
    case Received = 'received';
    case ReceivedEmail = 'received_email';
    case None = 'none';

    /** Still waiting for the contact to see it (in chat or by email). */
    public function isUnseen(): bool
    {
        return $this === self::PendingChat || $this === self::QueuedEmail;
    }
}
