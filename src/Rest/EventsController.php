<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Rest;

use SalesIgniter\LiveChat\Capabilities;
use SalesIgniter\LiveChat\Inbox\Access;
use SalesIgniter\LiveChat\Realtime\Outbox;
use Silc\Vendor\SalesIgniter\ConversationCore\Realtime\Events;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * The polling driver (PLAN §5.2): `GET /events?cursor=&scope=visitor|operator&watch[]=…[&beat=1]`. Returns the events after
 * the cursor on the channels the caller may see, and the new cursor. An idle poll (cursor already current) is
 * answered from the autoloaded cursor option without touching the events table.
 */
final class EventsController extends Controller
{
    public const MAX_WATCH = 20;

    public function register(): void
    {
        register_rest_route(self::REST_NAMESPACE, '/events', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'events'],
            'permission_callback' => [$this, 'allowed'],
        ]);
    }

    public function allowed(WP_REST_Request $request): bool|WP_Error
    {
        if ($this->scope($request) === 'operator') {
            return $this->canAnswer();
        }
        if ($request->get_header('x_silc') !== '1') {
            return new WP_Error('silc_header', __('This request is not allowed.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 403]);
        }

        return true;
    }

    public function events(WP_REST_Request $request): WP_REST_Response
    {
        // the AI step-in fires on polls too, so a minute is about a minute (one option read when nothing is due)
        $this->plugin->stepIn()->checkDue();
        $current = Outbox::cursor();
        $given = $request->get_param('cursor');
        // no cursor yet (the client's first poll): start from now
        if ($given === null || $given === '') {
            $this->beat($request);

            return $this->ok(['cursor' => $current, 'events' => []]);
        }
        $cursor = max(0, (int) $given);
        $this->beat($request);
        if ($cursor >= $current) {
            // idle poll: nothing new, answered without a query
            return $this->ok(['cursor' => $cursor, 'events' => []]);
        }
        $channels = $this->channels($request);
        $events = $this->plugin->outbox()->since($cursor, $channels, 200);
        $next = $events === [] ? $current : end($events)['id'];
        $events = array_map(static fn (array $e): array => [
            'id' => $e['id'],
            'conversation' => str_starts_with($e['channel'], 'conversation.') ? substr($e['channel'], 13) : null,
            'type' => $e['type'],
            'payload' => $e['payload'],
        ], $events);
        if ($this->scope($request) === 'visitor') {
            // a private note or an AI-only message is not the visitor's business, not even that it exists
            $events = array_values(array_filter($events, static fn (array $e): bool => ! isset($e['payload']['audience']) || $e['payload']['audience'] === 'public'));
        }
        if ($this->scope($request) === 'operator') {
            /** @var list<array{id: int, conversation: ?string, type: string, payload: array<array-key, mixed>}> $events */
            $events = (array) apply_filters('silc_operator_events', $events);
        }

        return $this->ok([
            'cursor' => count($events) >= 200 ? $next : max($next, $current),
            'events' => $events,
        ]);
    }

    /** The widget's "still here" (`beat=1`, every 30 s while a chat is open): one conditional UPDATE. */
    private function beat(WP_REST_Request $request): void
    {
        if ($this->scope($request) !== 'visitor' || $request->get_param('beat') === null) {
            return;
        }
        $device = $this->plugin->visitorSession()->device();
        if ($device !== null && (bool) apply_filters('silc_beat_counts', true, $device)) {
            $this->plugin->visitorSession()->touch($device);
        }
    }

    private function scope(WP_REST_Request $request): string
    {
        return $request->get_param('scope') === 'operator' ? 'operator' : 'visitor';
    }

    /** @return list<string> */
    private function channels(WP_REST_Request $request): array
    {
        $watch = $request->get_param('watch');
        $ids = array_slice(array_values(array_unique(array_filter(array_map(
            static fn ($id): string => is_string($id) && preg_match('/^[0-9A-Za-z]{26}$/', $id) === 1 ? strtoupper($id) : '',
            is_array($watch) ? $watch : ($watch !== null ? explode(',', (string) $watch) : [])
        )))), 0, self::MAX_WATCH);
        $core = $this->plugin->core();
        $channels = [];
        if ($this->scope($request) === 'operator') {
            $channels[] = Events::OPERATORS;
            foreach ($ids as $id) {
                $c = $core->conversations()->findByPublicId($id);
                if ($c !== null && Access::canSee(get_current_user_id(), $c)) {
                    $channels[] = Events::conversationChannel($c->publicId);
                }
            }

            return $channels;
        }
        $device = $this->plugin->visitorSession()->device();
        if ($device === null) {
            return [];
        }
        foreach ($ids as $id) {
            $c = $core->conversations()->findByPublicId($id);
            if ($c !== null && $core->access()->canSee($device, $c)) {
                $channels[] = Events::conversationChannel($c->publicId);
            }
        }

        return $channels;
    }
}
