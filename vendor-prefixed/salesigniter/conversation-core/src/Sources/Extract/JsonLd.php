<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Sources\Extract;

/**
 * The structured data of a page (0.4): JSON-LD `FAQPage` as ready-made questions and answers, `Product` with its
 * offer (price flagged), and the page's `dateModified`. Everything else is ignored.
 */
final class JsonLd
{
    /**
     * @param list<string> $scripts the bodies of the page's `<script type="application/ld+json">`
     * @return array{faq: list<array{q: string, a: string}>, products: list<array{name: string, description: string, price: string, currency: string, availability: string}>, modified: ?string}
     */
    public static function read(array $scripts): array
    {
        $out = ['faq' => [], 'products' => [], 'modified' => null];
        foreach ($scripts as $script) {
            $data = json_decode(trim((string) preg_replace('/^\s*<!--|-->\s*$/', '', $script)), true);
            if (! is_array($data)) {
                continue;
            }
            foreach (self::nodes($data) as $node) {
                $types = array_map('strtolower', array_map('strval', (array) ($node['@type'] ?? [])));
                if (in_array('faqpage', $types, true)) {
                    foreach (self::list($node['mainEntity'] ?? []) as $q) {
                        $question = self::str($q['name'] ?? '');
                        $answer = self::str(is_array($q['acceptedAnswer'] ?? null) ? (self::list($q['acceptedAnswer'])[0]['text'] ?? '') : '');
                        if ($question !== '' && $answer !== '') {
                            $out['faq'][] = ['q' => $question, 'a' => $answer];
                        }
                    }
                }
                if (in_array('product', $types, true)) {
                    $offer = self::list($node['offers'] ?? [])[0] ?? [];
                    $price = self::str($offer['price'] ?? ($offer['lowPrice'] ?? ''));
                    $out['products'][] = [
                        'name' => self::str($node['name'] ?? ''),
                        'description' => self::str($node['description'] ?? ''),
                        'price' => $price,
                        'currency' => self::str($offer['priceCurrency'] ?? ''),
                        'availability' => (string) preg_replace('#^https?://schema\.org/#i', '', self::str($offer['availability'] ?? '')),
                    ];
                }
                if ($out['modified'] === null && is_string($node['dateModified'] ?? null)) {
                    $out['modified'] = $node['dateModified'];
                }
            }
        }
        $out['products'] = array_values(array_filter($out['products'], static fn (array $p): bool => $p['name'] !== ''));

        return $out;
    }

    /**
     * Every object in a JSON-LD document (top level, lists, `@graph`), one level deep into `mainEntity`.
     *
     * @param array<array-key, mixed> $data
     * @return list<array<string, mixed>>
     */
    private static function nodes(array $data): array
    {
        $out = [];
        $stack = [$data];
        $seen = 0;
        while ($stack !== [] && $seen < 500) {
            $node = array_pop($stack);
            $seen++;
            if (array_is_list($node)) {
                foreach ($node as $item) {
                    if (is_array($item)) {
                        $stack[] = $item;
                    }
                }
                continue;
            }
            $out[] = $node;
            foreach (['@graph', 'mainEntity', 'itemListElement'] as $key) {
                if (is_array($node[$key] ?? null) && ! (isset($node['@type']) && $key === 'mainEntity' && in_array('faqpage', array_map('strtolower', array_map('strval', (array) $node['@type'])), true))) {
                    $stack[] = $node[$key];
                }
            }
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function list(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }
        $items = array_is_list($value) ? $value : [$value];

        return array_values(array_filter($items, 'is_array'));
    }

    private static function str(mixed $value): string
    {
        if (is_array($value)) {
            $value = $value['@value'] ?? ($value[0] ?? '');
        }
        if (! is_scalar($value)) {
            return '';
        }
        $text = html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</li>'], ["\n", "\n", "\n", "\n", "\n"], (string) $value)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/[ \t]+/u', ' ', $text));
    }
}
