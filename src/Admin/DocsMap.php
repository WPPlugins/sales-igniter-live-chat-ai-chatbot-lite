<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Admin;

/**
 * The "Docs" links of the settings screens. `src/Model/docs-map.json` gives each screen its page on
 * salesigniterchat.com; a screen that is not in the map has no page and gets no link. The app only
 * prints the address: the page opens in a new tab and nothing is fetched from inside the admin.
 */
final class DocsMap
{
    /** @return array{links: array<string, string>, label: string, named: string} */
    public static function bootData(): array
    {
        return [
            'links' => self::links(),
            'label' => __('Docs', 'sales-igniter-live-chat-ai-chatbot-lite'),
            /* translators: %s: the name of a settings screen */
            'named' => __('Docs for %s (opens in a new tab)', 'sales-igniter-live-chat-ai-chatbot-lite'),
        ];
    }

    /** @return array<string, string> screen => address */
    public static function links(): array
    {
        $map = json_decode((string) file_get_contents(dirname(__DIR__) . '/Model/docs-map.json'), true);
        $links = [];
        foreach ((array) ($map['tabs'] ?? []) as $key => $address) {
            if (is_string($address) && str_starts_with($address, 'https://')) {
                $links[(string) $key] = esc_url_raw($address);
            }
        }

        return (array) apply_filters('silc_docs_links', $links);
    }
}
