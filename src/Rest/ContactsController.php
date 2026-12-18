<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Rest;

use SalesIgniter\LiveChat\Capabilities;
use SalesIgniter\LiveChat\Chat\Present;
use SalesIgniter\LiveChat\Chat\RateLimiter;
use SalesIgniter\LiveChat\Contacts\Duplicates;
use SalesIgniter\LiveChat\Contacts\Phone;
use SalesIgniter\LiveChat\Data\Db;
use SalesIgniter\LiveChat\Data\WpContactStore;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Contact;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/** People (PLAN §10): the contacts list, a profile, edits, merge and block, and what the law gives them. */
class ContactsController extends Controller
{
    protected const ID = '(?P<id>[0-9A-Za-z]{26})';

    /** `duplicates` (2.0.6): records whose address another live record has too; staff who may merge only. */
    public const FILTERS = ['all', 'known', 'online', 'blocked', 'duplicates'];

    public function register(): void
    {
        register_rest_route(self::REST_NAMESPACE, '/contacts', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'index'],
            'permission_callback' => [$this, 'canAnswer'],
        ]);
        register_rest_route(self::REST_NAMESPACE, '/contacts/' . self::ID, [
            ['methods' => WP_REST_Server::READABLE, 'callback' => [$this, 'show'], 'permission_callback' => [$this, 'canAnswer']],
            ['methods' => 'PATCH, PUT', 'callback' => [$this, 'patch'], 'permission_callback' => [$this, 'canAnswer']],
        ]);
        register_rest_route(self::REST_NAMESPACE, '/contacts/' . self::ID . '/merge', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$this, 'merge'],
            'permission_callback' => [$this, 'canManageChats'],
        ]);
        foreach (['block', 'unblock'] as $action) {
            register_rest_route(self::REST_NAMESPACE, '/contacts/' . self::ID . '/' . $action, [
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => [$this, $action],
                'permission_callback' => [$this, 'canManageChats'],
            ]);
        }
        // the person's rights (PLAN §9): everything about them as a file, or gone; both audited
        register_rest_route(self::REST_NAMESPACE, '/contacts/' . self::ID . '/export', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'export'],
            'permission_callback' => [$this, 'canExportContacts'],
        ]);
        register_rest_route(self::REST_NAMESPACE, '/contacts/' . self::ID . '/erase', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$this, 'erase'],
            'permission_callback' => [$this, 'canExportContacts'],
        ]);
    }

    // ---- list and profile ------------------------------------------------------------------------------------------

    public function index(WP_REST_Request $request): WP_REST_Response
    {
        $db = $this->plugin->db();
        $c = $db->table('contacts');
        $filter = in_array($request['filter'], (array) apply_filters('silc_contact_filters', self::FILTERS), true) ? (string) $request['filter'] : 'all';
        if ($filter === 'duplicates' && ! current_user_can(Capabilities::MANAGE_CHATS)) {
            $filter = 'all';
        }
        $page = max(1, (int) $request['page']);
        $per = 50;
        $where = ['k.merged_into_id IS NULL'];
        $args = [];
        $q = is_string($request['q']) ? trim(mb_substr($request['q'], 0, 100)) : '';
        if ($q !== '') {
            $like = '%' . $db->wpdb->esc_like($q) . '%';
            $where[] = '(k.name LIKE %s OR k.primary_email LIKE %s OR k.company LIKE %s OR k.public_id = %s)';
            array_push($args, $like, $like, $like, $q);
        }
        $since = Db::dt($this->plugin->clock()->now()->modify('-' . Present::ONLINE_SECONDS . ' seconds'));
        match ($filter) {
            'known' => $where[] = '(k.primary_email IS NOT NULL OR k.name IS NOT NULL)',
            'blocked' => $where[] = 'k.blocked_at IS NOT NULL',
            'duplicates' => $where[] = (new Duplicates($this->plugin))->filterSql(),
            'online' => $where[] = 'EXISTS (SELECT 1 FROM ' . $db->table('visitors') . ' v WHERE v.contact_id = k.id AND v.last_seen_at >= ' . $db->wpdb->prepare('%s', $since) . ')',
            default => null,
        };
        /** @var list<string> $where */
        $where = (array) apply_filters('silc_contacts_where', $where, $filter);
        if ($filter === 'all' && $q === '') {
            // anonymous visitors who never wrote stay out of the people list
            $where[] = '(k.primary_email IS NOT NULL OR k.name IS NOT NULL OR EXISTS (SELECT 1 FROM ' . $db->table('conversations') . ' cv WHERE cv.contact_id = k.id))';
        }
        $sql = 'FROM ' . $c . ' k WHERE ' . implode(' AND ', $where);
        $total = (int) $db->var('SELECT COUNT(*) ' . $sql, ...$args);
        $rows = $db->rows(
            'SELECT k.id, k.public_id, k.name, k.primary_email, k.email_verified_at, k.company, k.blocked_at, k.created_at, k.last_seen_at,
                    (SELECT COUNT(*) FROM ' . $db->table('conversations') . ' cv WHERE cv.contact_id = k.id) AS conversations,
                    (SELECT MAX(v.last_seen_at) FROM ' . $db->table('visitors') . ' v WHERE v.contact_id = k.id) AS device_seen,
                    (SELECT i.value FROM ' . $db->table('contact_identities') . " i WHERE i.contact_id = k.id AND i.kind = 'wp_user' AND i.verified_at IS NOT NULL LIMIT 1) AS wp_user" . (string) apply_filters('silc_contacts_columns', '') . "
             $sql ORDER BY COALESCE(k.last_seen_at, k.created_at) DESC, k.id DESC LIMIT %d OFFSET %d",
            ...[...$args, $per, ($page - 1) * $per]
        );
        $now = $this->plugin->clock()->now()->getTimestamp();
        $list = array_map(static function (array $r) use ($now): array {
            $label = $r['name'] ?? $r['primary_email'] ?? Present::visitorLabel((string) $r['public_id']);
            $seen = Db::date($r['device_seen'] ?? $r['last_seen_at']);

            return [
                'id' => (string) $r['public_id'],
                'label' => $label,
                'name' => $r['name'],
                'email' => $r['primary_email'],
                'emailVerified' => $r['email_verified_at'] !== null,
                'company' => $r['company'],
                'initials' => Present::initials($label),
                'tone' => Present::tone((string) $r['public_id']),
                'blocked' => $r['blocked_at'] !== null,
                'wpUser' => $r['wp_user'] !== null ? (int) $r['wp_user'] : null,
                'conversations' => (int) $r['conversations'],
                'online' => $seen !== null && $seen->getTimestamp() >= $now - Present::ONLINE_SECONDS,
                'lastSeenAt' => Present::time($seen),
                'createdAt' => Present::time(Db::date($r['created_at'])),
            ];
        }, $rows);
        $list = (array) apply_filters('silc_contacts_list', $list, $rows);

        return $this->ok(['contacts' => $list, 'total' => $total, 'page' => $page, 'pages' => (int) max(1, ceil($total / $per))]);
    }

    public function show(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $contact = $this->contact($request);
        if ($contact instanceof WP_Error) {
            return $contact;
        }

        return $this->ok(['contact' => $this->plugin->profiles()->full($contact)]);
    }

    public function patch(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $contact = $this->contact($request);
        if ($contact instanceof WP_Error) {
            return $contact;
        }
        $body = $this->body($request);
        $db = $this->plugin->db();
        $core = $this->plugin->core();
        $columns = [];
        $store = new WpContactStore($db);
        $now = $this->plugin->clock()->now();
        if (array_key_exists('name', $body)) {
            $name = is_string($body['name']) ? trim(mb_substr(sanitize_text_field($body['name']), 0, 100)) : '';
            $contact = $store->update($contact->with(['name' => $name !== '' ? $name : null, 'updatedAt' => $now]));
        }
        if (array_key_exists('email', $body) && is_string($body['email']) && trim($body['email']) !== '' && strcasecmp(trim($body['email']), (string) $contact->primaryEmail) !== 0) {
            if (! is_email(trim($body['email']))) {
                return new WP_Error('silc_email', __('Please check the email address.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400, 'field' => 'email']);
            }
            // an operator's edit is a claim, not a proof: purchases stay hidden until the person verifies it
            $contact = $core->contacts()->claimEmail($contact, trim($body['email']))->contact;
        }
        foreach (['phone' => 64, 'company' => 191] as $key => $max) {
            if (array_key_exists($key, $body)) {
                $value = is_string($body[$key]) ? trim(mb_substr(sanitize_text_field($body[$key]), 0, $max)) : '';
                // a phone number that reads as one is kept in international form (+15551234567); anything else as typed
                if ($key === 'phone' && $value !== '') {
                    $value = Phone::normalize($value, isset($body['phone_country']) && is_string($body['phone_country']) && $body['phone_country'] !== '' ? $body['phone_country'] : Phone::siteCountry()) ?? $value;
                }
                $columns[$key] = $value !== '' ? $value : null;
            }
        }
        if (array_key_exists('segments', $body)) {
            $segments = is_array($body['segments']) ? $body['segments'] : explode(',', (string) $body['segments']);
            $segments = array_values(array_unique(array_filter(array_map(static fn ($s): string => mb_substr(trim(sanitize_text_field((string) $s)), 0, 40), $segments))));
            $columns['segments'] = Db::json(array_slice($segments, 0, 20));
        }
        $data = $contact->data;
        foreach (['website' => 191, 'platform' => 60] as $key => $max) {
            if (array_key_exists($key, $body)) {
                $value = is_string($body[$key]) ? trim(mb_substr(sanitize_text_field($body[$key]), 0, $max)) : '';
                if ($value === '') {
                    unset($data[$key]);
                } else {
                    $data[$key] = $value;
                }
            }
        }
        if ($data !== $contact->data) {
            $contact = $store->update($contact->with(['data' => $data, 'updatedAt' => $now]));
        }
        if ($columns !== []) {
            $db->update('contacts', $columns + ['updated_at' => Db::dt($now)], ['id' => (int) $contact->id]);
        }
        $this->audit('contact.edit', (int) $contact->id, ['fields' => array_values(array_intersect(array_keys($body), ['name', 'email', 'phone', 'company', 'segments', 'website', 'platform']))]);

        return $this->ok(['contact' => $this->plugin->profiles()->full($this->plugin->core()->contacts()->get((int) $contact->id))]);
    }

    // ---- merge and block -----------------------------------------------------------------------------------------------

    public function merge(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $contact = $this->contact($request);
        if ($contact instanceof WP_Error) {
            return $contact;
        }
        $other = $this->plugin->core()->contacts()->findByPublicId((string) ($this->body($request)['other'] ?? ''));
        if ($other === null || $other->id === $contact->id) {
            return new WP_Error('silc_not_found', __('Pick another person to merge.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 404]);
        }
        $survivor = $this->plugin->core()->contacts()->merge((int) $contact->id, (int) $other->id, 'operator');
        do_action('silc_contact_merged', (int) $survivor->id);
        $this->audit('contact.merge', (int) $survivor->id, ['merged' => $other->publicId]);

        return $this->ok(['contact' => $this->plugin->profiles()->full($survivor)]);
    }

    public function block(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $contact = $this->contact($request);
        if ($contact instanceof WP_Error) {
            return $contact;
        }
        $this->plugin->core()->contacts()->block($contact);
        $this->audit('contact.block', (int) $contact->id, []);

        return $this->ok(['contact' => $this->plugin->profiles()->full($this->plugin->core()->contacts()->get((int) $contact->id))]);
    }

    public function unblock(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $contact = $this->contact($request);
        if ($contact instanceof WP_Error) {
            return $contact;
        }
        $this->plugin->core()->contacts()->unblock($contact);
        $this->audit('contact.unblock', (int) $contact->id, []);

        return $this->ok(['contact' => $this->plugin->profiles()->full($this->plugin->core()->contacts()->get((int) $contact->id))]);
    }

    // ---- helpers ---------------------------------------------------------------------------------------------------------

    public function export(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $contact = $this->contact($request);
        if ($contact instanceof WP_Error) {
            return $contact;
        }
        $items = $this->plugin->personalData()->export((int) $contact->id);
        $this->audit('contact.export', (int) $contact->id, ['items' => count($items)]);

        return $this->ok(['contact' => $contact->publicId, 'exportedAt' => gmdate('c'), 'items' => $items]);
    }

    public function erase(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $contact = $this->contact($request);
        if ($contact instanceof WP_Error) {
            return $contact;
        }
        if (($this->body($request)['confirm'] ?? null) !== true) {
            return new WP_Error('silc_confirm', __('Confirm that this person and everything about them should be deleted.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400]);
        }
        $removed = $this->plugin->personalData()->erase((int) $contact->id, 'operator');

        return $this->ok(['erased' => true, 'removed' => $removed]);
    }

    protected function contact(WP_REST_Request $request): Contact|WP_Error
    {
        $contacts = $this->plugin->core()->contacts();
        $contact = $contacts->findByPublicId((string) $request['id']);
        if ($contact !== null && $contact->mergedIntoId !== null) {
            $contact = $contacts->find($contact->mergedIntoId);
        }

        return $contact ?? new WP_Error('silc_not_found', __('That person was not found.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 404]);
    }

    /** @param array<string, mixed> $data */
    protected function audit(string $action, int $contactId, array $data): void
    {
        $this->plugin->db()->insert('audit', [
            'user_id' => get_current_user_id(),
            'action' => $action,
            'object' => 'contact',
            'object_id' => $contactId,
            'data' => $data !== [] ? Db::json($data) : null,
            'ip_hash' => RateLimiter::ipHash(),
            'created_at' => Db::dt($this->plugin->clock()->now()),
        ]);
    }
}
