<?php

declare(strict_types=1);

namespace News;

use Carbon\CarbonImmutable;

/** When something happens that may happen again. Repeats follow the clock on the wall: 22:00 stays 22:00 when summer time ends. */
final class Times
{
    public const array REPEATS = ['none', 'daily', 'weekly', 'monthly'];

    /**
     * The time that is running or comes next; null when nothing comes any more.
     *
     * @return array{start: CarbonImmutable|null, end: CarbonImmutable|null}|null
     */
    public static function turn(?CarbonImmutable $start, ?CarbonImmutable $end, string $repeat, ?CarbonImmutable $until, string $zone, CarbonImmutable $now): ?array
    {
        if ($repeat === 'none' || $start === null || $end === null) {
            return $end !== null && $end <= $now ? null : ['start' => $start, 'end' => $end];
        }
        $first = $start->setTimezone($zone);
        $length = (int) $start->diffInSeconds($end);
        $count = match ($repeat) {
            'daily' => (int) $first->diffInDays($now),
            'weekly' => (int) $first->diffInWeeks($now),
            default => (int) $first->diffInMonths($now),
        };
        // One before the calculated one, because it may still be running; the clock change may shift it by one.
        for ($n = max(0, $count - 1); $n <= max(0, $count) + 2; $n++) {
            // Always from the first one, so that the 31st comes back after a short month.
            $from = match ($repeat) {
                'daily' => $first->addDays($n),
                'weekly' => $first->addWeeks($n),
                default => $first->addMonthsNoOverflow($n),
            };
            $to = $from->addSeconds($length);
            if ($until !== null && $from > $until) {
                return null;
            }
            if ($to > $now) {
                return ['start' => $from->utc(), 'end' => $to->utc()];
            }
        }

        return null;
    }
}
