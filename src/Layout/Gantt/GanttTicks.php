<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Gantt;

use Atelier\Diagram\Gantt\GanttTickInterval;
use Atelier\Diagram\Gantt\GanttTime;

/**
 * The axis ticks of a gantt chart, where d3 puts them for Mermaid: every
 * `tickInterval`, or about ten ticks on the nearest of d3's time intervals.
 * Weeks start on Sunday; times are in UTC milliseconds.
 *
 * @internal
 */
final class GanttTicks
{
    private const int COUNT = 10;

    /** Mermaid skips a tickInterval that would draw more ticks than this. */
    private const int MAX_TICKS = 10_000;

    private const int SECOND = 1000;
    private const int MINUTE = 60 * self::SECOND;
    private const int HOUR = 60 * self::MINUTE;
    private const int DAY = 24 * self::HOUR;
    private const int WEEK = 7 * self::DAY;
    private const int MONTH = 30 * self::DAY;
    private const int YEAR = 365 * self::DAY;

    /** d3's time tick intervals: unit, step, duration. */
    private const array INTERVALS = [
        ['second', 1, self::SECOND], ['second', 5, 5 * self::SECOND], ['second', 15, 15 * self::SECOND], ['second', 30, 30 * self::SECOND],
        ['minute', 1, self::MINUTE], ['minute', 5, 5 * self::MINUTE], ['minute', 15, 15 * self::MINUTE], ['minute', 30, 30 * self::MINUTE],
        ['hour', 1, self::HOUR], ['hour', 3, 3 * self::HOUR], ['hour', 6, 6 * self::HOUR], ['hour', 12, 12 * self::HOUR],
        ['day', 1, self::DAY], ['day', 2, 2 * self::DAY], ['week', 1, self::WEEK],
        ['month', 1, self::MONTH], ['month', 3, 3 * self::MONTH], ['year', 1, self::YEAR],
    ];

    private const array UNITS = ['millisecond' => 1, 'second' => self::SECOND, 'minute' => self::MINUTE, 'hour' => self::HOUR, 'day' => self::DAY, 'week' => self::WEEK, 'month' => self::MONTH];

    private function __construct()
    {
    }

    /**
     * @return list<int>
     */
    public static function between(int $start, int $stop, ?GanttTickInterval $interval = null): array
    {
        // Mermaid estimates the count from the interval alone; `5000second` keeps a tick a minute all the same,
        // so a count past the limit, however reached, falls back to the default ticks here.
        if (null !== $interval && ($stop - $start) / ($interval->every * self::UNITS[$interval->unit]) <= self::MAX_TICKS) {
            $ticks = self::range($interval->unit, $interval->every, $start, $stop);
            if (\count($ticks) <= self::MAX_TICKS) {
                return $ticks;
            }
        }

        $target = ($stop - $start) / self::COUNT;
        $index = 0;
        while ($index < \count(self::INTERVALS) && self::INTERVALS[$index][2] <= $target) {
            ++$index;
        }
        if (\count(self::INTERVALS) === $index) {
            return self::range('year', max(1, (int) self::step($start / self::YEAR, $stop / self::YEAR)), $start, $stop);
        }
        if (0 === $index) {
            return self::range('millisecond', max(1, (int) self::step($start, $stop)), $start, $stop);
        }
        [$unit, $every] = $target / self::INTERVALS[$index - 1][2] < self::INTERVALS[$index][2] / $target ? self::INTERVALS[$index - 1] : self::INTERVALS[$index];

        return self::range($unit, $every, $start, $stop);
    }

    /**
     * d3's tickStep(): 1, 2 or 5 times a power of ten.
     */
    private static function step(float $start, float $stop): float
    {
        $step = ($stop - $start) / self::COUNT;
        $power = floor(log10($step));
        $error = $step / 10 ** $power;
        $factor = $error >= sqrt(50) ? 10 : ($error >= sqrt(10) ? 5 : ($error >= sqrt(2) ? 2 : 1));

        return $factor * 10 ** $power;
    }

    /**
     * Every boundary of $unit between $start and $stop that d3's
     * `interval.every($every)` keeps: a second, minute, hour, day or month
     * whose number within the unit above is a multiple of $every, or every
     * $every-th week and year. Each is reached directly, never by walking
     * the boundaries d3 skips.
     *
     * @return list<int>
     */
    private static function range(string $unit, int $every, int $start, int $stop): array
    {
        $ticks = [];
        $keep = static function (int $time) use (&$ticks, $start, $stop): void {
            if ($time >= $start && $time <= $stop) {
                $ticks[] = $time;
            }
        };

        switch ($unit) {
            case 'millisecond':
                for ($time = (int) (ceil($start / $every) * $every); $time <= $stop; $time += $every) {
                    $ticks[] = $time;
                }
                break;
            case 'second':
            case 'minute':
            case 'hour':
                [$parent, $count] = ['second' => [self::MINUTE, 60], 'minute' => [self::HOUR, 60], 'hour' => [self::DAY, 24]][$unit];
                for ($base = self::floorTo($start, $parent); $base <= $stop && \count($ticks) <= self::MAX_TICKS; $base += $parent) {
                    for ($value = 0; $value < $count; $value += $every) {
                        $keep($base + $value * self::UNITS[$unit]);
                    }
                }
                break;
            case 'day':
                [$year, $month] = GanttTime::fields($start);
                for ($base = GanttTime::of($year, $month, 1); $base <= $stop && \count($ticks) <= self::MAX_TICKS; $base = GanttTime::of($year, ++$month, 1)) {
                    for ($day = 1; $day <= GanttTime::daysInMonth(...\array_slice(GanttTime::fields($base), 0, 2)); $day += $every) {
                        $keep($base + ($day - 1) * self::DAY);
                    }
                }
                break;
            case 'week':
                // Weeks counted from the one holding the epoch, a Thursday.
                $origin = self::sunday(0);
                $first = self::sunday($start);
                $first += (($every - intdiv($first - $origin, self::WEEK) % $every) % $every) * self::WEEK;
                for ($time = $first; $time <= $stop; $time += $every * self::WEEK) {
                    $keep($time);
                }
                break;
            case 'month':
                [$year] = GanttTime::fields($start);
                for (; GanttTime::of($year, 1, 1) <= $stop && \count($ticks) <= self::MAX_TICKS; ++$year) {
                    for ($month = 1; $month <= 12; $month += $every) {
                        $keep(GanttTime::of($year, $month, 1));
                    }
                }
                break;
            default:
                [$year] = GanttTime::fields($start);
                for ($year = (int) ceil($year / $every) * $every; GanttTime::of($year, 1, 1) <= $stop; $year += $every) {
                    $keep(GanttTime::of($year, 1, 1));
                }
        }

        return $ticks;
    }

    /**
     * The Sunday that starts the week of $time.
     */
    private static function sunday(int $time): int
    {
        $day = (int) floor($time / self::DAY);

        return ($day - (($day + 4) % 7 + 7) % 7) * self::DAY;
    }

    private static function floorTo(int $time, int $step): int
    {
        return (int) (floor($time / $step) * $step);
    }
}
