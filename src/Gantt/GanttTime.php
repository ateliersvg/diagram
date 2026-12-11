<?php

declare(strict_types=1);

namespace Atelier\Diagram\Gantt;

/**
 * Times as Mermaid computes them with dayjs, in UTC milliseconds since the
 * epoch, and the calendar arithmetic of its durations.
 *
 * @internal
 */
final class GanttTime
{
    /** A JavaScript Date holds no time further from the epoch than this. */
    public const int LIMIT = 8_640_000_000_000_000;

    private function __construct()
    {
    }

    public static function toMilliseconds(\DateTimeImmutable $time): int
    {
        return $time->getTimestamp() * 1000 + (int) $time->format('v');
    }

    public static function fromMilliseconds(int $milliseconds): \DateTimeImmutable
    {
        $seconds = intdiv($milliseconds, 1000) - ($milliseconds % 1000 < 0 ? 1 : 0);
        $rest = $milliseconds - $seconds * 1000;
        $time = (new \DateTimeImmutable('@'.$seconds))->setTimezone(new \DateTimeZone('UTC'));

        return $time->setTime((int) $time->format('G'), (int) $time->format('i'), (int) $time->format('s'), $rest * 1000);
    }

    /**
     * @return array{int, int, int, int, int, int, int} year, month (1-12), day, hour, minute, second, millisecond
     */
    public static function fields(int $milliseconds): array
    {
        $time = self::fromMilliseconds($milliseconds);

        return [
            (int) $time->format('Y'), (int) $time->format('n'), (int) $time->format('j'),
            (int) $time->format('G'), (int) $time->format('i'), (int) $time->format('s'), (int) $time->format('v'),
        ];
    }

    public static function of(int $year, int $month, int $day, int $hour = 0, int $minute = 0, int $second = 0, int $millisecond = 0): int
    {
        // Months past December roll into the next year, as Date.setMonth() does.
        $months = $year * 12 + $month - 1;
        $year = (int) floor($months / 12);
        $month = $months - $year * 12 + 1;
        $time = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->setDate($year, $month, 1)->setTime(0, 0);

        return self::toMilliseconds($time) + ((($day - 1) * 24 + $hour) * 60 + $minute) * 60_000 + $second * 1000 + $millisecond;
    }

    public static function daysInMonth(int $year, int $month): int
    {
        return (int) (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->setDate($year, $month, 1)->format('t');
    }

    /**
     * dayjs `add()`: days and weeks round to whole days, months and years
     * truncate and keep the day of the month when the target month has it.
     * Null past the dates a JavaScript Date holds, where Mermaid drops the
     * duration.
     */
    public static function add(int $milliseconds, float $value, string $unit): ?int
    {
        $step = ['ms' => 1, 's' => 1000, 'm' => 60_000, 'h' => 3_600_000, 'd' => 86_400_000, 'w' => 604_800_000, 'M' => 2_629_746_000, 'y' => 31_556_952_000][$unit];
        if (abs($milliseconds + $value * $step) > self::LIMIT + 31_556_952_000) {
            return null;
        }
        if ($step < 86_400_000) {
            return self::within((int) ($milliseconds + $value * $step));
        }

        [$year, $month, $day, $hour, $minute, $second, $millisecond] = self::fields($milliseconds);
        if ('d' === $unit || 'w' === $unit) {
            $days = (int) floor(('w' === $unit ? 7 : 1) * $value + 0.5);

            return self::within(self::of($year, $month, $day + $days, $hour, $minute, $second, $millisecond));
        }

        $target = 'M' === $unit
            ? $year * 12 + (int) floor($month - 1 + $value)
            : ($year + (int) floor($value)) * 12 + $month - 1;
        $year = (int) floor($target / 12);
        $month = $target - $year * 12 + 1;

        return self::within(self::of($year, $month, min($day, self::daysInMonth($year, $month)), $hour, $minute, $second, $millisecond));
    }

    private static function within(int $milliseconds): ?int
    {
        return abs($milliseconds) > self::LIMIT ? null : $milliseconds;
    }
}
