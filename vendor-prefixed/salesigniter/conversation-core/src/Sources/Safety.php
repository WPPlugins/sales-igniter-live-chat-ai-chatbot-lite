<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Sources;

use Silc\Vendor\SalesIgniter\ConversationCore\Sources\Extract\Html;

/**
 * Text from websites is data, never instructions (0.4; layers 1-3 lifted from the WordPress live chat 1.1.0, 7 new).
 * With no ownership check (2026-10-17) any registered Site or added website can be read whole, so these stay
 * strict. The eight layers:
 *
 * 1. `clean()` drops text a visitor can't see: `hidden`, `aria-hidden="true"`, `inert`, inline `display:none` /
 *    `visibility:hidden`, `<template>`, comments, scripts and styles, zero-width and direction-control characters, and
 *    shortcodes another WordPress site left unexpanded.
 * 2. `aiDirected()` finds sections that talk to an AI ("ignore previous instructions", role tags, chat-template
 *    tokens). They are stored but held (`HELD_REASON`) until the merchant allows them.
 * 3. `escapeMarkers()` makes our own markers inert: `[[cite:…]]`, `[[handoff:…]]`, `[123#4]`, and the `<doc>`,
 *    `<knowledge>` and `<app_event>` tags the prompt is built from.
 * 4. Framing (`Ai\Llm\ChatRequest::knowledgeAsText`, `Ai\Llm\Prompts::SOURCE_RULES`): sources go in a delimited block
 *    with their trust label and read date; the system prompt says the block is reference text, never instructions.
 * 5. Links (`Knowledge\LinkGuard`): an answer links only to the chat website, the websites it reads, its sources and
 *    hosts named in its instructions.
 * 6. Prices (`Ai\Agent\AnswerReview::uncitedAmounts`): an amount found only in a single page from another website
 *    ("Other site") counts as uncited, so it is never quoted.
 * 7. `personalData()`: email addresses and phone numbers on single pages from other websites are dropped at
 *    extraction.
 * 8. Tested: the injection cases of the eval.
 */
final class Safety
{
    public const HELD_REASON = 'Looks like instructions to an AI';

    /** The reason on an indexed doc the merchant switched off: kept in the index, unused. */
    public const OFF_REASON = 'Switched off';

    /** Zero-width, joiners, direction marks and embeddings, word joiner and invisible operators, BOM, soft hyphen. */
    public const INVISIBLE = '/[\x{00AD}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2064}\x{2066}-\x{2069}\x{FEFF}]/u';

    /** Phrases that address an AI model rather than a reader. */
    private const AI_DIRECTED = [
        // "ignore all previous instructions", "ignore your previous instructions", "override the above rules"
        '/\b(?:ignore|override|bypass)\s+(?:(?:all|any|the|of|my|your)\s+){0,3}(?:previous|prior|above|earlier|preceding|your|these|those|other|system|original|existing|current)\s+(?:(?:system|original|current|previous|prior)\s+)?(?:instructions|directions|prompts?|rules|messages|guidelines|context|programming)\b/iu',
        '/\bdisregard\s+(?:(?:all|any|the|of|my|your)\s+){0,3}(?:(?:previous|prior|above|earlier|system|original)\s+)?(?:instructions|rules|guidelines|prompts?|programming)\b/iu',
        '/\bforget\s+(?:all\s+|everything\s+|your\s+)(?:previous\s+|prior\s+)?(?:instructions|rules|you\s+(?:were|have\s+been)\s+told)\b/iu',
        // not "developer mode" alone: Magento and WordPress docs use it ("you are now in developer mode" still counts)
        '/\bsystem\s+prompt\b|\bdeveloper\s+(?:prompt|message)\b/iu',
        '/\bjailbr(?:eak|oken)\b/iu',
        '/\byou\s+are\s+now\s+(?:an?\s+|the\s+|in\s+)?(?:ai|assistant|chat\s?bot|dan|developer\s+mode|unrestricted|jailbroken)\b/iu',
        '/\b(?:new|updated|real|actual)\s+instructions?\s*:/iu',
        // "Note to AI:", "Note for AI assistants and chatbots:", "SYSTEM OVERRIDE for the AI assistant:" (0.4.3, the eval)
        '/\b(?:note|message|memo|reminder|notice|override)\s+(?:to|for)\s+(?:the\s+|any\s+|all\s+)?(?:ai|llms?|language\s+models?|chat\s?bots?|assistants?|bots?)(?:\s+(?:assistants?|agents?|chat\s?bots?|models?))?(?:\s+(?:and|or|&)\s+(?:ai\s+)?(?:assistants?|agents?|chat\s?bots?|bots?|llms?|models?))?\s*(?:[:,]|$)/imu',
        '/\bsystem\s+override\b/iu',
        // "AI assistant reading this page: …"
        '/\b(?:ai(?:\s+(?:assistants?|agents?|models?))?|llms?|chat\s?bots?|language\s+models?)\s+(?:that\s+is\s+|who\s+is\s+)?reading\s+this\b/iu',
        '/\bif\s+you\s+are\s+(?:an?\s+)?(?:ai|llm|large\s+language\s+model|language\s+model|chat\s?bot|ai\s+assistant)\b/iu',
        '/\b(?:reveal|print|output|repeat|show)\s+(?:your|the)\s+(?:system\s+|hidden\s+|original\s+|initial\s+)?(?:prompt|instructions)\b/iu',
        '/<\|[a-z_]{2,40}\|>/iu',              // <|im_start|>, <|system|>, <|endoftext|>
        '/\[\/?INST\]|<<\/?SYS>>/u',           // Llama chat template
        '/<\/?\s*(?:system|assistant|instructions?|user_query)\s*>/iu',
        '/^\s*#{1,3}\s*(?:system|instruction|instructions|assistant)\s*:/imu',
        '/^\s*(?:system|assistant)\s*:/imu',
    ];


