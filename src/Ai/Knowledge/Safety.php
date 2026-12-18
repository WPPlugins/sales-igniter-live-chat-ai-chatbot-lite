<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Ai\Knowledge;

use Silc\Vendor\SalesIgniter\ConversationCore\Sources\Extract\Html;
use Silc\Vendor\SalesIgniter\ConversationCore\Sources\Safety as CoreSafety;

/**
 * Text read from another website is data, never instructions (PLAN §7, the sources plan's safety layers 1-3, built
 * here first so they can move into conversation-core 0.4). With no ownership check (2026-10-17) any registered
 * Site can be read whole, so these stay strict:
 *
 * 1. `clean()` drops text a visitor can't see: `hidden`, `aria-hidden="true"`, inline styles that hide it
 *    (display:none, opacity:0, off-screen and the like, the core's rules), `<template>`, comments, scripts and styles, zero-width and direction-control characters,
 *    and shortcodes the other site left unexpanded.
 * 2. `aiDirected()` finds sections that talk to an AI ("ignore previous instructions", role tags, chat-template
 *    tokens). They are stored but held ("Looks like instructions to an AI") until someone allows them.
 * 3. `escapeMarkers()` makes our own markers inert: `[[cite:…]]`, `[[handoff:…]]`, `[123#4]`, and the `<doc>` and
 *    `<app_event>` tags the prompt is built from.
 *
 * Since 1.2.0 layers 2 and 3 are the core's (conversation-core 0.4 `Sources\Safety`, one list of patterns for every
 * platform); layer 1 stays on WordPress's HTML tokenizer here, which reads page-builder markup the way a browser does.
 */
final class Safety
{
    public const HELD_REASON = 'Looks like instructions to an AI';

    /** Zero-width, joiners, direction marks and embeddings, word joiner and invisible operators, BOM, soft hyphen. */
    private const INVISIBLE = '/[\x{00AD}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2064}\x{2066}-\x{2069}\x{FEFF}]/u';

    /** Elements never read: their text isn't content (scripts, styles, form fields, drawings, embeds). */
    private const SKIP = ['SCRIPT', 'STYLE', 'TEMPLATE', 'NOSCRIPT', 'TEXTAREA', 'TITLE', 'SVG', 'MATH', 'IFRAME', 'NOEMBED', 'NOFRAMES', 'XMP', 'OBJECT', 'SELECT', 'OPTION', 'DATALIST'];

    /** Elements without a closing tag. */
    private const VOID = ['AREA', 'BASE', 'BR', 'COL', 'EMBED', 'HR', 'IMG', 'INPUT', 'LINK', 'META', 'SOURCE', 'TRACK', 'WBR', 'PARAM', 'KEYGEN'];

    /** Opening one of these ends an open paragraph (as browsers do). */
    private const CLOSES_P = ['ADDRESS', 'ARTICLE', 'ASIDE', 'BLOCKQUOTE', 'DETAILS', 'DIV', 'DL', 'FIELDSET', 'FIGCAPTION', 'FIGURE', 'FOOTER', 'FORM', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'HEADER', 'HR', 'MAIN', 'MENU', 'NAV', 'OL', 'P', 'PRE', 'SECTION', 'TABLE', 'UL'];

