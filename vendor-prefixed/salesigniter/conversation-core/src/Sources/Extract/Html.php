<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Sources\Extract;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * HTML in and out for the extractor and the safety layer (0.4), on ext-dom (libxml's HTML parser: forgiving, no
 * network, no entities). `load()` reads any page as UTF-8; `serialize()` writes an element back as the plain HTML
 * the `Knowledge\Chunker` reads: headings, paragraphs, lists, tables, line breaks, struck-through prices and
 * tooltips, without any other attribute, and without what a visitor can't see (safety layer 1, `isHidden()`).
 */
final class Html
{
    /** Elements never read: their text isn't content. */
    public const SKIP = ['script', 'style', 'template', 'noscript', 'textarea', 'title', 'svg', 'math', 'iframe', 'noembed', 'noframes', 'xmp', 'object', 'select', 'option', 'datalist', 'canvas', 'video', 'audio', 'picture', 'map', 'head', 'meta', 'link', 'base'];

    public static function available(): bool
    {
        return class_exists(DOMDocument::class);
    }

    public static function load(string $html, string $charset = ''): ?DOMDocument
    {
        if (! self::available()) {
            return null;
        }
        $charset = strtolower(trim($charset));
        if ($charset === '' && preg_match('/<meta[^>]+charset\s*=\s*["\']?\s*([a-z0-9_-]+)/i', substr($html, 0, 4096), $m) === 1) {
            $charset = strtolower($m[1]);
        }
        if ($charset !== '' && $charset !== 'utf-8' && $charset !== 'utf8' && in_array(strtoupper($charset), array_map('strtoupper', mb_list_encodings()), true)) {
            $converted = @mb_convert_encoding($html, 'UTF-8', $charset);
            $html = is_string($converted) ? $converted : $html;
        }
        if (! mb_check_encoding($html, 'UTF-8')) {
            $html = mb_convert_encoding($html, 'UTF-8', 'UTF-8'); // invalid bytes out
        }
        $doc = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $ok = $doc->loadHTML('<?xml encoding="UTF-8"?>' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT | LIBXML_HTML_NODEFDTD | LIBXML_PARSEHUGE);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $ok ? $doc : null;
    }

    /** An element a visitor doesn't see: `hiddenBy()` on its attributes. */
    public static function isHidden(DOMElement $el): bool
    {
        $attrs = [];
        foreach (['hidden', 'inert', 'aria-hidden', 'class', 'style'] as $name) {
            $attrs[$name] = $el->hasAttribute($name) ? $el->getAttribute($name) : null;
        }

        return self::hiddenBy($attrs);
    }

    /**
     * Whether attributes hide an element from a visitor (safety layer 1; also for a platform's own HTML tokenizer, as
     * WordPress reads page-builder markup with its own): `hidden` (not "until-found"), `inert`, `aria-hidden="true"`,
     * screen-reader-only classes, and inline styles that hide it: display:none, visibility:hidden or collapse,
     * opacity:0, font-size:0, zero width and height, off-screen positions (-1000px and beyond), scale(0), a zero clip,
     * or no height with overflow hidden.
     *
     * @param array<string, string|null> $attrs attribute name (lower case) => value, null when absent
     */
    public static function hiddenBy(array $attrs): bool
    {
        $hidden = $attrs['hidden'] ?? null;
        if ($hidden !== null && strtolower($hidden) !== 'until-found') {
            return true; // "until-found" is a closed accordion: the browser's find shows it, so it is read
        }
        if (($attrs['inert'] ?? null) !== null || strtolower(trim((string) ($attrs['aria-hidden'] ?? ''))) === 'true') {
            return true;
        }
        $class = strtolower(' ' . (string) ($attrs['class'] ?? '') . ' ');
        if (preg_match('/\s(?:sr-only|screen-reader-text|visually-hidden|visuallyhidden|hidden-text)\s/', $class) === 1) {
            return true; // text only a screen reader gets
        }
        $style = strtolower((string) preg_replace('/\s+/', '', (string) ($attrs['style'] ?? '')));
        if ($style === '') {
            return false;
        }
        $style = ';' . $style . ';';

        return preg_match('/;(?:display:none|visibility:hidden|visibility:collapse|opacity:0(?:\.0+)?|font-size:0(?:\.0+)?(?:px|em|rem|pt|%)?|transform:scale\(0\)|clip-path:inset\(50%\)|clip:rect\(0(?:px)?,?0(?:px)?,?0(?:px)?,?0(?:px)?\))(?:!important)?;/', $style) === 1
            || preg_match('/;(?:left|top|right|text-indent|margin-left|margin-top):-\d{4,}(?:px|em|rem)?(?:!important)?;/', $style) === 1
            || (preg_match('/;width:0(?:px)?(?:!important)?;/', $style) === 1 && preg_match('/;height:0(?:px)?(?:!important)?;/', $style) === 1)
            || (preg_match('/;(?:max-height|height):0(?:px)?(?:!important)?;/', $style) === 1 && preg_match('/;overflow:hidden(?:!important)?;/', $style) === 1);
    }

    /**
     * The element's content as plain HTML, without hidden or skipped elements.
     *
     * @param (callable(DOMElement): bool)|null $drop more elements to leave out (the extractor's boilerplate)
     * @param int $hidden set to the characters of hidden text left out
     */
    public static function serialize(DOMNode $node, ?callable $drop = null, int &$hidden = 0): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE || $child->nodeType === XML_CDATA_SECTION_NODE) {
                $out .= htmlspecialchars((string) $child->nodeValue, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
                continue;
            }
            if (! $child instanceof DOMElement) {
                continue; // comments, processing instructions
            }
            $name = strtolower($child->nodeName);
            if (in_array($name, self::SKIP, true)) {
                continue;
            }
            if (self::isHidden($child)) {
                $hidden += mb_strlen(trim((string) $child->textContent));
                continue;
            }
            if ($drop !== null && $drop($child)) {
                continue;
            }
            $tag = '<' . $name;
            foreach (['id', 'data-tooltip'] as $attr) {
                $value = $child->getAttribute($attr);
                if ($value !== '' && ($attr !== 'id' || preg_match('/^h[1-6]$/', $name) === 1)) {
                    $tag .= ' ' . $attr . '="' . htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '"';
                }
            }
            $style = $child->getAttribute('style');
            if ($style !== '' && stripos($style, 'line-through') !== false) {
                $tag .= ' style="text-decoration:line-through"';
            }
            if (in_array($name, ['br', 'hr', 'img', 'input', 'wbr', 'area', 'col', 'embed', 'source', 'track'], true)) {
                $out .= in_array($name, ['br', 'hr'], true) ? $tag . '>' : ($name === 'img' && $child->getAttribute('alt') !== '' ? ' ' : '');
                continue;
            }
            $out .= $tag . '>' . self::serialize($child, $drop, $hidden) . '</' . $name . '>';
        }

        return $out;
    }

    /** Visible text of an element (hidden and skipped elements out), whitespace collapsed. */
    public static function text(DOMNode $node): string
    {
        $hidden = 0;
        $html = self::serialize($node, null, $hidden);

        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) preg_replace('#<(br|/p|/div|/li|/h[1-6]|/td|/th|/tr)\b[^>]*>#i', ' $0', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
}
