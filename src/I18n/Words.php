<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\I18n;

/**
 * Translated words for scripts that load no WordPress i18n of their own (the visitor widget runs on every page, so it
 * gets no wp-i18n): the generated lists in this folder (`WidgetWords::all()`, built from the scripts' `__()` calls)
 * are translated here, while the page is drawn, and only the words that differ from the English go into the boot
 * data. An English site sends nothing; a cached page carries the words of its own language, like the rest of it.
 *
 * Plurals: every form of the translation, and `plurals`, the form for each number from 0 to 199 (the rules of every
 * language repeat from 200 on what 100 to 199 say), so the script picks the form without the language's rule.
 */
final class Words
{
    /** The highest number `plurals` covers, plus one. */
    public const TABLE = 200;

    /**
     * @param class-string ...$lists generated lists (`WidgetWords::class`): `DOMAIN`, and `all()`, English (context \x04
     *                              English) => translation, or an _n_noop() array. A list whose domain the site has no
     *                              translations for (an English site) isn't even read.
     * @return array{words?: array<string, string|list<string>>, plurals?: string}
     */
    public static function boot(string ...$lists): array
    {
        $words = [];
        $plural = false;
        $rule = null;
        foreach ($lists as $class) {
            if (! self::translated($class::DOMAIN)) {
                continue;
            }
            foreach ($class::all() as $key => $value) {
                $key = (string) $key;
                if (is_string($value)) {
                    if ($value !== self::english($key)) {
                        $words[$key] = $value;
                    }
                    continue;
                }
                if (! is_array($value) || ! isset($value['singular'], $value['plural'])) {
                    continue;
                }
                $rule ??= self::rule(is_string($value['domain'] ?? null) ? $value['domain'] : 'default');
                $forms = [];
                $differs = false;
                for ($form = 0, $last = (int) max(array_keys($rule['first'])); $form <= $last; $form++) {
                    $n = $rule['first'][$form] ?? 2;
                    $forms[] = $class::plural($key, $n);
                    $differs = $differs || $forms[$form] !== ($n === 1 ? $value['singular'] : $value['plural']);
                }
                if ($differs) {
                    $words[$key] = $forms;
                    $plural = true;
                }
            }
        }
        if ($words === []) {
            return [];
        }
        $out = ['words' => $words];
        if ($plural && $rule !== null) {
            $out['plurals'] = $rule['table'];
        }

        return $out;
    }

    /**
     * The words of more lists added to boot data that may already have some.
     *
     * @param array<string, mixed> $boot
     * @param class-string ...$lists
     * @return array<string, mixed>
     */
    public static function add(array $boot, string ...$lists): array
    {
        $more = self::boot(...$lists);
        if (isset($more['words'])) {
            $boot['words'] = (is_array($boot['words'] ?? null) ? $boot['words'] : []) + $more['words'];
        }
        if (isset($more['plurals']) && ! isset($boot['plurals'])) {
            $boot['plurals'] = $more['plurals'];
        }

        return $boot;
    }

    /** Whether the site has translations of a domain in this request's language (none on an English site). */
    public static function translated(string $domain): bool
    {
        return ! get_translations_for_domain($domain) instanceof \NOOP_Translations;
    }

    /** The English of a key: the part after the context. */
    private static function english(string $key): string
    {
        $at = strpos($key, "\x04");

        return $at === false ? $key : substr($key, $at + 1);
    }

    /**
     * The language's plural rule: the form of each number below TABLE as digits, and the first number of each form.
     *
     * @return array{table: string, first: array<int, int>}
     */
    private static function rule(string $domain): array
    {
        $headers = get_translations_for_domain($domain)->headers ?? [];
        $header = is_array($headers) ? (string) ($headers['Plural-Forms'] ?? '') : '';
        $forms = null;
        if (preg_match('/plural\s*=\s*([^;]+)/', $header, $m) === 1 && class_exists('Plural_Forms')) {
            try {
                $forms = new \Plural_Forms(trim($m[1]));
            } catch (\Exception $e) {
                $forms = null;
            }
        }
        $table = '';
        $first = [];
        for ($n = 0; $n < self::TABLE; $n++) {
            $form = $forms !== null ? min(9, max(0, (int) $forms->get($n))) : ($n === 1 ? 0 : 1);
            $table .= (string) $form;
            $first[$form] ??= $n;
        }

        return ['table' => $table, 'first' => $first];
    }
}
