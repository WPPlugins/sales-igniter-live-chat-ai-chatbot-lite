<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Ai\Knowledge;

/** Who the knowledge index says it is when it reads this site's own pages. */
final class BotAgent
{
    public const PAGE = 'https://salesigniterchat.com/bot/';

    /** One version for every page it reads. */
    public const VERSION = '1.2';

    /**
     * "SalesIgniterChatBot/1.2 (+https://salesigniterchat.com/bot/; https://shop.example)": the bot page, then this
     * site's home address, as WordPress's own user agent names it, so a website's owner can see who reads it and ask
     * them first (the bot page has our removal contact too). Filter: `silc_kb_user_agent`.
     */
    public static function userAgent(): string
    {
        return (string) apply_filters('silc_kb_user_agent', 'SalesIgniterChatBot/' . self::VERSION . ' (+' . self::PAGE . '; ' . home_url('/') . ')');
    }
}