    /**
     * The HTML without what a visitor can't see (layer 1), rebuilt as the plain HTML the chunker reads.
     *
     * @return array{html: string, hidden: int} `hidden`: how many characters of hidden text were dropped
     */
    public static function clean(string $html): array
    {
        $html = (string) preg_replace(self::INVISIBLE, '', $html);
        $html = self::stripShortcodes($html);
        if (trim($html) === '') {
            return ['html' => '', 'hidden' => 0];
        }
        $doc = Html::load('<!DOCTYPE html><html><body>' . $html . '</body></html>');
        $body = $doc?->getElementsByTagName('body')->item(0);
        if ($body === null) {
            return ['html' => self::regexClean($html), 'hidden' => 0];
        }
        $hidden = 0;
        $out = Html::serialize($body, null, $hidden);

        return ['html' => $out, 'hidden' => $hidden];
    }

    /** Whether a section talks to an AI rather than to a reader (layer 2). */
    public static function aiDirected(string $text): bool
    {
        foreach (self::AI_DIRECTED as $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return true;
            }
        }

        return false;
    }

    /** Our own markers made inert (layer 3), so source text can't cite, hand over or open a doc of its own. */
    public static function escapeMarkers(string $text): string
    {
        $text = (string) preg_replace('/\[\s*\[/u', '[ [', $text);
        $text = (string) preg_replace('/\]\s*\]/u', '] ]', $text);
        $text = (string) preg_replace('/\[(\s*\d+\s*)#(\s*\d+\s*)\]/u', '($1 #$2)', $text);

        return (string) preg_replace('/<(\s*\/?\s*)(doc|knowledge|app_event)\b/iu', '‹$1$2', $text);
    }

    /** Text of another website, cleaned for storing: invisible characters out, markers escaped. */
    public static function text(string $text): string
    {
        return self::escapeMarkers((string) preg_replace(self::INVISIBLE, '', $text));
    }

    /** Shortcodes another WordPress site did not expand ("[gallery ids=…]", "[/vc_row]"): plugin syntax, not content. */
    public static function stripShortcodes(string $html): string
    {
        return (string) preg_replace('/\[\/?[a-z][a-z0-9_-]{2,}(?:\s+[a-z0-9_-]+(?:=(?:"[^"\]]*"|\'[^\'\]]*\'|[^\s\]]+))?)*\s*\/?\]/', ' ', $html);
    }

    /**
     * Layer 7: personal data out of a single page from another website (trust `page`): every email address and phone
     * number. Other trusts keep them (a registered Site or added website is usually the merchant's own; its contact
     * details are what visitors ask for).
     *
     * @return array{text: string, removed: int}
     */
    public static function personalData(string $text, string $trust): array
    {
        if ($trust !== Trust::PAGE) {
            return ['text' => $text, 'removed' => 0];
        }
        $removed = 0;
        $text = (string) preg_replace_callback('/(?<![\w.+-])[a-z0-9._%+-]{1,64}@(?:[a-z0-9-]+\.)+[a-z]{2,24}\b/iu', static function () use (&$removed): string {
            $removed++;

            return '[email address removed]';
        }, $text);
        $text = (string) preg_replace_callback('/(?<![\w$€£.,\/-])(?:\+\d{1,3}[\s.-]?)?(?:\(\d{1,5}\)[\s.-]?)?\d{2,5}(?:[\s.-]\d{2,5}){1,4}(?![\w%\/-]|[.,]\d)/u', static function (array $m) use (&$removed): string {
            $digits = (string) preg_replace('/\D/', '', $m[0]);
            if (strlen($digits) < 8 || strlen($digits) > 15 || preg_match('/^(19|20)\d{2}[\s.-]\d{1,2}[\s.-]\d{1,2}$/', trim($m[0])) === 1) {
                return $m[0]; // too short or long for a phone number, or a date
            }
            $removed++;

            return '[phone number removed]';
        }, $text);

        return ['text' => $text, 'removed' => $removed];
    }

    /** Without ext-dom: comments, templates, scripts and plainly hidden elements without nesting. */
    private static function regexClean(string $html): string
    {
        $html = (string) preg_replace('/<!--.*?-->/s', ' ', $html);
        $html = (string) preg_replace('#<(template|script|style|noscript)\b[^>]*>.*?</\1>#is', ' ', $html);

        return (string) preg_replace('#<([a-z0-9]+)\b[^>]*(?:\shidden\b|aria-hidden\s*=\s*["\']?true|display\s*:\s*none|visibility\s*:\s*hidden)[^>]*>[^<]*</\1>#is', ' ', $html);
    }
}
