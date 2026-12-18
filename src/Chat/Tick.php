<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Chat;

use SalesIgniter\LiveChat\Plugin;
use Throwable;

/**
 * The minute tick (WP-Cron `silc_tick`, or a real cron line running `wp silc tick`): the core's due work (live
 * waits that ran out), then housekeeping. Each step is isolated so one failure doesn't stop the rest.
 */
final class Tick
{
    public function __construct(private readonly Plugin $plugin)
    {
    }

    /** @return array<string, mixed> what happened, for `wp silc tick` */
    public function run(): array
    {
        $report = [];
        $steps = [
            // before the core's live waits, so a step-in due at the same minute comes first
            'stepin' => fn (): string => $this->plugin->stepIn()->runDue() . ' AI step-ins',
            'core' => function (): mixed {
                $result = $this->plugin->core()->tick($this->plugin->clock()->now());

                if ($result->skipped) {
                    return 'skipped (another tick runs)';
                }
                do_action('silc_live_waits_expired', $result->liveWaitsExpired);
                $parts = (array) apply_filters('silc_tick_report', [count($result->liveWaitsExpired) . ' live waits ended'], $result);
                do_action('silc_core_tick', $result, $this->plugin);

                return implode(', ', $parts);
            },
            'events' => fn (): string => $this->plugin->outbox()->prune($this->plugin->clock()->now()) . ' old events removed',
            'followups' => function (): string {
                $f = $this->plugin->followups();

                return sprintf('%d snoozes ended, %d reminders sent, %d chats moved to the next operator', $f->wakeDue(), $f->remindersDue(), $f->reassignStale());
            },
        ];
        foreach (apply_filters('silc_tick_steps', $steps, $this->plugin) as $name => $step) {
            try {
                $report[$name] = $step();
            } catch (Throwable $e) {
                $report[$name] = 'failed: ' . $e->getMessage();
                error_log('silc: tick step ' . $name . ' failed: ' . $e->getMessage()); // phpcs:ignore
            }
        }

        return $report;
    }
}
