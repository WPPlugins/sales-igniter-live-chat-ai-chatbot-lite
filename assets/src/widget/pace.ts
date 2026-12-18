// Slower polling while nothing happens (2.0.3, approved 2026-10-20): a quiet open chat, the loader's background poll
// and the inbox ask less often after a while, and snap back at once on any event, typing, click or the tab coming back.
// After 2 quiet minutes the idle interval doubles, after 5 it triples; never above 30 seconds, and never below the
// site's own setting (an interval set above 30 seconds stays as it is).

export const QUIET_SLOW = 120000;
export const QUIET_SLOWER = 300000;
export const SLOWEST = 30000;

/** The idle interval after `quietFor` milliseconds with nothing happening. */
export function idleDelay(idleMs: number, quietFor: number): number {
  const factor = quietFor >= QUIET_SLOWER ? 3 : quietFor >= QUIET_SLOW ? 2 : 1;
  return Math.max(idleMs, Math.min(idleMs * factor, SLOWEST));
}
