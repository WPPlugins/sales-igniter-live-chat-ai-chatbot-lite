<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Rest;

use SalesIgniter\LiveChat\Ai\Tryout;
use SalesIgniter\LiveChat\Capabilities;
use SalesIgniter\LiveChat\Chat\Present;
use SalesIgniter\LiveChat\Data\Db;
use WP_Error;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Settings → AI agent and Knowledge (PLAN §10 "Settings": `/ai-agents/{id}/test`, `/kb/reindex`, `/kb/status`):
 * the agent's state and the month's usage, "Try it", which sources the AI reads, each post's index state with
 * "allow" for stale pages, and "Re-index now". Administrators only (`silc_manage_settings`).
 */
final class AiController extends Controller
{
    public function register(): void
    {
        register_rest_route(self::REST_NAMESPACE, '/ai/status', ['methods' => WP_REST_Server::READABLE, 'callback' => [$this, 'status'], 'permission_callback' => [$this, 'canManageSettings']]);
        register_rest_route(self::REST_NAMESPACE, '/ai/try', ['methods' => WP_REST_Server::CREATABLE, 'callback' => [$this, 'try'], 'permission_callback' => [$this, 'canManageSettings']]);
        // `?` docs search in the inbox's reply box: every operator (QA LC-QA-13)
        register_rest_route(self::REST_NAMESPACE, '/kb/search', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => fn (WP_REST_Request $request) => $this->ok(['results' => $this->docsSearch($request)]),
            'permission_callback' => [$this, 'canAnswer'],
        ]);
        register_rest_route(self::REST_NAMESPACE, '/kb/status', ['methods' => WP_REST_Server::READABLE, 'callback' => fn () => $this->ok($this->plugin->ai()->indexer()->status()), 'permission_callback' => [$this, 'canManageSettings']]);
        register_rest_route(self::REST_NAMESPACE, '/kb/reindex', ['methods' => WP_REST_Server::CREATABLE, 'callback' => [$this, 'reindex'], 'permission_callback' => [$this, 'canManageSettings']]);
        register_rest_route(self::REST_NAMESPACE, '/kb/own', [
            ['methods' => WP_REST_Server::READABLE, 'callback' => [$this, 'ownContent'], 'permission_callback' => [$this, 'canManageSettings']],
            ['methods' => 'PUT, PATCH', 'callback' => [$this, 'saveOwnContent'], 'permission_callback' => [$this, 'canManageSettings']],
        ]);
        register_rest_route(self::REST_NAMESPACE, '/kb/posts/(?P<post>\d+)', ['methods' => WP_REST_Server::CREATABLE, 'callback' => [$this, 'markPost'], 'permission_callback' => [$this, 'canManageSettings']]);
    }

    /**
     * `?words` in the reply box: the chat's website's set (`site`), its own pages first, others with their letters.
     *
     * @return list<array<string, mixed>>
     */
    private function docsSearch(WP_REST_Request $request): array
    {
        $ai = $this->plugin->ai();
        $site = $request->get_param('site') !== null ? $this->plugin->websiteById((int) $request->get_param('site')) : null;
        if ($site === null) {
            return $ai->retriever()->docs(mb_substr((string) $request['q'], 0, 200));
        }

        return $ai->retriever()->docs(mb_substr((string) $request['q'], 0, 200), 8, $ai->selection()->docIds($site), $site->id);
    }

    public function status(): WP_REST_Response
    {
        $ai = $this->plugin->ai();
        $models = $ai->models();

        return $this->ok((array) apply_filters('silc_ai_status', [
            'blocker' => $ai->blocker(),
            'models' => [
                'answer' => ['id' => $models->answerId(), 'ready' => $models->ready($models->answerId())],
                'fallback' => $models->fallbackId() !== '' ? ['id' => $models->fallbackId(), 'ready' => $models->ready($models->fallbackId())] : null,
            ],
            'usage' => $ai->usage()->summary(),
            'knowledge' => $ai->indexer()->status(),
        ]));
    }

    public function try(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $body = $this->body($request);
        $question = isset($body['question']) && is_string($body['question']) ? trim(mb_substr($body['question'], 0, 1000)) : '';
        if ($question === '') {
            return new WP_Error('silc_empty', __('Write a question to try.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400]);
        }
        if (! $this->plugin->rateLimiter()->allow('aitry:u:' . get_current_user_id(), 30, 600)) {
            return new WP_Error('silc_rate', __('Too many tries in a short time. Please wait a moment.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 429]);
        }
        $page = isset($body['page']) && is_string($body['page']) && $body['page'] !== '' ? esc_url_raw($body['page']) : null;
        $site = isset($body['site']) && (int) $body['site'] > 0 ? (int) $body['site'] : null; // "Visitor on"
        $result = (new Tryout($this->plugin))->run($question, $page, null, 'test', $site);
        if (isset($result['error']) && ! isset($result['answer'])) {
            return new WP_Error('silc_ai', (string) $result['error'], ['status' => 409]);
        }
        unset($result['raw']);

        return $this->ok($result);
    }

    public function reindex(): WP_REST_Response
    {
        $indexer = $this->plugin->ai()->indexer();
        $indexer->start();
        $indexer->work(10, 8); // a first batch now, the rest in the background

        return $this->ok($indexer->status());
    }

    /** What the AI reads of this site, by post type: all of a type, the chosen ones, or none. */
    public function ownContent(): WP_REST_Response
    {
        $sources = $this->plugin->ai()->sources();
        $config = $sources->config();
        $types = [];
        foreach ($sources->candidates() as $type => $label) {
            $types[] = ['type' => $type, 'label' => $label, 'mode' => $config['types'][$type] ?? 'none'];
        }

        return $this->ok(['types' => $types, 'skip' => $config['skip']]);
    }

    /** Body: `types`, post type => all, chosen or none. The index follows in the background. */
    public function saveOwnContent(WP_REST_Request $request): WP_REST_Response
    {
        $sources = $this->plugin->ai()->sources();
        $types = $sources->config()['types'];
        $wanted = $this->body($request)['types'] ?? [];
        foreach (is_array($wanted) ? $wanted : [] as $type => $mode) {
            if (array_key_exists((string) $type, $types) && in_array($mode, ['all', 'chosen', 'none'], true)) {
                $types[(string) $type] = (string) $mode;
            }
        }
        $sources->save(['types' => $types]);
        $this->plugin->ai()->indexer()->start();

        return $this->ownContent();
    }

    /** Body: any of chosen, skip, allow_stale (booleans). The post is re-indexed at once. */
    public function markPost(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id = (int) $request->get_param('post');
        $post = get_post($id);
        if (! $post instanceof WP_Post || ! array_key_exists($post->post_type, $this->plugin->ai()->sources()->candidates())) {
            return new WP_Error('silc_not_found', __('This page was not found.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 404]);
        }
        $body = $this->body($request);
        $sources = $this->plugin->ai()->sources();
        foreach (['chosen' => 'chosen', 'skip' => 'skip', 'allow_stale' => 'allow_stale'] as $key => $list) {
            if (array_key_exists($key, $body)) {
                $sources->mark($id, $list, (bool) $body[$key]);
            }
        }
        $result = $this->plugin->ai()->indexer()->indexPost($id);
        $this->plugin->db()->insert('audit', [
            'user_id' => get_current_user_id(),
            'action' => 'kb.source',
            'object' => 'post',
            'object_id' => $id,
            'data' => Db::json(array_intersect_key($body, array_flip(['chosen', 'skip', 'allow_stale']))),
            'created_at' => Db::dt($this->plugin->clock()->now()),
        ]);

        return $this->ok(['post' => $id, 'sections' => $result['chunks'], 'excluded' => $result['excluded']]);
    }
}
