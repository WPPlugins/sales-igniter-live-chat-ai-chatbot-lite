<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat;

use SalesIgniter\LiveChat\Ai\WpHttpStreamer;
use SalesIgniter\LiveChat\Contacts\Duplicates;
use SalesIgniter\LiveChat\Data\Db;
use SalesIgniter\LiveChat\Data\WpContactStore;
use SalesIgniter\LiveChat\Data\WpConversationStore;
use SalesIgniter\LiveChat\Data\WpLock;
use SalesIgniter\LiveChat\Data\WpSecretProvider;
use SalesIgniter\LiveChat\Data\WpTransactionRunner;
use SalesIgniter\LiveChat\Support\WpLogger;
use Silc\Vendor\SalesIgniter\ConversationCore\ChatCore;
use Silc\Vendor\SalesIgniter\ConversationCore\ChatPorts;

/** Builds the conversation core on the WordPress adapters (CORE-SPEC §3). `silc_core` may hand a larger one. */
final class CoreFactory
{
    public static function create(Plugin $plugin): ChatCore
    {
        $core = apply_filters('silc_core', null, $plugin);
        if (! $core instanceof ChatCore) {
            $db = $plugin->db();
            $core = ChatCore::create(new ChatPorts(
                conversations: new WpConversationStore($db),
                contacts: new WpContactStore($db),
                transactions: new WpTransactionRunner($db),
                lock: new WpLock($db),
                secrets: new WpSecretProvider(),
                clock: $plugin->clock(),
                realtime: $plugin->outbox(),
                logger: new WpLogger(),
                http: new WpHttpStreamer(),
            ), $plugin->settings()->coreConfig());
        }
        // 2.0.6: records the core joins on its own go into the audit log and the contact's notes
        Duplicates::attach($plugin, $core);

        return $core;
    }

    /** A store on the plugin's connection, for the plugin's own reads (inbox lists use their own queries). */
    public static function conversationStore(Db $db): WpConversationStore
    {
        return new WpConversationStore($db);
    }
}
