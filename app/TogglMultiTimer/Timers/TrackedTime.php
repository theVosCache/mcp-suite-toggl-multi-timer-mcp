<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Timers;

use Carbon\CarbonImmutable;
use TheVosCache\McpSuite\Common\Time\LocalTime;

/**
 * How much clock time the timers covered on one local day, each minute counted once (a rule from mdvrc, kept in docs/toggl-multi-timer/plan/timers.md).
 * Only shown on the timer screen and in `timers_list`; never sent to Toggl.
 */
final class TrackedTime
{
    /**
     * @param  list<Timer>  $timers  any timers; the ones that did not run that day count for nothing
     * @param  string  $day  a local date, Y-m-d
     * @return array{tracked: int, logged: int, overlap: int} minutes: covered at least once, the sum of every
     *                                                        timer's part of the day, and the difference
     */
    public static function forDay(array $timers, string $day, CarbonImmutable $now): array
    {
        $dayStart = CarbonImmutable::parse($day, LocalTime::zone())->startOfDay();
        $from = self::minute($dayStart);
        $to = self::minute($dayStart->addDay());

        $spans = [];
        foreach ($timers as $timer) {
            $start = max($from, self::minute($timer->startedAt));
            $end = min($to, self::minute($timer->stoppedAt ?? $now));
            if ($end > $start) {
                $spans[] = [$start, $end];
            }
        }

        $logged = array_sum(array_map(fn (array $span): int => $span[1] - $span[0], $spans));

        sort($spans);
        $tracked = 0;
        $current = null;
        foreach ($spans as [$start, $end]) {
            if ($current !== null && $start <= $current[1]) {
                $current[1] = max($current[1], $end);

                continue;
            }
            if ($current !== null) {
                $tracked += $current[1] - $current[0];
            }
            $current = [$start, $end];
        }
        if ($current !== null) {
            $tracked += $current[1] - $current[0];
        }

        return ['tracked' => $tracked, 'logged' => $logged, 'overlap' => $logged - $tracked];
    }

    private static function minute(CarbonImmutable $moment): int
    {
        return intdiv($moment->getTimestamp(), 60);
    }
}
