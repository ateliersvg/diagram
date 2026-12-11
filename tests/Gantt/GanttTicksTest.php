<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Gantt;

use Atelier\Diagram\Gantt\GanttTickInterval;
use Atelier\Diagram\Gantt\GanttTime;
use Atelier\Diagram\Layout\Gantt\GanttTicks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(GanttTicks::class)]
final class GanttTicksTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, ?string, int, list<string>}>
     */
    public static function spans(): iterable
    {
        yield 'three days: every six hours' => ['2026-01-05 00:00:00', '2026-01-08 00:00:00', null, 13, ['2026-01-05 00:00:00', '2026-01-05 06:00:00', '2026-01-08 00:00:00']];
        yield 'ten days: every day' => ['2026-01-05 00:00:00', '2026-01-15 00:00:00', null, 11, ['2026-01-05 00:00:00', '2026-01-06 00:00:00', '2026-01-15 00:00:00']];
        yield 'two months: every Sunday' => ['2026-01-01 00:00:00', '2026-02-28 00:00:00', null, 8, ['2026-01-04 00:00:00', '2026-01-11 00:00:00', '2026-02-22 00:00:00']];
        yield 'a year: every month' => ['2026-01-10 00:00:00', '2027-01-01 00:00:00', null, 12, ['2026-02-01 00:00:00', '2026-03-01 00:00:00', '2027-01-01 00:00:00']];
        yield 'two years: every quarter' => ['2026-01-01 00:00:00', '2028-01-01 00:00:00', null, 9, ['2026-01-01 00:00:00', '2026-04-01 00:00:00', '2028-01-01 00:00:00']];
        yield 'eight years: every year' => ['2026-01-01 00:00:00', '2034-01-01 00:00:00', null, 9, ['2026-01-01 00:00:00', '2027-01-01 00:00:00', '2034-01-01 00:00:00']];
        yield 'thirty years: every second year' => ['2026-01-01 00:00:00', '2056-01-01 00:00:00', null, 16, ['2026-01-01 00:00:00', '2028-01-01 00:00:00', '2056-01-01 00:00:00']];
        yield 'two hours: every quarter hour' => ['2026-01-05 09:00:00', '2026-01-05 11:00:00', null, 9, ['2026-01-05 09:00:00', '2026-01-05 09:15:00', '2026-01-05 11:00:00']];
        yield 'a minute: every five seconds' => ['2026-01-05 09:00:00', '2026-01-05 09:01:00', null, 13, ['2026-01-05 09:00:00', '2026-01-05 09:00:05', '2026-01-05 09:01:00']];
        yield 'every two days' => ['2026-01-04 00:00:00', '2026-01-08 00:00:00', '2day', 2, ['2026-01-05 00:00:00', '2026-01-07 00:00:00', '2026-01-07 00:00:00']];
        yield 'every second week' => ['2026-01-01 00:00:00', '2026-02-01 00:00:00', '2week', 2, ['2026-01-11 00:00:00', '2026-01-25 00:00:00', '2026-01-25 00:00:00']];
        yield 'every quarter' => ['2026-01-01 00:00:00', '2026-07-01 00:00:00', '3month', 3, ['2026-01-01 00:00:00', '2026-04-01 00:00:00', '2026-07-01 00:00:00']];
        yield 'every hour' => ['2026-01-05 09:30:00', '2026-01-05 12:00:00', '1hour', 3, ['2026-01-05 10:00:00', '2026-01-05 11:00:00', '2026-01-05 12:00:00']];
        yield 'every twenty minutes' => ['2026-01-05 09:00:00', '2026-01-05 09:45:00', '20minute', 3, ['2026-01-05 09:00:00', '2026-01-05 09:20:00', '2026-01-05 09:40:00']];
        yield 'every thirty seconds' => ['2026-01-05 09:00:00', '2026-01-05 09:01:00', '30second', 3, ['2026-01-05 09:00:00', '2026-01-05 09:00:30', '2026-01-05 09:01:00']];
        yield 'a week before the epoch' => ['1969-06-01 12:00:00', '1969-06-16 00:00:00', '1week', 2, ['1969-06-08 00:00:00', '1969-06-15 00:00:00', '1969-06-15 00:00:00']];
    }

    /**
     * @param list<string> $firstSecondLast
     */
    #[DataProvider('spans')]
    public function testTicksFallWhereD3PutsThem(string $start, string $stop, ?string $interval, int $count, array $firstSecondLast): void
    {
        $ticks = array_map(
            static fn (int $tick): string => GanttTime::fromMilliseconds($tick)->format('Y-m-d H:i:s'),
            GanttTicks::between(self::time($start), self::time($stop), null === $interval ? null : GanttTickInterval::fromMermaid($interval)),
        );

        $this->assertCount($count, $ticks);
        $this->assertSame($firstSecondLast, [$ticks[0], $ticks[1] ?? $ticks[0], $ticks[\count($ticks) - 1]]);
    }

    public function testMillisecondsAreStepped(): void
    {
        $start = self::time('2026-01-05 09:00:00');

        $this->assertSame(range(0, 2000, 200), array_map(static fn (int $tick): int => $tick - $start, GanttTicks::between($start, $start + 2000)));
        $this->assertSame([250, 500], array_map(static fn (int $tick): int => $tick - $start, GanttTicks::between($start + 1, $start + 500, GanttTickInterval::fromMermaid('250millisecond'))));
    }

    public function testAnIntervalWithTooManyTicksGivesWayToTheDefaultOnes(): void
    {
        $start = self::time('2026-01-01 00:00:00');
        $stop = self::time('2027-01-01 00:00:00');
        $default = GanttTicks::between($start, $stop);

        $this->assertCount(13, $default);
        $this->assertSame($default, GanttTicks::between($start, $stop, GanttTickInterval::fromMermaid('1second')), 'Mermaid draws at most 10,000 ticks.');
        $this->assertSame($default, GanttTicks::between($start, $stop, GanttTickInterval::fromMermaid('5000second')), 'A tick each minute is still too many.');
    }

    public function testAnIntervalIsHonouredUpToTheLimit(): void
    {
        $start = self::time('2026-01-05 00:00:00');
        $ticks = GanttTicks::between($start, $start + 36 * 3_600_000, GanttTickInterval::fromMermaid('30second'));

        $this->assertCount(4321, $ticks);
        $this->assertSame(30_000, $ticks[1] - $ticks[0]);
    }

    private static function time(string $text): int
    {
        return GanttTime::toMilliseconds(new \DateTimeImmutable($text.' UTC'));
    }
}