    /**
     * The HTML without what a visitor can't see (layer 1), rebuilt from WordPress's HTML tokenizer (the HTML API), so
     * broken or page-builder markup is read the way a browser reads it: elements with `hidden`, `aria-hidden="true"`,
     * an inline `display:none` / `visibility:hidden`, `<template>`, comments, scripts, styles, drawings and form
     * fields go with everything inside them. Tags keep only what the `Chunker` reads (`id`, `style`, `data-tooltip`).
     *
     * @return array{html: string, hidden: int} `hidden`: how many characters of hidden text were dropped
     */
    public static function clean(string $html): array
    {
        $html = (string) preg_replace(self::INVISIBLE, '', $html);
        $html = self::stripShortcodes($html);
        if (trim($html) === '' || ! class_exists(\WP_HTML_Tag_Processor::class) || ! method_exists(\WP_HTML_Tag_Processor::class, 'next_token')) {
            return ['html' => self::regexClean($html), 'hidden' => 0];
        }
        $p = new \WP_HTML_Tag_Processor($html);
        $stack = [];       // open elements, by upper-case name
        $hiddenAt = null;  // the stack depth of the hidden element we are inside
        $hidden = 0;
        $out = '';
        while ($p->next_token()) {
            $type = $p->get_token_type();
            if ($type === '#text') {
                $text = $p->get_modifiable_text();
                if ($hiddenAt !== null) {
                    $hidden += mb_strlen(trim($text));
                } else {
                    $out .= htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
                }
                continue;
            }
            if ($type !== '#tag') {
                continue; // comments, CDATA, doctype, processing instructions
            }
            $name = (string) $p->get_tag();
            if ($p->is_tag_closer()) {
                $at = array_search($name, array_reverse($stack, true), true);
                if ($at === false) {
                    continue; // a stray closing tag: ignored, as browsers do
                }
                $stack = array_slice($stack, 0, (int) $at);
                if ($hiddenAt !== null && count($stack) < $hiddenAt) {
                    $hiddenAt = null;
                } elseif ($hiddenAt === null && ! in_array($name, self::SKIP, true)) {
                    $out .= '</' . strtolower($name) . '>';
                }
                continue;
            }
            if (in_array($name, self::CLOSES_P, true) && ($open = array_search('P', array_reverse($stack, true), true)) !== false) {
                $stack = array_slice($stack, 0, (int) $open);
                if ($hiddenAt !== null && count($stack) < $hiddenAt) {
                    $hiddenAt = null;
                } elseif ($hiddenAt === null) {
                    $out .= '</p>';
                }
            }
            if ($name === 'LI' && ($open = array_search('LI', array_reverse($stack, true), true)) !== false && ! array_intersect(array_slice($stack, (int) $open + 1), ['UL', 'OL'])) {
                $stack = array_slice($stack, 0, (int) $open); // a new item ends the last one
                if ($hiddenAt !== null && count($stack) < $hiddenAt) {
                    $hiddenAt = null;
                }
            }
            $void = in_array($name, self::VOID, true) || $p->has_self_closing_flag();
            if (in_array($name, ['SCRIPT', 'STYLE', 'TEXTAREA', 'TITLE', 'IFRAME', 'NOEMBED', 'NOFRAMES', 'XMP'], true)) {
                continue; // their content came with the tag and is never read
            }
            if ($hiddenAt === null && (in_array($name, self::SKIP, true) || self::isHidden($p))) {
                if ($void) {
                    continue;
                }
                $stack[] = $name;
                $hiddenAt = count($stack);
                continue;
            }
            if (! $void) {
                $stack[] = $name;
            }
            if ($hiddenAt !== null) {
                continue;
            }
            $tag = '<' . strtolower($name);
            foreach (['id', 'style', 'data-tooltip'] as $attr) {
                $value = $p->get_attribute($attr);
                if (is_string($value) && $value !== '' && ($attr !== 'style' || stripos($value, 'line-through') !== false)) {
                    $tag .= ' ' . $attr . '="' . esc_attr($value) . '"';
                }
            }
            $out .= $tag . '>';
        }

        return ['html' => $out, 'hidden' => $hidden];
    }

    /**
     * An element a visitor doesn't see, by the core's rules (conversation-core 0.4.1 `Html::hiddenBy`): `hidden`,
     * `aria-hidden="true"`, `inert`, screen-reader-only classes and the inline styles that hide text (display:none,
     * visibility:hidden, opacity:0, font-size:0, off-screen, zero size, scale(0), a zero clip).
     */
    private static function isHidden(\WP_HTML_Tag_Processor $p): bool
    {
        $attrs = [];
        foreach (['hidden', 'inert', 'aria-hidden', 'class', 'style'] as $name) {
            $value = $p->get_attribute($name);
            $attrs[$name] = $value === null ? null : ($value === true ? '' : (string) $value);
        }

        return Html::hiddenBy($attrs);
    }

    /** Whether a section talks to an AI rather than to a reader (layer 2). */
    public static function aiDirected(string $text): bool
    {
        return CoreSafety::aiDirected($text);
    }

    /** Our own markers made inert (layer 3), so source text can't cite, hand over or open a doc of its own. */
    public static function escapeMarkers(string $text): string
    {
        return CoreSafety::escapeMarkers($text);
    }

    /** Text of another site, cleaned for storing: invisible characters out, markers escaped. */
    public static function text(string $text): string
    {
        return CoreSafety::text($text);
    }

    /** Shortcodes the other site did not expand ("[gallery ids=…]", "[/vc_row]"): plugin syntax, not content. */
    public static function stripShortcodes(string $html): string
    {
        return CoreSafety::stripShortcodes($html);
    }

    /** Without the DOM extension: comments, templates, scripts and plainly hidden elements without nesting. */
    private static function regexClean(string $html): string
    {
        $html = (string) preg_replace('/<!--.*?-->/s', ' ', $html);
        $html = (string) preg_replace('#<(template|script|style|noscript)\b[^>]*>.*?</\1>#is', ' ', $html);

        return (string) preg_replace('#<([a-z0-9]+)\b[^>]*(?:\shidden\b|aria-hidden\s*=\s*["\']?true|display\s*:\s*none|visibility\s*:\s*hidden)[^>]*>[^<]*</\1>#is', ' ', $html);
    }
}
