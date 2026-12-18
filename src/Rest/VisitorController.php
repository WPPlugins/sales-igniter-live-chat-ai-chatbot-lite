<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Rest;

use SalesIgniter\LiveChat\Ai\Sse;
use SalesIgniter\LiveChat\Capabilities;
use SalesIgniter\LiveChat\Chat\ConversationData;
use SalesIgniter\LiveChat\Chat\Present;
use SalesIgniter\LiveChat\Chat\RateLimiter;
use SalesIgniter\LiveChat\Chat\ReplyLater;
use SalesIgniter\LiveChat\Contacts\Phone;
use SalesIgniter\LiveChat\Data\DbRead;
use SalesIgniter\LiveChat\Data\WpConversationStore;
use SalesIgniter\LiveChat\Inbox\Access;
use SalesIgniter\LiveChat\Plugin;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Conversation;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Device;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Handler;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Message;
use Silc\Vendor\SalesIgniter\ConversationCore\Exception\NotAllowed;
use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * The visitor's side of the chat (PLAN §10 "Widget boot", "Visitor chat"). Identity is the device cookie; every
 * route needs the `X-SILC: 1` header (a cross-site form can't send it); conversations the device may not see are
 * "not found" (never "forbidden", so ids can't be probed); writes are rate limited per device and per IP.
 */
class VisitorController extends Controller
{
    protected const ID = '(?P<id>[0-9A-Za-z]{26})';

    public const MAX_TEXT = 5000;

    /** "Talk to a person" asks per browser and ten minutes. */
    public const HANDOFFS_10MIN = 10;

    public function register(): void
    {
        register_rest_route(self::REST_NAMESPACE, '/widget/status', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'status'],
            'permission_callback' => '__return_true',
        ]);
        register_rest_route(self::REST_NAMESPACE, '/visitor/session', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$this, 'session'],
            'permission_callback' => [$this, 'checkHeader'],
        ]);
        register_rest_route(self::REST_NAMESPACE, '/visitor/conversations', [
            ['methods' => WP_REST_Server::READABLE, 'callback' => [$this, 'listConversations'], 'permission_callback' => [$this, 'checkHeader']],
            ['methods' => WP_REST_Server::CREATABLE, 'callback' => [$this, 'startConversation'], 'permission_callback' => [$this, 'checkHeader']],
        ]);
        register_rest_route(self::REST_NAMESPACE, '/visitor/conversations/' . self::ID . '/messages', [
            ['methods' => WP_REST_Server::READABLE, 'callback' => [$this, 'messages'], 'permission_callback' => [$this, 'visitorOwnsChat']],
            ['methods' => WP_REST_Server::CREATABLE, 'callback' => [$this, 'post'], 'permission_callback' => [$this, 'visitorOwnsChat']],
        ]);
        foreach (['attachments' => 'upload', 'read' => 'read', 'typing' => 'typing', 'handoff' => 'handoff', 'email' => 'email', 'phone' => 'phone', 'ai' => 'ai', 'rating' => 'rate'] as $path => $method) {
            register_rest_route(self::REST_NAMESPACE, '/visitor/conversations/' . self::ID . '/' . $path, [
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => [$this, $method],
                'permission_callback' => [$this, 'visitorOwnsChat'],
            ]);
        }
        foreach (['terms' => 'terms'] as $path => $method) {
            register_rest_route(self::REST_NAMESPACE, '/visitor/' . $path, [
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => [$this, $method],
                'permission_callback' => [$this, 'checkHeader'],
            ]);
        }
        register_rest_route(self::REST_NAMESPACE, '/attachments/(?P<id>\d+)', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'download'],
            'permission_callback' => [$this, 'mayDownload'],
        ]);
    }

    public function checkHeader(WP_REST_Request $request): bool|WP_Error
    {
        if ($request->get_header('x_silc') !== '1') {
            return new WP_Error('silc_header', __('This request is not allowed.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 403]);
        }

        return true;
    }

    /**
     * A route of one conversation: the request carries the X-SILC header and the browser's own device owns that
     * conversation. Anyone else gets "not found", the same answer as for an id that does not exist, so ids can't be
     * probed. The callback checks again before it acts.
     */
    public function visitorOwnsChat(WP_REST_Request $request): bool|WP_Error
    {
        $header = $this->checkHeader($request);
        if ($header instanceof WP_Error) {
            return $header;
        }
        $found = $this->conversation($request);

        return $found instanceof WP_Error ? $found : true;
    }

    /**
     * A file link is public only with a valid signature that has not expired; without one, the user must be an
     * operator (the callback then also checks that operator may see that conversation). Anyone else gets "not found".
     */
    public function mayDownload(WP_REST_Request $request): bool|WP_Error
    {
        $signed = $this->plugin->attachments()->verify((int) $request->get_param('id'), (int) $request->get_param('exp'), (string) $request->get_param('sig'));
        if ($signed || current_user_can(Capabilities::ANSWER)) {
            return true;
        }

        return new WP_Error('silc_not_found', __('Not found.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 404]);
    }

    // ---- boot ------------------------------------------------------------------------------------------------------

    public function status(): WP_REST_Response
    {
        $now = $this->plugin->clock()->now();
        $hours = $this->plugin->hours();
        $online = $this->plugin->routing()->personAvailable();

        return $this->ok([
            'online' => $online,
            'team' => $this->plugin->operators()->publicTeam(),
            'ai' => $this->plugin->routing()->aiAvailable(),
            'hoursOpen' => $hours->isOpen($now),
            'nextOpen' => $online ? null : Present::time($hours->nextOpen($now)),
            'timezone' => $hours->zone()->getName(),
            // the chat terms line and dialog (the same for everyone; the visitor's answer is in the silc_terms cookie)
            'terms' => $this->plugin->chatTerms()->widgetText(),
        ]);
    }

    public function session(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $body = $this->body($request);
        $session = $this->plugin->visitorSession();
        $create = ! empty($body['create']) || is_user_logged_in();
        $device = $session->device();
        if ($device === null && ! $create) {
            return $this->ok(apply_filters('silc_visitor_session', ['device' => false, 'contact' => null, 'conversations' => [], 'loggedIn' => false], null));
        }
        if ($device === null && ! $this->allowIp()) {
            return $this->tooMany();
        }
        $device = $session->open();

        return $this->ok(apply_filters('silc_visitor_session', [
            'device' => true,
            'loggedIn' => is_user_logged_in(),
            'contact' => $this->contactView($device),
            'conversations' => $this->visible($device),
            'terms' => $this->plugin->chatTerms()->forWidget($device),
        ], $device));
    }

    /**
     * The chat terms dialog (2026-10-12): `agree: true` is the visitor's explicit yes to the chat's terms
     * (their device is made if they have none yet), `agree: false` withdraws it. Never touches `si_consent`.
     */
    public function terms(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $agree = $this->body($request)['agree'] ?? null;
        if (! is_bool($agree)) {
            return new WP_Error('silc_terms', __('Please choose Agree or Withdraw.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400]);
        }
        $session = $this->plugin->visitorSession();
        $terms = $this->plugin->chatTerms();
        $device = $session->device();
        if ($agree) {
            if ($device === null && ! $this->allowIp()) {
                return $this->tooMany();
            }
            $device = $session->open();
            $terms->agree($device);
        } else {
            $terms->withdraw($device);
        }
        $state = $device !== null ? $terms->forWidget($device) : ['state' => 'withdrawn', 'at' => Present::time($this->plugin->clock()->now())];

        return $this->ok(['terms' => $state]);
    }

    // ---- conversations ---------------------------------------------------------------------------------------------

    public function listConversations(): WP_REST_Response
    {
        $device = $this->plugin->visitorSession()->device();

        return $this->ok(['conversations' => $device === null ? [] : $this->visible($device)]);
    }

    public function startConversation(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $body = $this->body($request);
        $text = $this->text($body['text'] ?? '');
        if ($text === '') {
            return new WP_Error('silc_empty', __('Please write a message.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400]);
        }
        $name = isset($body['name']) && is_string($body['name']) ? mb_substr(sanitize_text_field($body['name']), 0, 100) : '';
        $email = isset($body['email']) && is_string($body['email']) ? trim($body['email']) : '';
        if ($email !== '' && ! is_email($email)) {
            return new WP_Error('silc_email', __('Please check the email address.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400, 'field' => 'email']);
        }
        $phone = $this->phoneFrom($body);
        if ($phone instanceof WP_Error) {
            return $phone;
        }
        if (! $this->allowIp()) {
            return $this->tooMany();
        }
        $session = $this->plugin->visitorSession();
        $device = $session->open();
        if (! $this->allowDevice($device)) {
            return $this->tooMany();
        }
        [$name, $email] = array_values((array) apply_filters('silc_new_chat_visitor', [$name, $email]));
        $core = $this->plugin->core();
        $contact = $session->contact($device, $name !== '' ? $name : null);
        if ($contact->isBlocked()) {
            return new WP_Error('silc_blocked', __('This chat is closed.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 403]);
        }
        if ($email !== '') {
            $contact = $core->contacts()->claimEmail($contact, $email, $name !== '' ? $name : null)->contact;
        }
        $topic = isset($body['topic']) && is_string($body['topic']) ? mb_substr(sanitize_text_field($body['topic']), 0, 120) : '';
        $page = (array) apply_filters('silc_chat_page', isset($body['page']) && is_array($body['page']) ? $body['page'] : []);
        $routing = $this->plugin->routing();
        $route = $routing->forNewChat($routing->contextFor($page, trim($topic . "\n" . $text), $contact->id));
        $conversation = $core->conversations()->start(
            $contact->id,
            $device->id,
            $route['handler'],
            $route['assignee'],
            $topic !== '' ? $topic : ConversationData::excerpt($text, 80),
        );
        $routing->remember((int) $conversation->id, $route);
        if (isset($page['url']) && is_string($page['url'])) {
            $this->plugin->conversationData()->setOrigin((int) $conversation->id, esc_url_raw($page['url']));
        }
        do_action('silc_chat_opened', $conversation, $body);
        $posted = $core->conversations()->postFromContact($conversation, $text, reopenAs: $routing->reopenAs());
        if ($phone !== null) {
            $this->plugin->phones()->fromVisitor($contact, $session->device() ?? $device, $posted->conversation, $phone);
        }
        $this->plugin->stepIn()->afterContactMessage($posted->conversation);
        // the first message under the chat terms line is the visitor's agreement (2026-10-12)
        $this->plugin->chatTerms()->chatStarted($device);
        do_action('silc_conversation_started', $posted->conversation, $posted->message);

        $device = $session->device() ?? $device;

        return $this->ok(apply_filters('silc_chat_started_view', [
            'conversation' => $this->conversationView($posted->conversation),
            'messages' => $this->messageViews($posted->conversation, 0),
            'contact' => $this->contactView($device),
            'terms' => $this->plugin->chatTerms()->forWidget($device),
        ], $device, $email), 201);
    }

    public function messages(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $conversation = $this->conversation($request);
        if ($conversation instanceof WP_Error) {
            return $conversation;
        }
        $after = max(0, (int) $request->get_param('after_seq'));
        if ($this->plugin->stepIn()->checkDue() > 0) {
            $conversation = $this->plugin->core()->conversations()->findByPublicId($conversation->publicId) ?? $conversation;
        }

        return $this->ok([
            'conversation' => $this->conversationView($conversation),
            'messages' => $this->messageViews($conversation, $after),
        ]);
    }

    public function post(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $conversation = $this->conversation($request);
        if ($conversation instanceof WP_Error) {
            return $conversation;
        }
        $device = $this->plugin->visitorSession()->device();
        if ($device === null || ! $this->allowDevice($device)) {
            return $this->tooMany();
        }
        $body = $this->body($request);
        $text = $this->text($body['text'] ?? '');
        $files = isset($body['attachments']) && is_array($body['attachments']) ? array_map('intval', $body['attachments']) : [];
        if ($text === '' && $files === []) {
            return new WP_Error('silc_empty', __('Please write a message.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400]);
        }
        if ($this->blocked($conversation)) {
            return new WP_Error('silc_blocked', __('This chat is closed.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 403]);
        }
        if ($text === '') {
            $text = $this->fileNames($files, (int) $conversation->id);
        }
        $posted = $this->plugin->core()->conversations()->postFromContact(
            $conversation,
            $text,
            meta: $files !== [] ? ['attachments' => $files] : [],
            reopenAs: $this->plugin->routing()->reopenAs(),
        );
        if ($files !== []) {
            $this->plugin->attachments()->attach($files, (int) $posted->message->id, (int) $conversation->id);
        }
        $this->plugin->stepIn()->afterContactMessage($posted->conversation);

        return $this->ok([
            'conversation' => $this->conversationView($posted->conversation),
            'messages' => $this->messageViews($posted->conversation, $posted->message->seq - 1),
        ], 201);
    }

    public function upload(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $conversation = $this->conversation($request);
        if ($conversation instanceof WP_Error) {
            return $conversation;
        }
        $device = $this->plugin->visitorSession()->device();
        if ($device === null || ! $this->allowDevice($device)) {
            return $this->tooMany();
        }
        $files = $request->get_file_params();
        if (! isset($files['file']) || ! is_array($files['file'])) {
            return new WP_Error('silc_upload', __('The file did not arrive. Please try again.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400]);
        }
        $row = $this->plugin->attachments()->store($files['file'], (int) $conversation->id);
        if ($row instanceof WP_Error) {
            return $row;
        }

        return $this->ok(['attachment' => $this->plugin->attachments()->present($row)], 201);
    }

    public function read(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $conversation = $this->conversation($request);
        if ($conversation instanceof WP_Error) {
            return $conversation;
        }
        $seq = (int) ($this->body($request)['seq'] ?? 0);
        $fresh = $this->plugin->core()->conversations()->markRead($conversation, $seq);

        return $this->ok(['conversation' => $this->conversationView($fresh)]);
    }

    public function typing(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $conversation = $this->conversation($request);
        if ($conversation instanceof WP_Error) {
            return $conversation;
        }
        $preview = apply_filters('silc_visitor_typing', null, $conversation, $request);
        // one typing event every 2 s per conversation at most (2 in 2 s with a preview: the widget sends one a second,
        // and a fixed 1-second window dropped some of them); extra calls are fine and ignored
        if ($this->plugin->rateLimiter()->allow('typing:' . ($preview !== null ? 'p:' : 'c:') . $conversation->id, $preview !== null ? 2 : 1, 2)) {
            $this->plugin->core()->events()->typing($conversation, 'contact', $preview);
        }

        return $this->ok(['ok' => true]);
    }

    /** The visitor rates a resolved chat: good or bad, with an optional comment (PLAN §15 P6 "CSAT"). */
    public function rate(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $conversation = $this->conversation($request);
        if ($conversation instanceof WP_Error) {
            return $conversation;
        }
        $device = $this->plugin->visitorSession()->device();
        if ($device === null || ! $this->allowDevice($device)) {
            return $this->tooMany();
        }
        $body = $this->body($request);
        $contact = $conversation->contactId !== null ? $this->plugin->core()->contacts()->find($conversation->contactId) : null;
        $who = $contact !== null && $contact->name !== null && $contact->name !== '' ? $contact->name : __('The visitor', 'sales-igniter-live-chat-ai-chatbot-lite');
        $result = $this->plugin->followups()->rate($conversation, (string) ($body['rating'] ?? ''), is_string($body['comment'] ?? null) ? $body['comment'] : '', $who);
        if ($result instanceof WP_Error) {
            return $result;
        }

        return $this->ok(['rating' => $result, 'conversation' => $this->conversationView($conversation)]);
    }

    public function handoff(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $conversation = $this->conversation($request);
        if ($conversation instanceof WP_Error) {
            return $conversation;
        }
        // every ask can start a live wait and alert the team, so one browser gets a few per ten minutes
        $device = $this->plugin->visitorSession()->device();
        if ($device === null || ! $this->plugin->rateLimiter()->allow('handoff:' . (int) $device->id, self::HANDOFFS_10MIN, 600)) {
            return $this->tooMany();
        }
        $before = (int) ($this->plugin->conversationData()->extra((int) $conversation->id)['last_seq'] ?? 0);
        $changed = $this->plugin->core()->conversations()->askForPerson($conversation, $this->plugin->routing()->personAvailable());
        $this->plugin->stepIn()->afterAskForPerson($changed->conversation);
        // who asked, and who had the chat before ('ai': the chat leaves the AI for a person)
        do_action('silc_asked_for_person', $changed, 'visitor', $conversation->handler->value);

        return $this->ok([
            'conversation' => $this->conversationView($changed->conversation),
            'messages' => $this->messageViews($changed->conversation, $before),
        ]);
    }

    /**
     * The AI's answer to the visitor's latest message (PLAN §10 "streams the AI answer"). With `Accept:
     * text/event-stream` the answer arrives word by word (`delta`, `status`, then `done` with the saved message and
     * the conversation); otherwise as one JSON response. Nothing to answer (a person has it, or it is answered)
     * returns at once; a second request while one runs gets `busy` and the answer arrives by the usual updates.
     */
    public function ai(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $conversation = $this->conversation($request);
        if ($conversation instanceof WP_Error) {
            return $conversation;
        }
        if (! $this->plugin->rateLimiter()->allow('ai:c:' . $conversation->id, 6, 60)) {
            return $this->tooMany();
        }
        $body = $this->body($request);
        $after = max(0, (int) ($body['after_seq'] ?? 0));
        $page = (array) apply_filters('silc_chat_page', isset($body['page']) && is_array($body['page']) ? $body['page'] : []);
        $url = isset($page['url']) && is_string($page['url']) ? esc_url_raw(mb_substr($page['url'], 0, 2000)) : null;
        $title = isset($page['title']) && is_string($page['title']) ? mb_substr(sanitize_text_field($page['title']), 0, 200) : null;
        $agent = $this->plugin->ai();
        if (! $agent->needsAnswer($conversation)) {
            return $this->ok(['state' => 'idle'] + $this->aiDone($conversation, $after));
        }
        if (Sse::wanted((string) $request->get_header('accept'))) {
            Sse::start();
            $agent->answer($conversation, function (string $event, array $data) use ($conversation, $after): void {
                if ($event === 'done') {
                    Sse::send('done', $this->aiDone($conversation, $after));
                } elseif (in_array($event, ['delta', 'status', 'error', 'busy', 'idle'], true)) {
                    Sse::send($event, $data);
                }
            }, $url, $title);
            Sse::end();
        }
        $events = [];
        $agent->answer($conversation, static function (string $event, array $data) use (&$events): void {
            if ($event !== 'delta') {
                $events[] = $event;
            }
        }, $url, $title);

        return $this->ok(['state' => in_array('busy', $events, true) ? 'busy' : 'done'] + $this->aiDone($conversation, $after));
    }

    /** @return array{conversation: array<string, mixed>, messages: list<array<string, mixed>>} */
    private function aiDone(Conversation $conversation, int $after): array
    {
        $fresh = $this->plugin->core()->conversations()->findByPublicId($conversation->publicId) ?? $conversation;

        return ['conversation' => $this->conversationView($fresh), 'messages' => $this->messageViews($fresh, $after)];
    }

    public function email(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $conversation = $this->conversation($request);
        if ($conversation instanceof WP_Error) {
            return $conversation;
        }
        $body = $this->body($request);
        $email = isset($body['email']) && is_string($body['email']) ? trim($body['email']) : '';
        if (! is_email($email)) {
            return new WP_Error('silc_email', __('Please check the email address.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400, 'field' => 'email']);
        }
        $device = $this->plugin->visitorSession()->device();
        if ($device === null || ! $this->allowDevice($device)) {
            return $this->tooMany();
        }
        $name = isset($body['name']) && is_string($body['name']) && $body['name'] !== '' ? mb_substr(sanitize_text_field($body['name']), 0, 100) : null;
        $contact = $this->plugin->visitorSession()->contact($device, $name);
        try {
            $this->plugin->core()->contacts()->claimEmail($contact, $email, $name);
        } catch (NotAllowed) {
            return new WP_Error('silc_email', __('Please check the email address.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400, 'field' => 'email']);
        }
        $device = $this->plugin->visitorSession()->device() ?? $device;
        $fresh = $this->plugin->core()->conversations()->findByPublicId($conversation->publicId) ?? $conversation;
        /**
         * The visitor left their email in this chat (the email card). The address is on the contact by now.
         *
         * @param Conversation $fresh
         * @param Device $device
         */
        do_action('silc_visitor_email_given', $fresh, $device);

        return $this->ok(apply_filters('silc_visitor_email_view', ['contact' => $this->contactView($device)], $device, $email));
    }

    /**
     * The visitor's phone number, given or changed in this chat (the pre-chat answer goes with the first message), and
     * with `callback: true` a call-back request (`when`: a good time, in their words). The number is kept on their
     * contact only when this browser may change it (Phones::fromVisitor); a call-back always reaches the team.
     */
    public function phone(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $conversation = $this->conversation($request);
        if ($conversation instanceof WP_Error) {
            return $conversation;
        }
        $body = $this->body($request);
        $phone = $this->phoneFrom($body);
        if ($phone === null) {
            return new WP_Error('silc_phone', __('Please check the phone number.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400, 'field' => 'phone']);
        }
        if ($phone instanceof WP_Error) {
            return $phone;
        }
        $callback = ! empty($body['callback']);
        if ($callback && ! $this->plugin->settings()->bool('phone.callback')) {
            return new WP_Error('silc_callback_off', __('Call backs are not offered here.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400]);
        }
        $device = $this->plugin->visitorSession()->device();
        if ($device === null || ! $this->allowDevice($device)) {
            return $this->tooMany();
        }
        $contact = $this->plugin->visitorSession()->contact($device);
        $device = $this->plugin->visitorSession()->device() ?? $device;
        $phones = $this->plugin->phones();
        $current = $phones->mine($device, (int) $contact->id) ? $phones->of((int) $contact->id) : null;
        if ($current !== $phone) {
            $phones->fromVisitor($contact, $device, $conversation, $phone);
        }
        if ($callback) {
            $phones->requestCallback($conversation, $phone, isset($body['when']) && is_string($body['when']) ? $body['when'] : '');
        }
        $fresh = $this->plugin->core()->conversations()->findByPublicId($conversation->publicId) ?? $conversation;

        return $this->ok(['contact' => $this->contactView($device), 'conversation' => $this->conversationView($fresh)]);
    }

    /**
     * The phone number in a request body (`phone`, read in `phone_country` when it has no country code), as E.164;
     * null when there is none, an error when it isn't a phone number.
     *
     * @param array<string, mixed> $body
     */
    private function phoneFrom(array $body): string|WP_Error|null
    {
        $raw = isset($body['phone']) && is_string($body['phone']) ? trim($body['phone']) : '';
        if ($raw === '') {
            return null;
        }
        $country = isset($body['phone_country']) && is_string($body['phone_country']) ? $body['phone_country'] : '';
        $phone = Phone::normalize($raw, $country !== '' ? $country : Phone::siteCountry());

        return $phone ?? new WP_Error('silc_phone', __('Please check the phone number.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400, 'field' => 'phone']);
    }

    public function download(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id = (int) $request->get_param('id');
        $attachments = $this->plugin->attachments();
        $signed = $attachments->verify($id, (int) $request->get_param('exp'), (string) $request->get_param('sig'));
        if (! $signed && ! current_user_can(Capabilities::ANSWER)) {
            return new WP_Error('silc_not_found', __('Not found.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 404]);
        }
        $row = $attachments->find($id);
        if ($row === null || (int) $row['quarantined'] === 1 || ! is_file($attachments->path($row))) {
            return new WP_Error('silc_not_found', __('Not found.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 404]);
        }
        // Without a signed link a file follows its conversation's access rule (decision 9; QA LC-QA-6): an operator
        // can't read files of a colleague's chat by guessing the (sequential) id.
        if (! $signed) {
            try {
                $conversation = $this->plugin->core()->conversations()->get((int) $row['conversation_id']);
            } catch (Throwable) {
                $conversation = null;
            }
            if ($conversation === null || ! Access::canSee(get_current_user_id(), $conversation)) {
                return new WP_Error('silc_not_found', __('Not found.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 404]);
            }
        }
        $mime = (string) $row['mime'];
        $inline = in_array($mime, ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'application/pdf'], true);

        return new WP_REST_Response(new FileBody($attachments->path($row), $mime, (string) $row['filename'], $inline));
    }

    // ---- helpers ---------------------------------------------------------------------------------------------------

    /** The conversation in the URL, if this device may see it. */
    private function conversation(WP_REST_Request $request): Conversation|WP_Error
    {
        $notFound = new WP_Error('silc_not_found', __('This conversation was not found.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 404]);
        $device = $this->plugin->visitorSession()->device();
        if ($device === null) {
            return $notFound;
        }
        $conversation = $this->plugin->core()->conversations()->findByPublicId(strtoupper((string) $request->get_param('id')));
        if ($conversation === null || ! $this->plugin->core()->access()->canSee($device, $conversation)) {
            return $notFound;
        }
        if (! apply_filters('silc_visitor_may_open', true, $conversation)) {
            return $notFound;
        }

        return $conversation;
    }

    /**
     * The device's conversations on this website only.
     *
     * @return list<array<string, mixed>>
     */
    protected function visible(Device $device): array
    {
        $core = $this->plugin->core();
        $list = $core->access()->visibleConversations($device, WpConversationStore::onSite($this->plugin->db(), Plugin::siteId()), 20);

        return array_map(fn (Conversation $c): array => $this->conversationView($c, true), $list);
    }

    /** @return array<string, mixed> */
    private function conversationView(Conversation $c, bool $withPreview = false): array
    {
        $data = $this->plugin->conversationData();
        $extra = $data->extra((int) $c->id);
        $extra['unread'] = $data->unreadForVisitor((int) $c->id, $c->contactLastReadSeq);
        if ($withPreview) {
            $extra['preview'] = $data->preview((int) $c->id);
        }
        $extra['offerPerson'] = $c->handler === Handler::Ai && $this->plugin->ai()->offerPerson($c);
        $extra['replyLater'] = (new ReplyLater($this->plugin->db()))->is($c);
        // a call back the visitor asked for (and nobody has marked done yet): the widget says so
        $extra['callback'] = ! empty($extra['callback_at']) ? ['when' => $extra['callback_when'] ?? null, 'phone' => $extra['callback_phone'] ?? null] : null;
        if ($c->status === \Silc\Vendor\SalesIgniter\ConversationCore\Domain\Status::Resolved && $this->plugin->settings()->bool('csat.enabled')) {
            $extra['rating'] = $this->plugin->followups()->ratingOf((int) $c->id)['rating'];
            $recent = $c->resolvedAt === null || $c->resolvedAt >= $this->plugin->clock()->now()->modify('-7 days');
            $extra['canRate'] = $recent && (int) $this->plugin->db()->var(
                'SELECT COUNT(*) FROM ' . $this->plugin->db()->table('messages') . " WHERE conversation_id = %d AND audience = 'public' AND author IN ('operator','ai')",
                (int) $c->id
            ) > 0;
        }
        if ($c->assigneeId !== null && $c->handler === Handler::Human) {
            $name = $this->plugin->operators()->name($c->assigneeId);
            $extra['agent'] = ['name' => $name, 'initials' => Present::initials($name)];
        }

        return Present::conversationForVisitor($c, $extra);
    }

    /** @return list<array<string, mixed>> */
    private function messageViews(Conversation $c, int $afterSeq): array
    {
        $files = $this->plugin->attachments()->byMessage((int) $c->id);

        return array_map(
            static fn (Message $m): array => Present::messageForVisitor($m, $files[(int) $m->id] ?? []),
            $this->plugin->core()->conversations()->messages($c, $afterSeq, 200, true)
        );
    }

    /** @return array<string, mixed>|null */
    protected function contactView(Device $device): ?array
    {
        if ($device->contactId === null) {
            return null;
        }
        $core = $this->plugin->core();
        $contact = $core->contacts()->find($device->contactId);
        if ($contact === null) {
            return null;
        }
        // 2.0.6: a browser that only typed an address on a record someone else proved (staff merged them, or older
        // records) is told nothing about that record
        if (! $core->access()->provedFor($device, (int) $contact->id) && ! $core->contacts()->holdsNoProof((int) $contact->id)) {
            return ['name' => null, 'email' => null, 'emailVerified' => false, 'phone' => null];
        }
        $phone = $this->plugin->phones()->of((int) $contact->id);

        return [
            'name' => $contact->name,
            'email' => $contact->primaryEmail,
            'emailVerified' => $contact->hasVerifiedEmail(),
            // only a number in international form: an operator's free-form note isn't shown back
            'phone' => Phone::isE164($phone) ? $phone : null,
        ];
    }

    private function blocked(Conversation $c): bool
    {
        if ($c->contactId === null) {
            return false;
        }
        try {
            return $this->plugin->core()->contacts()->get($c->contactId)->isBlocked();
        } catch (Throwable $e) {
            DbRead::caught('VisitorController::blocked', $e);

            return false;
        }
    }

    /** @param list<int> $ids */
    private function fileNames(array $ids, int $conversationId): string
    {
        $names = [];
        foreach ($ids as $id) {
            $row = $this->plugin->attachments()->find($id);
            if ($row !== null && (int) $row['conversation_id'] === $conversationId) {
                $names[] = (string) $row['filename'];
            }
        }

        return $names !== [] ? implode(', ', $names) : __('(file)', 'sales-igniter-live-chat-ai-chatbot-lite');
    }

    private function text(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }
        $text = trim(wp_check_invalid_utf8(str_replace("\r\n", "\n", $value)));

        return mb_substr($text, 0, self::MAX_TEXT);
    }

    /** New browsers and chats per network address and hour, counted per website. */
    protected function allowIp(): bool
    {
        $site = Plugin::siteId();

        return $this->plugin->rateLimiter()->allow('ip:' . ($site === \SalesIgniter\LiveChat\Website::HOME ? '' : 's' . $site . ':') . RateLimiter::ipHash(), $this->plugin->settings()->int('privacy.rate_ip_hour'), HOUR_IN_SECONDS);
    }

    private function allowDevice(Device $device): bool
    {
        return $this->plugin->rateLimiter()->allow('device:' . (int) $device->id, $this->plugin->settings()->int('privacy.rate_visitor_10min'), 600);
    }

    protected function tooMany(): WP_Error
    {
        return new WP_Error('silc_rate', __('Too many messages in a short time. Please wait a moment.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 429]);
    }
}
