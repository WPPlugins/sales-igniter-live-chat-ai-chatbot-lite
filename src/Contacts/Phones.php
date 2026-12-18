<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Contacts;

use SalesIgniter\LiveChat\Data\Db;
use SalesIgniter\LiveChat\Plugin;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Audience;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Contact;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Conversation;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Device;
use Silc\Vendor\SalesIgniter\ConversationCore\Realtime\Events;

/**
 * A visitor's phone number and call-back request (2026-12-08). The number is kept on the contact
 * (`silc_contacts.phone`, E.164), like the address the visitor types: only on a record this browser may change (its
 * own, or one with no proof on it), never on a record someone else proved; then the team gets it as a line in the
 * chat instead. A call-back request is on the conversation (`callback_at`, `callback_when`, `callback_phone`) until
 * someone marks it done, with a line in the chat and a notification for the team. Nothing here is logged.
 */
final class Phones
{
    public const WHEN_MAX = 80;

    public function __construct(private readonly Plugin $plugin)
    {
    }

    /** The phone kept on a contact (E.164, or an older free-form value an operator typed), or null. */
    public function of(int $contactId): ?string
    {
        $db = $this->plugin->db();
        $phone = $db->var('SELECT phone FROM ' . $db->table('contacts') . ' WHERE id = %d', $contactId);

        return is_string($phone) && $phone !== '' ? $phone : null;
    }

    /** Whether this browser may read and change the contact (its own record, or one nobody proved). */
    public function mine(Device $device, int $contactId): bool
    {
        $core = $this->plugin->core();

        return $core->access()->provedFor($device, $contactId) || $core->contacts()->holdsNoProof($contactId);
    }

    /**
     * A visitor gave their number in this chat. Kept on their contact when the browser may change it; otherwise the
     * team gets it as a line in the chat (they can save it from there). Returns whether it was kept.
     */
    public function fromVisitor(Contact $contact, Device $device, Conversation $conversation, string $e164): bool
    {
        if ($this->mine($device, (int) $contact->id)) {
            $db = $this->plugin->db();
            $db->update('contacts', ['phone' => $e164, 'updated_at' => Db::dt($this->plugin->clock()->now())], ['id' => (int) $contact->id]);
            /**
             * A visitor's phone number is on their contact now.
             *
             * @param Conversation $conversation
             * @param Device $device
             */
            do_action('silc_visitor_phone_given', $conversation, $device);

            return true;
        }
        $this->plugin->core()->conversations()->appendEvent(
            $conversation,
            sprintf(
                /* translators: %s: a phone number */
                __('The visitor gave the phone number %s. It is not saved on the contact, because this browser has not proved it is this person.', 'sales-igniter-live-chat-ai-chatbot-lite'),
                $e164
            ),
            Audience::Internal,
            ['key' => 'phone_given']
        );

        return false;
    }

    /** The visitor asked for a call back: flag on the chat, a line for the team, and a notification. */
    public function requestCallback(Conversation $conversation, string $e164, string $when): void
    {
        $when = mb_substr(trim(sanitize_text_field($when)), 0, self::WHEN_MAX);
        $db = $this->plugin->db();
        $db->update('conversations', [
            'callback_at' => Db::dt($this->plugin->clock()->now()),
            'callback_when' => $when !== '' ? $when : null,
            'callback_phone' => $e164,
        ], ['id' => (int) $conversation->id]);
        $line = $when !== ''
            ? sprintf(
                /* translators: 1: a phone number, 2: when the visitor would like the call, in their words */
                __('Asked for a call back at %1$s. Best time: %2$s', 'sales-igniter-live-chat-ai-chatbot-lite'),
                $e164,
                $when
            )
            : sprintf(
                /* translators: %s: a phone number */
                __('Asked for a call back at %s.', 'sales-igniter-live-chat-ai-chatbot-lite'),
                $e164
            );
        $this->plugin->core()->conversations()->appendEvent($conversation, $line, Audience::Internal, ['key' => 'callback']);
        $title = sprintf(
            /* translators: %s: a visitor's name */
            __('%s asks for a call back', 'sales-igniter-live-chat-ai-chatbot-lite'),
            $this->plugin->notifier()->summary($conversation)['who']
        );
        $body = $when !== ''
            ? sprintf(
                /* translators: %s: when the visitor would like the call, in their words */
                __('Best time: %s', 'sales-igniter-live-chat-ai-chatbot-lite'),
                $when
            )
            : __('Open the chat for the number.', 'sales-igniter-live-chat-ai-chatbot-lite');
        $users = $this->plugin->notifier()->recipients($conversation, true);
        foreach ($users as $user) {
            $this->plugin->outbox()->publish(Events::OPERATORS, 'operator.nudge', [
                'conversation' => $conversation->publicId,
                'user' => $user,
                'title' => mb_substr($title, 0, 120),
                'body' => mb_substr($body, 0, 140),
            ]);
        }
        do_action('silc_notify', $conversation, 'callback', $users, ['title' => $title, 'body' => $body]);
        /**
         * A visitor asked for a call back in this chat.
         *
         * @param Conversation $conversation
         */
        do_action('silc_callback_requested', $conversation);
    }

    /** Someone on the team marked the call back done: the flag goes, a line stays in the chat. */
    public function callbackDone(Conversation $conversation, string $byName): void
    {
        $db = $this->plugin->db();
        $db->update('conversations', ['callback_at' => null, 'callback_when' => null, 'callback_phone' => null], ['id' => (int) $conversation->id]);
        $this->plugin->core()->conversations()->appendEvent(
            $conversation,
            sprintf(
                /* translators: %s: a team member's name */
                __('%s marked the call back done.', 'sales-igniter-live-chat-ai-chatbot-lite'),
                $byName
            ),
            Audience::Internal,
            ['key' => 'callback_done']
        );
    }

    /**
     * The open call-back request of a conversation, or null.
     *
     * @return array{at: ?string, when: ?string, phone: ?string}|null
     */
    public function callback(int $conversationId): ?array
    {
        $db = $this->plugin->db();
        $row = $db->row('SELECT callback_at, callback_when, callback_phone FROM ' . $db->table('conversations') . ' WHERE id = %d', $conversationId);
        if ($row === null || $row['callback_at'] === null) {
            return null;
        }

        return [
            'at' => \SalesIgniter\LiveChat\Chat\Present::time(Db::date($row['callback_at'])),
            'when' => $row['callback_when'] !== null ? (string) $row['callback_when'] : null,
            'phone' => $row['callback_phone'] !== null ? (string) $row['callback_phone'] : null,
        ];
    }
}
