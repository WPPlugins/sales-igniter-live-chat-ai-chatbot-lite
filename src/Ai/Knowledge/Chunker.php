<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Ai\Knowledge;

defined('ABSPATH') || exit;

/*
 * The chunker is the core's since 1.2.0 (conversation-core 0.4 `Knowledge\Chunker`, lifted from this plugin in 0.3):
 * sections at H2/H3, each with its heading and anchor, at most 1,800 characters, price cards kept whole. This name
 * stays for the plugin's code and tests.
 */
class_alias(\Silc\Vendor\SalesIgniter\ConversationCore\Knowledge\Chunker::class, Chunker::class);
