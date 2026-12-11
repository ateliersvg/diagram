<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Gantt;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Gantt\GanttAxisFormat;
use Atelier\Diagram\Gantt\GanttDateFormat;
use Atelier\Diagram\Gantt\GanttDuration;
use Atelier\Diagram\Gantt\GanttTickInterval;
use Atelier\Diagram\Gantt\GanttTime;
use Atelier\Diagram\Layout\Gantt\GanttTicks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(GanttTime::class)]
#[CoversClass(GanttDuration::class)]
#[CoversClass(GanttDateFormat::class)]
#[CoversClass(GanttAxisFormat::class)]
#[CoversClass(GanttTickInterval::class)]
#[CoversClass(GanttTicks::class)]
final class GanttTimeTest extends TestCase
{
    public function testTheTimeHelpersAreStaticOnly(): void
    {
        foreach ([GanttTime::class, GanttTicks::class] as $helper) {
            $class = new \ReflectionClass($helper);
            $constructor = $class->getConstructor();
            $this->assertNotNull($constructor);
            $this->assertTrue($constructor->isPrivate());
            $instance = $class->newInstanceWithoutConstructor();
            $constructor->invoke($instance);
            $this->assertInstanceOf($helper, $instance);
        }
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function durations(): iterable
    {
        yield 'a fraction of a millisecond is dropped' => ['2026-01-05 00:00:00.000', '1.5ms', '2026-01-05 00:00:00.001'];
        yield 'seconds' => ['2026-01-05 00:00:00.000', '1.5s', '2026-01-05 00:00:01.500'];
        yield 'minutes' => ['2026-01-05 00:00:00.000', '0.5m', '2026-01-05 00:00:30.000'];
        yield 'hours' => ['2026-01-05 22:00:00.000', '3h', '2026-01-06 01:00:00.000'];
        yield 'half a day rounds up' => ['2026-01-05 00:00:00.000', '1.5d', '2026-01-07 00:00:00.000'];
        yield 'less rounds down' => ['2026-01-05 00:00:00.000', '0.4d', '2026-01-05 00:00:00.000'];
        yield 'half a week is four days' => ['2026-01-05 00:00:00.000', '0.5w', '2026-01-09 00:00:00.000'];
        yield 'a month keeps the last day' => ['2026-01-31 00:00:00.000', '1M', '2026-02-28 00:00:00.000'];
        yield 'in a leap year' => ['2024-01-31 00:00:00.000', '1M', '2024-02-29 00:00:00.000'];
        yield 'into the next year' => ['2026-11-30 00:00:00.000', '3M', '2027-02-28 00:00:00.000'];
        yield 'part of a month is dropped' => ['2026-01-15 00:00:00.000', '1.9M', '2026-02-15 00:00:00.000'];
        yield 'a year from a leap day' => ['2024-02-29 00:00:00.000', '1y', '2025-02-28 00:00:00.000'];
        yield 'part of a year is dropped' => ['2026-03-01 00:00:00.000', '1.5y', '2027-03-01 00:00:00.000'];
    }

    #[DataProvider('durations')]
    public function testADurationIsAddedAsDayjsAddsIt(string $from, string $duration, string $to): void
    {
        $start = GanttTime::toMilliseconds(new \DateTimeImmutable($from.' UTC'));

        $end = GanttDuration::tryFromMermaid($duration)?->addTo($start);

        $this->assertSame($to, GanttTime::fromMilliseconds((int) $end)->format('Y-m-d H:i:s.v'));
    }

    public function testNoDurationEndsPastTheDatesAJavaScriptDateHolds(): void
    {
        $this->assertNull(GanttTime::add(0, 1e20, 'ms'), 'Far past the limit.');
        $this->assertNull(GanttTime::add(GanttTime::LIMIT, 1, 'ms'));
        $this->assertNull(GanttTime::add(GanttTime::LIMIT - 10, 1, 'd'));
        $this->assertNull(GanttTime::add(GanttTime::LIMIT - 10, 1, 'M'));
        $this->assertNull((new GanttDuration(1, 'y'))->addTo(GanttTime::LIMIT - 10));
        $this->assertSame(GanttTime::LIMIT, GanttTime::add(GanttTime::LIMIT - 1, 1, 'ms'), 'The last date itself is held.');
    }

    public function testTimesBeforeTheEpochAndMonthsPastTheYearAreCounted(): void
    {
        $this->assertSame('1969-12-31 23:59:59.500', GanttTime::fromMilliseconds(-500)->format('Y-m-d H:i:s.v'));
        $this->assertSame(-500, GanttTime::toMilliseconds(new \DateTimeImmutable('1969-12-31 23:59:59.500 UTC')));
        $this->assertSame(GanttTime::of(2027, 1, 1), GanttTime::of(2026, 13, 1));
        $this->assertSame(GanttTime::of(2025, 12, 1), GanttTime::of(2026, 0, 1));
        $this->assertSame([2026, 2, 3, 4, 5, 6, 7], GanttTime::fields(GanttTime::of(2026, 2, 3, 4, 5, 6, 7)));
    }

    public function testADurationIsWrittenAsMermaidReadsIt(): void
    {
        $this->assertSame('1.5h', GanttDuration::tryFromMermaid('1.5h')?->toMermaid());
        $this->assertSame('3M', (new GanttDuration(3, 'M'))->toMermaid());
        foreach (['.5d', '3D', '-1d', '1e3d', '3'] as $text) {
            $this->assertNull(GanttDuration::tryFromMermaid($text), $text);
        }
        foreach ([static fn () => new GanttDuration(1, 'q'), static fn () => new GanttDuration(-1, 'd'), static fn () => new GanttDuration(\INF, 'd')] as $make) {
            try {
                $make();
                $this->fail('Expected an InvalidArgumentException.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testADateIsReadStrictlyInItsFormat(): void
    {
        $default = new GanttDateFormat();
        $this->assertSame('2026-01-05 00:00:00', $default->parse('2026-01-05')?->format('Y-m-d H:i:s'));
        foreach (['2026-1-5', '2026-02-30', '2026-01-05x', '26-01-05'] as $text) {
            $this->assertNull($default->parse($text), $text);
        }

        $short = new GanttDateFormat('D/M/YYYY H:m');
        $this->assertSame('2026-01-05 09:07', $short->parse('5/1/2026 9:7')?->format('Y-m-d H:i'));
        $this->assertNull($short->parse('05/01/2026 9:7'), 'A single letter takes no leading zero.');
        $this->assertSame('5/1/2026 9:7', $short->format(new \DateTimeImmutable('2026-01-05 09:07 UTC')));

        $this->assertSame('2026-11-05', (new GanttDateFormat('YYYYMD'))->parse('2026115')?->format('Y-m-d'), 'A single letter takes two digits when it can, as dayjs reads it.');
        $this->assertSame('2026-01-05', (new GanttDateFormat('YYYY0MM0DD'))->parse('2026001005')?->format('Y-m-d'), 'A literal is skipped by its length, then checked when the date is written back.');
        $this->assertNull((new GanttDateFormat('YYYY0MM0DD'))->parse('2026101105'));
        $this->assertNull($default->parse('0050-01-01'), 'dayjs reads a year before 100 as 19xx.');
        $this->assertNull((new GanttDateFormat('YYYY-MM-DD HH:mm'))->parse('2026-01-05 24:00'));
        $this->assertNull((new GanttDateFormat('YYYY-MM-DD HH:mm'))->parse('2026-01-05 23:60'));
        $this->assertNull((new GanttDateFormat('YYYY-MM-DD HH:mm:ss'))->parse('2026-01-05 23:59:60'));
        $this->assertNull((new GanttDateFormat('YYYY-MM-DD HH:mm'))->parse('2026-01-05 9:00'));

        $full = new GanttDateFormat('YYYY-MM-DDTHH:mm:ss.SSS');
        $date = $full->parse('2026-01-05T09:07:03.250');
        $this->assertNotNull($date);
        $this->assertSame('2026-01-05T09:07:03.250', $full->format($date));
        $this->assertSame('2026-01-05 9:7:3', (new GanttDateFormat('YYYY-MM-DD H:m:s'))->format($date));
        $this->assertTrue($full->holds($date));
        $this->assertFalse($default->holds($date), 'The default format writes no time.');
    }

    public function testADateFormatNamesTheYearTheMonthAndTheDayOnce(): void
    {
        foreach (['YYYY-MM', 'YYYY-MM-DD-DD', 'YYYY-MM-DD dddd', ' YYYY-MM-DD', 'YYYY,MM,DD', 'YY-MM-DD'] as $format) {
            try {
                new GanttDateFormat($format);
                $this->fail('Expected an InvalidArgumentException for '.$format);
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testTheAxisWritesADateWithD3Directives(): void
    {
        $time = GanttTime::of(2026, 1, 5, 21, 7, 3, 42);

        $this->assertSame('2026-01-05', (new GanttAxisFormat())->format($time));
        $this->assertSame('2026 26 01 January Jan 05  5 005 Mon Monday 21 09 PM 07 03 042 %', (new GanttAxisFormat('%Y %y %m %B %b %d %e %j %a %A %H %I %p %M %S %L %%'))->format($time));
        $this->assertSame('5  5 05 1', (new GanttAxisFormat('%-d %_d %0e %-m'))->format($time));
        $this->assertSame('12 AM', (new GanttAxisFormat('%I %p'))->format(GanttTime::of(2026, 1, 5)));
        $this->assertSame('2026', (new GanttAxisFormat('%Y'))->format(GanttTime::of(12026, 1, 5)), 'd3 writes the year modulo 10000.');
        foreach (['%Q', '50%', 'week #%U', '', '%d;'] as $format) {
            try {
                new GanttAxisFormat($format);
                $this->fail('Expected an InvalidArgumentException for '.$format);
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testATickIntervalIsACountOfAUnit(): void
    {
        $this->assertSame('2week', GanttTickInterval::fromMermaid('2week')->toMermaid());
        foreach ([static fn () => GanttTickInterval::fromMermaid('0day'), static fn () => GanttTickInterval::fromMermaid('1year'), static fn () => new GanttTickInterval(1, 'days')] as $make) {
            try {
                $make();
                $this->fail('Expected an InvalidArgumentException.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
