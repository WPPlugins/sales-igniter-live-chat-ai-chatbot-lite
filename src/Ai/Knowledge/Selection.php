<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Ai\Knowledge;

use SalesIgniter\LiveChat\Website;
use WP_Post;

/** What the AI reads: which of this site's posts go in the index, and which docs an answer may search. */
interface Selection
{
    /** Whether this post belongs in the index (freshness is decided separately). */
    public function wantsPost(WP_Post $post): bool;

    /** @return list<int> every post of this site the index should hold */
    public function localPostIds(): array;

    /** Forgets anything worked out earlier in this request (the settings or the posts changed). */
    public function forgetResolved(): void;

    /**
     * The docs an answer on this website may use.
     *
     * @return list<int>
     */
    public function docIds(Website $site): array;
}
