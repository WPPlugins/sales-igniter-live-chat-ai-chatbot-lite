<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Contacts;

use SalesIgniter\LiveChat\Chat\Present;
use SalesIgniter\LiveChat\Chat\RateLimiter;
use SalesIgniter\LiveChat\Data\Db;
use SalesIgniter\LiveChat\Plugin;
use Silc\Vendor\SalesIgniter\ConversationCore\ChatCore;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Contact;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\ProofKind;
use Silc\Vendor\SalesIgniter\ConversationCore\Identity\Contacts;
use Silc\Vendor\SalesIgniter\ConversationCore\Identity\ProofSummary;
use Throwable;

/**
 * One person, two records (2.0.6, core 0.5.5 CORE-SPEC §7.2 rule 6).
 *
 * - Records the core joins on its own go into the audit log as `contact.merge.auto`.
 * - "Same email as <name>: merge?" on a contact's page: the other live records with the same address, and who proved
 *   what, in plain words. Only for staff who may merge (`silc_manage_chats`).
 * - The Contacts list's "Possible duplicates" filter: records whose address another live record has too.
 *
 * A typed address never joins records; these are the ones staff decide.
 */
final class Duplicates
{
    public const AUDIT = 'contact.merge.auto';

    public function __construct(private readonly Plugin $plugin)
    {
    }

    /** Hooks the core's merge listener (called from CoreFactory). */
    public static function attach(Plugin $plugin, ChatCore $core): void
    {
        $self = new self($plugin);
        $core->contacts()->addMergeListener(static function (int $survivor, int $merged, string $reason = Contacts::MERGE_OPERATOR) use ($self): void {
            $self->merged($survivor, $merged, $reason);
        });
    }

    /** An automatic join: the audit row (operator merges audit themselves). */
    public function merged(int $survivorId, int $mergedId, string $reason): void
    {
        if ($reason === Contacts::MERGE_OPERATOR) {
            return;
        }
        $db = $this->plugin->db();
        $now = Db::dt($this->plugin->clock()->now());
        $merged = $db->row('SELECT public_id, name, primary_email FROM ' . $db->table('contacts') . ' WHERE id = %d', $mergedId);
        $db->insert('audit', [
            'user_id' => 0,
            'action' => self::AUDIT,
            'object' => 'contact',
            'object_id' => $survivorId,
            'data' => Db::json(['merged' => $merged['public_id'] ?? null, 'reason' => $reason]),
            'ip_hash' => RateLimiter::ipHash(),
            'created_at' => $now,
        ]);
        do_action('silc_contacts_joined', $survivorId, $merged, $reason);
    }

    /**
     * The other live records with the contact's address (its primary email, or an email it holds), with who proved
     * what. Empty for staff who may not merge.
     *
     * @return list<array<string, mixed>>
     */
    public function sameEmail(Contact $contact): array
    {
        if (! current_user_can(\SalesIgniter\LiveChat\Capabilities::MANAGE_CHATS) || $contact->id === null) {
            return [];
        }
        $core = $this->plugin->core();
        $emails = $this->emailsOf($contact);
        if ($emails === []) {
            return [];
        }
        $db = $this->plugin->db();
        $k = $db->table('contacts');
        $in = implode(',', array_fill(0, count($emails), '%s'));
        $ids = array_map('intval', $db->col(
            "SELECT k.id FROM $k k WHERE k.merged_into_id IS NULL AND k.id <> %d AND (k.primary_email IN ($in) OR EXISTS (SELECT 1 FROM " . $db->table('contact_identities') . " i WHERE i.contact_id = k.id AND i.kind = 'email' AND i.value IN ($in))) ORDER BY k.created_at, k.id LIMIT 5",
            (int) $contact->id,
            ...[...$emails, ...$emails]
        ));
        $out = [];
        foreach ($ids as $id) {
            $other = $core->contacts()->find($id);
            if ($other === null || $other->id === $contact->id) {
                continue;
            }
            $email = $this->shared($contact, $other, $emails);
            $label = $other->name ?? $other->primaryEmail ?? Present::visitorLabel($other->publicId);
            $out[] = [
                'id' => $other->publicId,
                'label' => $label,
                'name' => $other->name,
                'email' => $other->primaryEmail,
                'initials' => Present::initials($label),
                'tone' => Present::tone($other->publicId),
                'blocked' => $other->isBlocked(),
                'conversations' => (int) $db->var('SELECT COUNT(*) FROM ' . $db->table('conversations') . ' WHERE contact_id = %d', $id),
                'sharedEmail' => $email,
                // who proved what, in plain words: this record, then the other one
                'here' => self::words($core->contacts()->proofSummary($contact, $email)),
                'there' => self::words($core->contacts()->proofSummary($other, $email)),
            ];
        }

        return $out;
    }

