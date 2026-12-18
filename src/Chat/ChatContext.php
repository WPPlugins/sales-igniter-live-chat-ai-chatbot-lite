<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Chat;

/** What is known when a chat starts: the page, whether the visitor is logged in, their language, what they wrote, office hours. */
class ChatContext
{
    public function __construct(
        public readonly ?string $url = null,
        public readonly bool $loggedIn = false,
        public readonly ?string $language = null,
        public readonly string $text = '',
        public readonly bool $hoursOpen = true,
    ) {
    }

    /** A page address as a lower-case path with its query ("/pricing/?plan=pro"); a path comes back as itself. */
    public static function pathOf(string $value): string
    {
        $value = trim($value);
        if (preg_match('#^https?://#i', $value) === 1) {
            $path = (string) wp_parse_url($value, PHP_URL_PATH);
            $query = (string) wp_parse_url($value, PHP_URL_QUERY);
            $value = ($path !== '' ? $path : '/') . ($query !== '' ? '?' . $query : '');
        }

        return mb_strtolower($value);
    }
}
