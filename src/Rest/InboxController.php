<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Rest;

use SalesIgniter\LiveChat\Capabilities;
use SalesIgniter\LiveChat\Chat\Present;
use SalesIgniter\LiveChat\Data\Db;
use SalesIgniter\LiveChat\Data\WpConversationStore;
use SalesIgniter\LiveChat\Inbox\Access;
use SalesIgniter\LiveChat\Inbox\InboxQuery;
use SalesIgniter\LiveChat\Inbox\SidebarLayout;
use SalesIgniter\LiveChat\Privacy\AuditLog;
use Silc\Vendor\SalesIgniter\ConversationCore\Conversations\ConversationService;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Author;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Conversation;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Message;
use Silc\Vendor\SalesIgniter\ConversationCore\Realtime\Events;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_User;

/**
 * The operator inbox (PLAN §10 "Inbox", "Operators"). Every route needs `silc_answer_chats` (cookie + REST nonce);
 * conversations an operator may not see are "not found".
 */
class InboxController extends Controller
{
    protected const ID = '(?P<id>[0-9A-Za-z]{26})';

    public function register(): void
    {
        register_rest_route(self::REST_NAMESPACE, '/inbox', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'inbox'],
            'permission_callback' => [$this, 'canAnswer'],
        ]);
        register_rest_route(self::REST_NAMESPACE, '/conversations/' . self::ID, [
            ['methods' => WP_REST_Server::READABLE, 'callback' => [$this, 'show'], 'permission_callback' => [$this, 'canAnswer']],
            ['methods' => 'PATCH, PUT', 'callback' => [$this, 'patch'], 'permission_callback' => [$this, 'canAnswer']],
            ['methods' => WP_REST_Server::DELETABLE, 'callback' => [$this, 'destroy'], 'permission_callback' => [$this, 'canManageChats']],
        ]);
        register_rest_route(self::REST_NAMESPACE, '/conversations/' . self::ID . '/messages', [
            ['methods' => WP_REST_Server::READABLE, 'callback' => [$this, 'messages'], 'permission_callback' => [$this, 'canAnswer']],
            ['methods' => WP_REST_Server::CREATABLE, 'callback' => [$this, 'reply'], 'permission_callback' => [$this, 'canAnswer']],
        ]);
        foreach (['takeover', 'handback', 'resolve', 'reopen', 'read', 'typing', 'attachments'] as $action) {
            register_rest_route(self::REST_NAMESPACE, '/conversations/' . self::ID . '/' . $action, [
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => [$this, $action === 'attachments' ? 'upload' : $action],
                'permission_callback' => [$this, 'canAnswer'],
            ]);
        }
        register_rest_route(self::REST_NAMESPACE, '/conversations/bulk', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$this, 'bulk'],
            'permission_callback' => [$this, 'canAnswer'],
        ]);
        register_rest_route(self::REST_NAMESPACE, '/conversations/' . self::ID . '/reminders', [
            ['methods' => WP_REST_Server::READABLE, 'callback' => [$this, 'reminders'], 'permission_callback' => [$this, 'canAnswer']],
            ['methods' => WP_REST_Server::CREATABLE, 'callback' => [$this, 'remind'], 'permission_callback' => [$this, 'canAnswer']],
        ]);
        register_rest_route(self::REST_NAMESPACE, '/reminders/(?P<rid>\d+)', [
            'methods' => WP_REST_Server::DELETABLE,
            'callback' => [$this, 'cancelReminder'],
            'permission_callback' => [$this, 'canAnswer'],
        ]);
        register_rest_route(self::REST_NAMESPACE, '/views', [
            ['methods' => WP_REST_Server::READABLE, 'callback' => [$this, 'views'], 'permission_callback' => [$this, 'canAnswer']],
            ['methods' => 'PUT', 'callback' => [$this, 'saveViews'], 'permission_callback' => [$this, 'canAnswer']],
        ]);
        register_rest_route(self::REST_NAMESPACE, '/sidebar', [
            ['methods' => WP_REST_Server::READABLE, 'callback' => fn () => $this->ok(['sidebar' => SidebarLayout::read(get_current_user_id())]), 'permission_callback' => [$this, 'canAnswer']],
            ['methods' => 'PUT', 'callback' => fn (WP_REST_Request $r) => $this->ok(['sidebar' => SidebarLayout::save(get_current_user_id(), $this->body($r))]), 'permission_callback' => [$this, 'canAnswer']],
        ]);
        register_rest_route(self::REST_NAMESPACE, '/operators', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => fn () => $this->ok(['operators' => $this->plugin->operators()->directory()]),
            'permission_callback' => [$this, 'canAnswer'],
        ]);
        register_rest_route(self::REST_NAMESPACE, '/presence', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$this, 'presence'],
            'permission_callback' => [$this, 'canAnswer'],
        ]);
    }

    // ---- list and detail -------------------------------------------------------------------------------------------

    public function inbox(WP_REST_Request $request): WP_REST_Response
    {
        $view = (string) ($request->get_param('view') ?? 'all');
        $filters = null;
        if (str_starts_with($view, 'v:')) {
            foreach ($this->savedViews() as $saved) {
                if ('v:' . $saved['id'] === $view) {
                    $filters = $saved['filters'];
                }
            }
        }
        $view = $filters !== null || InboxQuery::validView($view) !== null ? $view : 'all';
        $query = $this->query();
        $userId = get_current_user_id();
        $search = (string) ($request->get_param('q') ?? '');
        $scope = (array) apply_filters('silc_inbox_scope', [], $request);
        $turn = $request->get_param('turn');
        if (is_string($turn) && in_array($turn, ['needs', 'replied'], true)) {
            $scope['turn'] = $turn;
        }
        $out = [
            'conversations' => $query->list(
                $userId,
                $view,
                $search,
                $request->get_param('before') !== null ? (string) $request->get_param('before') : null,
                $filters,
                max(0, (int) $request->get_param('offset')),
                $scope
            ),
            'counts' => $query->counts($userId),
            'turnCounts' => $query->turnCounts($userId, $view, $search, $filters, $scope),
        ];
        if ($view === 'resolved') {
            $out['csat'] = $this->plugin->followups()->csat(30);
        }

        return $this->ok($out);
    }

    // ---- saved views (per operator) -----------------------------------------------------------------------------------

    /** @return list<array{id: string, name: string, filters: array<string, mixed>}> */
    private function savedViews(): array
    {
        $views = get_user_meta(get_current_user_id(), 'silc_views', true);

        return is_array($views) ? array_values(array_filter($views, 'is_array')) : [];
    }

    public function views(): WP_REST_Response
    {
        return $this->ok(['views' => $this->savedViews()]);
    }

    public function saveViews(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $list = $this->body($request)['views'] ?? null;
        if (! is_array($list) || count($list) > 12) {
            return new WP_Error('silc_invalid', __('Up to 12 views.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400]);
        }
        $clean = [];
        foreach ($list as $view) {
            if (! is_array($view)) {
                continue;
            }
            $name = mb_substr(trim(sanitize_text_field((string) ($view['name'] ?? ''))), 0, 40);
            if ($name === '') {
                return new WP_Error('silc_invalid', __('Give each view a name.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400]);
            }
            $id = preg_match('/^[a-z0-9]{1,12}$/', (string) ($view['id'] ?? '')) === 1 ? (string) $view['id'] : strtolower(wp_generate_password(8, false));
            $clean[] = ['id' => $id, 'name' => $name, 'filters' => InboxQuery::cleanFilters(is_array($view['filters'] ?? null) ? $view['filters'] : [])];
        }
        update_user_meta(get_current_user_id(), 'silc_views', $clean);

        return $this->ok(['views' => $clean]);
    }

    // ---- bulk actions -----------------------------------------------------------------------------------------------

    /** One action on up to 100 conversations: resolve, reopen, assign, snooze, wake or mark read. */
    public function bulk(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $body = $this->body($request);
        $ids = isset($body['ids']) && is_array($body['ids']) ? array_slice(array_values(array_unique(array_map('strval', $body['ids']))), 0, 100) : [];
        $action = (string) ($body['action'] ?? '');
        if ($ids === [] || ! in_array($action, ['resolve', 'reopen', 'assign', 'snooze', 'wake', 'read', 'delete'], true)) {
            return new WP_Error('silc_invalid', __('Pick conversations and an action.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400]);
        }
        $me = get_current_user_id();
        $service = $this->plugin->core()->conversations();
        $to = array_key_exists('assignee', $body) && $body['assignee'] !== null && $body['assignee'] !== '' ? (int) $body['assignee'] : null;
        if ($action === 'assign' && $to !== null && ! user_can($to, Capabilities::ANSWER)) {
            return new WP_Error('silc_assignee', __('That person can’t answer chats.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400]);
        }
        $until = null;
        if ($action === 'snooze') {
            $until = $this->snoozeTime($body['snooze'] ?? null);
            if ($until instanceof WP_Error) {
                return $until;
            }
        }
        $done = 0;
        $failed = [];
        foreach ($ids as $publicId) {
            $c = $service->findByPublicId(strtoupper($publicId));
            if ($c === null || ! Access::canSee($me, $c)) {
                $failed[$publicId] = __('Not found.', 'sales-igniter-live-chat-ai-chatbot-lite');
                continue;
            }
            try {
                $result = match ($action) {
                    'resolve' => $service->resolve($c)->conversation,
                    'reopen' => $c->status === \Silc\Vendor\SalesIgniter\ConversationCore\Domain\Status::Pending ? $this->plugin->followups()->wake($c) : $service->reopen($c)->conversation,
                    'assign' => Access::canAssign($me, $c, $to)
                        ? $service->assign($c, $to, $to !== null ? $this->plugin->operators()->name($to) : '')->conversation
                        : new WP_Error('rest_forbidden', __('Only managers can reassign a colleague’s chat.', 'sales-igniter-live-chat-ai-chatbot-lite')),
                    'snooze' => $this->plugin->followups()->snooze($c, $until),
                    'wake' => $this->plugin->followups()->wake($c),
                    'read' => $this->markRead($c),
                    'delete' => current_user_can(Capabilities::MANAGE_CHATS)
                        ? $this->deleteConversation($c)
                        : new WP_Error('rest_forbidden', __('Only managers can delete conversations.', 'sales-igniter-live-chat-ai-chatbot-lite')),
                };
                if ($result instanceof WP_Error) {
                    $failed[$publicId] = $result->get_error_message();
                } else {
                    $done++;
                }
            } catch (\Throwable $e) {
                $failed[$publicId] = $e->getMessage();
            }
        }

        return $this->ok(['done' => $done, 'failed' => $failed, 'counts' => $this->query()->counts($me)]);
    }

    /** Deletes a conversation (PLAN §12 `silc_manage_chats`; QA LC-QA-25). */
    public function destroy(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $conversation = $this->conversation($request);
        if ($conversation instanceof WP_Error) {
            return $conversation;
        }
        $this->deleteConversation($conversation);

        return $this->ok(['deleted' => $conversation->publicId, 'counts' => $this->query()->counts(get_current_user_id())]);
    }

    /**
     * Its messages, files, reminders and events go too (PersonalData::eraseConversations); the person stays.
     * Audited with the reference only.
     */
    private function deleteConversation(Conversation $c): Conversation
    {
        $note = (array) apply_filters('silc_conversation_delete_audit', [], $c);
        $rows = $this->plugin->personalData()->eraseConversations([(int) $c->id]);
        (new AuditLog($this->plugin))->write('conversation.delete', 'conversation', (int) $c->id, ['ref' => $c->ref, 'rows' => array_sum($rows)] + $note);
        $this->plugin->outbox()->publish(Events::OPERATORS, 'conversation.changed', ['id' => $c->publicId, 'deleted' => true]);
        do_action('silc_conversation_deleted', $c->publicId);

        return $c;
    }

    private function markRead(Conversation $c): Conversation
    {
        $seq = $this->lastSeq($c);
        $this->plugin->conversationData()->operatorRead((int) $c->id, $seq);
        $this->plugin->outbox()->publish(Events::conversationChannel($c->publicId), 'seen', ['seq' => $seq]);

        return $c;
    }

    /**
     * A snooze time from the app: an ISO 8601 time, or "reply" (until the visitor writes: null).
     *
     * @return \DateTimeImmutable|null|WP_Error
     */
    private function snoozeTime(mixed $value): \DateTimeImmutable|null|WP_Error
    {
        if ($value === 'reply') {
            return null;
        }
        if (! is_string($value) || $value === '') {
            return new WP_Error('silc_snooze', __('Pick when the snooze ends.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400]);
        }
        try {
            return (new \DateTimeImmutable($value))->setTimezone(new \DateTimeZone('UTC'));
        } catch (\Throwable) {
            return new WP_Error('silc_snooze', __('That time could not be read.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400]);
        }
    }

    // ---- reminders ----------------------------------------------------------------------------------------------------

    public function reminders(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $conversation = $this->conversation($request);
        if ($conversation instanceof WP_Error) {
            return $conversation;
        }

        return $this->ok(['reminders' => $this->plugin->followups()->reminders($conversation, get_current_user_id())]);
    }

    public function remind(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $conversation = $this->conversation($request);
        if ($conversation instanceof WP_Error) {
            return $conversation;
        }
        $body = $this->body($request);
        $due = $this->snoozeTime($body['due'] ?? null);
        if (! $due instanceof \DateTimeImmutable) {
            return $due instanceof WP_Error ? $due : new WP_Error('silc_remind', __('Pick when to be reminded.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400]);
        }
        $before = $this->lastSeq($conversation);
        $reminder = $this->plugin->followups()->remind($conversation, get_current_user_id(), $due, is_string($body['note'] ?? null) ? $body['note'] : '');
        if ($reminder instanceof WP_Error) {
            return $reminder;
        }

        return $this->ok(['reminder' => $reminder, 'messages' => $this->messageViews($conversation, $before)], 201);
    }

    public function cancelReminder(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        if (! $this->plugin->followups()->cancelReminder((int) $request->get_param('rid'), get_current_user_id())) {
            return new WP_Error('silc_not_found', __('That reminder was not found.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 404]);
        }

        return $this->ok(['deleted' => true]);
    }

    public function show(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $conversation = $this->conversation($request);
        if ($conversation instanceof WP_Error) {
            return $conversation;
        }

        return $this->ok($this->detail($conversation));
    }

    public function messages(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $conversation = $this->conversation($request);
        if ($conversation instanceof WP_Error) {
            return $conversation;
        }

        return $this->ok($this->payload($conversation, max(0, (int) $request->get_param('after_seq'))));
    }

    public function patch(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $conversation = $this->conversation($request);
        if ($conversation instanceof WP_Error) {
            return $conversation;
        }
        $body = $this->body($request);
        $service = $this->plugin->core()->conversations();
        if (array_key_exists('assignee', $body)) {
            $to = $body['assignee'] === null || $body['assignee'] === '' ? null : (int) $body['assignee'];
            if ($to !== null && ! user_can($to, Capabilities::ANSWER)) {
                return new WP_Error('silc_assignee', __('That person can’t answer chats.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400]);
            }
            if (! Access::canAssign(get_current_user_id(), $conversation, $to)) {
                return new WP_Error('rest_forbidden', __('Only managers can reassign a colleague’s chat.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 403]);
            }
            $conversation = $service->assign($conversation, $to, $to !== null ? $this->plugin->operators()->name($to) : '')->conversation;
        }
        if (isset($body['status']) && is_string($body['status'])) {
            $conversation = match ($body['status']) {
                'resolved' => $service->resolve($conversation)->conversation,
                'open' => $this->plugin->followups()->wake($service->reopen($conversation)->conversation),
                default => $conversation,
            };
        }
        if (array_key_exists('callback', $body) && ! $body['callback'] && $this->plugin->phones()->callback((int) $conversation->id) !== null) {
            $this->plugin->phones()->callbackDone($conversation, $this->plugin->operators()->name(get_current_user_id()));
        }
        if (array_key_exists('snooze', $body)) {
            if ($body['snooze'] === null || $body['snooze'] === false) {
                $conversation = $this->plugin->followups()->wake($conversation);
            } else {
                $until = $this->snoozeTime($body['snooze']);
                if ($until instanceof WP_Error) {
                    return $until;
                }
                $snoozed = $this->plugin->followups()->snooze($conversation, $until);
                if ($snoozed instanceof WP_Error) {
                    return $snoozed;
                }
                $conversation = $snoozed;
            }
        }

        return $this->ok(['conversation' => $this->summary($conversation)] + $this->extra($conversation));
    }

    // ---- replies and transitions -----------------------------------------------------------------------------------

    public function reply(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $conversation = $this->conversation($request);
        if ($conversation instanceof WP_Error) {
            return $conversation;
        }
        $body = $this->body($request);
        $text = is_string($body['text'] ?? null) ? trim(str_replace("\r\n", "\n", (string) $body['text'])) : '';
        $text = mb_substr(wp_check_invalid_utf8($text), 0, 20000);
        $files = isset($body['attachments']) && is_array($body['attachments']) ? array_values(array_map('intval', $body['attachments'])) : [];
        $note = ! empty($body['note']);
        if ($text === '' && $files === []) {
            return new WP_Error('silc_empty', __('Write a reply first.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400]);
        }
        $sendAs = is_string($body['send_as'] ?? null) ? (string) $body['send_as'] : ConversationService::SEND_AUTO;
        if (! in_array($sendAs, (array) apply_filters('silc_reply_send_as', [ConversationService::SEND_AUTO, ConversationService::SEND_CHAT]), true)) {
            return new WP_Error('silc_send_as', __('Unknown way to send.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400]);
        }
        $me = wp_get_current_user();
        $expect = isset($body['expect_seq']) ? (int) $body['expect_seq'] : null;
        if (! $note && $expect !== null && empty($body['force']) && $this->plugin->settings()->bool('operators.confirm_second_reply')) {
            $other = $this->otherReplySince($conversation, $expect, (int) $me->ID);
            if ($other !== null) {
                /* translators: %s: text filled in by the plugin. */
                return new WP_Error('silc_collision', sprintf(__('%s replied while you were writing. Send yours too?', 'sales-igniter-live-chat-ai-chatbot-lite'), $other), ['status' => 409, 'by' => $other]);
            }
        }
        if ($text === '') {
            $text = __('(file)', 'sales-igniter-live-chat-ai-chatbot-lite');
        }
        $service = $this->plugin->core()->conversations();
        $posted = $service->postFromOperator(
            $conversation,
            (int) $me->ID,
            $this->plugin->operators()->name((int) $me->ID),
            $text,
            $note,
            $files !== [] ? ['attachments' => $files] : [],
            $sendAs,
        );
        if ($files !== []) {
            $this->plugin->attachments()->attach($files, (int) $posted->message->id, (int) $conversation->id);
        }
        $this->plugin->conversationData()->operatorRead((int) $conversation->id, $posted->message->seq);
        do_action('silc_reply_posted', $conversation, $posted, $body, $text);
        $fresh = $posted->conversation;
        if (! $note && ! empty($body['resolve'])) {
            $fresh = $service->resolve($fresh)->conversation;
        }
        $after = $expect ?? ($posted->message->seq - 1 - count($posted->systemMessages));

        return $this->ok($this->payload($fresh, max(0, $after)), 201);
    }

    public function takeover(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->transition($request, function (Conversation $c, WP_User $me) {
            if (! Access::canAssign((int) $me->ID, $c, (int) $me->ID)) {
                return new WP_Error('rest_forbidden', __('Only managers can take a colleague’s chat.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 403]);
            }

            return $this->plugin->core()->conversations()->takeOver($c, (int) $me->ID, $this->plugin->operators()->name((int) $me->ID))->conversation;
        });
    }

    public function handback(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $note = $this->body($request)['note'] ?? null;
        if (! $this->plugin->ai()->available()) {
            // nobody would answer: the chat would sit with an AI that can't reply (QA LC-QA-11)
            return new WP_Error('silc_ai_off', __('The AI Chatbot is off, so it can’t take this chat back. Switch it on in AI Chatbot settings.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 409]);
        }

        return $this->transition($request, fn (Conversation $c, WP_User $me) => $this->plugin->core()->conversations()->handBack(
            $c,
            is_string($note) ? mb_substr(trim($note), 0, 2000) : null,
            $this->plugin->operators()->name((int) $me->ID)
        )->conversation);
    }

    public function resolve(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->transition($request, fn (Conversation $c) => $this->plugin->core()->conversations()->resolve($c)->conversation);
    }

    public function reopen(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->transition($request, fn (Conversation $c) => $this->plugin->core()->conversations()->reopen($c)->conversation);
    }

    public function read(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $conversation = $this->conversation($request);
        if ($conversation instanceof WP_Error) {
            return $conversation;
        }
        $seq = (int) ($this->body($request)['seq'] ?? 0);
        $this->plugin->conversationData()->operatorRead((int) $conversation->id, $seq);
        // the visitor's widget shows "Seen"
        $this->plugin->outbox()->publish(Events::conversationChannel($conversation->publicId), 'seen', ['seq' => $seq]);

        return $this->ok(['ok' => true, 'counts' => $this->query()->counts(get_current_user_id())]);
    }

    public function typing(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $conversation = $this->conversation($request);
        if ($conversation instanceof WP_Error) {
            return $conversation;
        }
        $me = get_current_user_id();
        $note = ! empty($this->body($request)['note']);
        if ($this->plugin->rateLimiter()->allow('typing:o:' . $conversation->id . ':' . $me, 1, 2)) {
            if (! $note) {
                $this->plugin->core()->events()->typing($conversation, 'operator');
            }
            // collision warning for colleagues: "Sam is replying"
            $this->plugin->outbox()->publish(Events::OPERATORS, 'operator.typing', [
                'conversation' => $conversation->publicId,
                'user' => $me,
                'name' => $this->plugin->operators()->name($me),
                'note' => $note,
            ]);
        }

        return $this->ok(['ok' => true]);
    }

    public function upload(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $conversation = $this->conversation($request);
        if ($conversation instanceof WP_Error) {
            return $conversation;
        }
        $files = $request->get_file_params();
        if (! isset($files['file']) || ! is_array($files['file'])) {
            return new WP_Error('silc_upload', __('The file did not arrive. Please try again.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400]);
        }
        $row = $this->plugin->attachments()->store($files['file'], (int) $conversation->id);

        return $row instanceof WP_Error ? $row : $this->ok(['attachment' => $this->plugin->attachments()->present($row)], 201);
    }

    public function presence(WP_REST_Request $request): WP_REST_Response
    {
        $body = $this->body($request);
        $online = array_key_exists('online', $body) ? (bool) $body['online'] : null;
        $state = $this->plugin->operators()->heartbeat(get_current_user_id(), $online, ! empty($body['active']));

        return $this->ok($state + ['counts' => $this->query()->counts(get_current_user_id())]);
    }

    // ---- helpers ---------------------------------------------------------------------------------------------------

    /** @param callable(Conversation, WP_User): (Conversation|WP_Error) $change */
    private function transition(WP_REST_Request $request, callable $change): WP_REST_Response|WP_Error
    {
        $conversation = $this->conversation($request);
        if ($conversation instanceof WP_Error) {
            return $conversation;
        }
        $before = $this->lastSeq($conversation);
        $fresh = $change($conversation, wp_get_current_user());
        if ($fresh instanceof WP_Error) {
            return $fresh;
        }

        return $this->ok($this->payload($fresh, $before));
    }

    /**
     * What the inbox's actions answer: the conversation and the messages after a seq (and what's added to them;
     * routes use it too).
     *
     * @return array<string, mixed>
     */
    public function payload(Conversation $c, int $afterSeq): array
    {
        return [
            'conversation' => $this->summary($c),
            'messages' => $this->messageViews($c, $afterSeq),
        ] + $this->extra($c);
    }

    public function seqOf(Conversation $c): int
    {
        return $this->lastSeq($c);
    }

    /**
     * What else goes with a conversation in the inbox's answers.
     *
     * @return array<string, mixed>
     */
    private function extra(Conversation $c): array
    {
        return (array) apply_filters('silc_conversation_extra', [], $c);
    }

    protected function conversation(WP_REST_Request $request): Conversation|WP_Error
    {
        $conversation = $this->plugin->core()->conversations()->findByPublicId(strtoupper((string) $request->get_param('id')));
        if ($conversation === null || ! Access::canSee(get_current_user_id(), $conversation)) {
            return new WP_Error('silc_not_found', __('This conversation was not found.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 404]);
        }

        return $conversation;
    }

    private function query(): InboxQuery
    {
        return new InboxQuery($this->plugin->db(), $this->plugin->operators());
    }

    protected function lastSeq(Conversation $c): int
    {
        return (int) ($this->plugin->conversationData()->extra((int) $c->id)['last_seq'] ?? 0);
    }

    /** @return array<string, mixed> */
    protected function summary(Conversation $c): array
    {
        $row = $this->query()->row((int) $c->id) ?? [];
        $extra = $this->plugin->conversationData()->extra((int) $c->id);

        $rating = $this->plugin->followups()->ratingOf((int) $c->id);

        return (array) apply_filters('silc_conversation_summary', $row + [
            'ratingComment' => $rating['comment'],
            'lastSeq' => (int) ($extra['last_seq'] ?? 0),
            'operatorReadSeq' => (int) ($extra['operator_last_read_seq'] ?? 0),
            'contactReadSeq' => $c->contactLastReadSeq,
            'originUrl' => isset($extra['origin_url']) ? (string) $extra['origin_url'] : null,
            'createdAt' => Present::time($c->createdAt),
            // {at, when, phone} while the visitor's call-back request waits; PATCH callback: false marks it done
            'callbackRequest' => $this->plugin->phones()->callback((int) $c->id),
        ], $c);
    }

    /** @return array<string, mixed> */
    private function detail(Conversation $c): array
    {
        return (array) apply_filters('silc_conversation_detail', [
            'conversation' => $this->summary($c),
            'messages' => $this->messageViews($c, 0),
            'contact' => $this->contact($c),
            'past' => $this->past($c),
            // whether "Hand to AI" can be offered (QA LC-QA-11)
            'ai' => ['available' => $this->plugin->ai()->available()],
        ] + $this->extra($c), $c);
    }

    /** @return list<array<string, mixed>> */
    protected function messageViews(Conversation $c, int $afterSeq): array
    {
        $files = $this->plugin->attachments()->byMessage((int) $c->id);

        return array_map(
            static fn (Message $m): array => Present::messageForOperator($m, $files[(int) $m->id] ?? []),
            $this->plugin->core()->conversations()->messages($c, $afterSeq, 500)
        );
    }

    /** @return array<string, mixed>|null */
    private function contact(Conversation $c): ?array
    {
        if ($c->contactId === null) {
            return null;
        }
        $contact = $this->plugin->core()->contacts()->find($c->contactId);

        return $contact !== null ? $this->plugin->profiles()->card($contact, $c->originDeviceId) : null;
    }

    /** @return list<array<string, mixed>> */
    private function past(Conversation $c): array
    {
        if ($c->contactId === null) {
            return [];
        }
        $list = [];
        foreach ((new WpConversationStore($this->plugin->db()))->forContact($c->contactId, 11) as $other) {
            if ($other->id === $c->id || ! Access::canSee(get_current_user_id(), $other)) {
                continue;
            }
            $list[] = [
                'id' => $other->publicId,
                'subject' => $other->subject ?? $this->plugin->conversationData()->preview((int) $other->id),
                'status' => $other->status->value,
                'handler' => $other->handler->value,
                'lastChannel' => $other->lastChannel->value,
                'lastMessageAt' => Present::time($other->lastMessageAt ?? $other->createdAt),
            ];
        }

        return array_slice($list, 0, 10);
    }

    /** Another operator's public reply after the seq the composer last saw, by name. */
    private function otherReplySince(Conversation $c, int $seq, int $me): ?string
    {
        foreach ($this->plugin->core()->conversations()->messages($c, $seq, 50) as $m) {
            if ($m->author === Author::Operator && $m->authorId !== $me && $m->isVisibleToContact()) {
                return Present::authorName($m);
            }
        }

        return null;
    }
}