    /** SQL for the Contacts list's "Possible duplicates" filter (records `k`). */
    public function filterSql(): string
    {
        $db = $this->plugin->db();
        $k = $db->table('contacts');
        $i = $db->table('contact_identities');

        return "(k.primary_email IS NOT NULL AND (EXISTS (SELECT 1 FROM $k d WHERE d.primary_email = k.primary_email AND d.id <> k.id AND d.merged_into_id IS NULL)"
            . " OR EXISTS (SELECT 1 FROM $i di WHERE di.kind = 'email' AND di.value = k.primary_email AND di.contact_id <> k.id"
            . " AND EXISTS (SELECT 1 FROM $k dk WHERE dk.id = di.contact_id AND dk.merged_into_id IS NULL))))";
    }

    /**
     * What a record has proven about an address, in plain words for staff.
     */
    public static function words(ProofSummary $summary): string
    {
        $proof = match ($summary->proof) {
            ProofKind::Code => __('proved it with a code we emailed', 'sales-igniter-live-chat-ai-chatbot-lite'),
            ProofKind::Link => __('opened a link we emailed to it', 'sales-igniter-live-chat-ai-chatbot-lite'),
            ProofKind::Dmarc => __('emailed us from it', 'sales-igniter-live-chat-ai-chatbot-lite'),
            ProofKind::Login, ProofKind::Shopify => __('has it confirmed on their account', 'sales-igniter-live-chat-ai-chatbot-lite'),
            default => $summary->typed ? __('only typed it (not proven)', 'sales-igniter-live-chat-ai-chatbot-lite') : __('does not have it', 'sales-igniter-live-chat-ai-chatbot-lite'),
        };
        $parts = [$proof];
        if (in_array('wp_user', $summary->accounts, true)) {
            $parts[] = __('has a WordPress account', 'sales-igniter-live-chat-ai-chatbot-lite');
        }
        if (array_diff($summary->accounts, ['wp_user']) !== []) {
            $parts[] = __('signed in through an app or store', 'sales-igniter-live-chat-ai-chatbot-lite');
        }
        if ($summary->blocked) {
            $parts[] = __('is blocked', 'sales-igniter-live-chat-ai-chatbot-lite');
        }

        return implode('; ', $parts);
    }

    /** @return list<string> the contact's addresses, lower case */
    private function emailsOf(Contact $contact): array
    {
        $emails = [];
        if ($contact->primaryEmail !== null) {
            $emails[] = strtolower($contact->primaryEmail);
        }
        try {
            foreach ($this->plugin->core()->contacts()->identities((int) $contact->id) as $identity) {
                if ($identity->kind->value === 'email') {
                    $emails[] = strtolower($identity->value);
                }
            }
        } catch (Throwable) {
            // no identities: the primary email only
        }

        return array_values(array_unique($emails));
    }

    /** @param list<string> $emails */
    private function shared(Contact $contact, Contact $other, array $emails): string
    {
        $theirs = $this->emailsOf($other);
        foreach ($emails as $email) {
            if (in_array($email, $theirs, true)) {
                return $email;
            }
        }

        return $emails[0];
    }
}
