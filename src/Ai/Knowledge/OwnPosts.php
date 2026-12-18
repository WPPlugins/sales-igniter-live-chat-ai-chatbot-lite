<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Ai\Knowledge;

use SalesIgniter\LiveChat\Plugin;
use SalesIgniter\LiveChat\Website;
use WP_Post;

/** The AI reads this site's own public content, by post type (`Sources`). */
final class OwnPosts implements Selection
{
    /** @var list<int>|null */
    private ?array $docs = null;

    public function __construct(private readonly Plugin $plugin, private readonly Sources $sources)
    {
    }

    public function wantsPost(WP_Post $post): bool
    {
        return $this->sources->wants($post);
    }

    public function localPostIds(): array
    {
        return $this->sources->postIds();
    }

    public function forgetResolved(): void
    {
        $this->docs = null;
    }

    public function docIds(Website $site): array
    {
        if ($this->docs === null) {
            $db = $this->plugin->db();
            $this->docs = array_map('intval', $db->col('SELECT id FROM ' . $db->table('kb_docs') . " WHERE site_id = %d AND kind = 'post'", Website::HOME));
        }

        return $this->docs;
    }
}
