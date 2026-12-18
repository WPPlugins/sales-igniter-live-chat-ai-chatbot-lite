<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Ai;

use SalesIgniter\LiveChat\Plugin;
use WP_CLI;

/**
 * The AI agent: try a question, run the eval, see the month's usage.
 */
class AiCli
{
    /**
     * Asks the agent one question (nothing is saved but the usage line).
     *
     * ## OPTIONS
     * <question>
     * : The visitor's question.
     *
     * [--page=<url>]
     * : The page the visitor is on.
     *
     * [--site=<id>]
     * : The id of the website the visitor is on; default this site.
     *
     * @param list<string> $args
     * @param array<string, string> $assoc
     */
    public function try(array $args, array $assoc): void
    {
        $r = (new Tryout(Plugin::instance()))->run($args[0], $assoc['page'] ?? null, null, 'test', isset($assoc['site']) ? (int) $assoc['site'] : null);
        if (isset($r['error']) && ! isset($r['answer'])) {
            WP_CLI::error((string) $r['error']);
        }
        WP_CLI::log((string) $r['shown']);
        foreach ($r['sources'] as $s) {
            WP_CLI::log('  source: ' . $s['title'] . ($s['heading'] !== '' ? ' › ' . $s['heading'] : '') . ' ' . $s['url']);
        }
        WP_CLI::log(sprintf('model %s%s, %d+%d tokens, $%.6f, first word %s ms, %d ms; citations %d valid / %d invalid%s%s', $r['model'], $r['fellBack'] ? ' (fallback)' : '', $r['tokens']['in'], $r['tokens']['out'], $r['costUsd'], $r['ttftMs'] ?? '-', $r['durationMs'], $r['citations']['valid'], $r['citations']['invalid'], $r['handoff'] !== null ? '; hand-over: ' . $r['handoff'] : '', $r['error'] !== null ? '; error: ' . $r['error'] : ''));
    }

    /**
     * This month's AI usage and the budget.
     *
     * @param list<string> $args
     * @param array<string, string> $assoc
     */
    public function usage(array $args, array $assoc): void
    {
        $ai = Plugin::instance()->ai();
        WP_CLI::log((string) wp_json_encode((array) apply_filters('silc_ai_cli_usage', ['blocker' => $ai->blocker(), 'answer' => $ai->models()->answerId(), 'fallback' => $ai->models()->fallbackId()]) + $ai->usage()->summary(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }
}
