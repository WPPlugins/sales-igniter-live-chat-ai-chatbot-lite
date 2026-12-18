<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Rest;

use SalesIgniter\LiveChat\Capabilities;
use SalesIgniter\LiveChat\Privacy\AuditLog;
use WP_REST_Request;
use WP_REST_Server;

/** `GET /audit`: the audit log, newest first (PLAN §10 Operators; QA LC-QA-26). */
final class AuditController extends Controller
{
    public function register(): void
    {
        register_rest_route(self::REST_NAMESPACE, '/audit', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => fn (WP_REST_Request $r) => $this->ok((new AuditLog($this->plugin))->read((int) ($r->get_param('limit') ?? 50), (int) ($r->get_param('before') ?? 0))),
            'permission_callback' => [$this, 'canManageSettings'],
        ]);
    }
}
