<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Gantt;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Gantt\GanttChart;
use Atelier\Diagram\Gantt\GanttChartBuilder;
use Atelier\Diagram\Gantt\GanttDateFormat;
use Atelier\Diagram\Gantt\GanttDuration;
use Atelier\Diagram\Gantt\GanttEnd;
use Atelier\Diagram\Gantt\GanttSchedule;
use Atelier\Diagram\Gantt\GanttSection;
use Atelier\Diagram\Gantt\GanttStart;
use Atelier\Diagram\Gantt\GanttTag;
use Atelier\Diagram\Gantt\GanttTask;
use Atelier\Diagram\Gantt\GanttTaskException;
use Atelier\Diagram\Gantt\GanttTime;
use Atelier\Diagram\Model\Title;
use Atelier\Diagram\Parser\GanttChartParser;
use Atelier\Diagram\Parser\MermaidParser;
use Atelier\Diagram\Renderer\Markdown\GanttChartSerializer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(GanttChart::class)]
#[CoversClass(GanttChartBuilder::class)]
#[CoversClass(GanttSchedule::class)]
#[CoversClass(GanttTaskException::class)]
#[CoversClass(GanttSection::class)]
#[CoversClass(GanttTask::class)]
#[CoversClass(GanttStart::class)]
#[CoversClass(GanttEnd::class)]
#[CoversClass(GanttChartParser::class)]
#[CoversClass(GanttChartSerializer::class)]
final class GanttChartTest extends TestCase
{
    private const string RELEASE = <<<'MERMAID'
        gantt
            title Release plan
            dateFormat YYYY-MM-DD
            axisFormat %b %d
            tickInterval 1week
            todayMarker off
            Kickoff           :milestone, 2026-01-05, 0d
            section Design
            Research          :done, research, 2026-01-05, 10d
            Prototype         :active, proto, after research, 2w
            section Build
            API               :crit, api, after proto, 3w
            Client            :client, after proto, 25d
            Docs              :8d
            section Launch
            Beta              :beta, after api client, until release
            Release           :milestone, release, 2026-03-16, 0d
        MERMAID;

    public function testAChartIsPlacedInTimeAsMermaidPlacesIt(): void
    {
        $chart = (new GanttChartParser())->parse(self::RELEASE);

        $this->assertSame(['', 'Design', 'Build', 'Launch'], array_map(static fn (GanttSection $section): string => $section->title, $chart->sections));
        $this->assertSame([
            'Kickoff' => ['2026-01-05', '2026-01-05'],
            'Research' => ['2026-01-05', '2026-01-15'],
            'Prototype' => ['2026-01-15', '2026-01-29'],
            'API' => ['2026-01-29', '2026-02-19'],
            'Client' => ['2026-01-29', '2026-02-23'],
            'Docs' => ['2026-02-23', '2026-03-03'],
            'Beta' => ['2026-02-23', '2026-03-16'],
            'Release' => ['2026-03-16', '2026-03-16'],
        ], self::dates($chart));
        $this->assertSame([GanttTag::Crit], $chart->sections[2]->tasks[0]->tags);
        $this->assertTrue($chart->sections[0]->tasks[0]->has(GanttTag::Milestone));
    }

    public function testAChartIsWrittenBackTheSame(): void
    {
        $mermaid = Diagram::fromMermaid(self::RELEASE)->toMermaid();

        $this->assertSame(<<<'MERMAID'
            gantt
                title Release plan
                dateFormat YYYY-MM-DD
                axisFormat %b %d
                tickInterval 1week
                Kickoff : milestone, 2026-01-05, 0d
                section Design
                Research : done, research, 2026-01-05, 10d
                Prototype : active, proto, after research, 2w
                section Build
                API : crit, api, after proto, 3w
                Client : client, after proto, 25d
                Docs : 8d
                section Launch
                Beta : beta, after api client, until release
                Release : milestone, release, 2026-03-16, 0d

            MERMAID, $mermaid);
        $this->assertSame($mermaid, Diagram::fromMermaid($mermaid)->toMermaid());
    }

    public function testATaskReferredToLaterIsPlacedInALaterPass(): void
    {
        // Only a task without an id counts towards the implicit `taskN` ids: "Third" is task1.
        $chart = (new GanttChartParser())->parse("gantt\n    First : first, after second, 2d\n    Second : second, 2026-01-05, 3d\n    Third : 2026-01-12, 1d\n    Fourth : fourth, after task1, 1d\n");

        $this->assertSame(['First' => ['2026-01-08', '2026-01-10'], 'Second' => ['2026-01-05', '2026-01-08'], 'Third' => ['2026-01-12', '2026-01-13'], 'Fourth' => ['2026-01-13', '2026-01-14']], self::dates($chart));
    }

    public function testAnAfterWithATaskNotYetPlacedTakesTheOthersAsMermaidDoes(): void
    {
        // In the first pass, "late" has no end yet; Mermaid keeps "early" and never looks again.
        $chart = (new GanttChartParser())->parse("gantt\n    Early : early, 2026-01-01, 2d\n    Both : both, after early late, 1d\n    Late : late, 2026-01-10, 5d\n");

        $this->assertSame(['2026-01-03', '2026-01-04'], self::dates($chart)['Both']);
    }

    public function testDateFormatAppliesToEveryTaskAndKeywordsReadInAnyCase(): void
    {
        $chart = (new MermaidParser())->parse("gantt\n    SECTION Morning\n    Standup : 05/01/2026 09:00, 15m\n    Section Afternoon\n    Review : 05/01/2026 14:00, 1h\n    DateFormat DD/MM/YYYY HH:mm\n");

        $this->assertInstanceOf(GanttChart::class, $chart);
        $this->assertSame('DD/MM/YYYY HH:mm', $chart->dateFormat->format);
        $this->assertSame(['Morning', 'Afternoon'], array_map(static fn (GanttSection $section): string => $section->title, $chart->sections));
        $this->assertStringContainsString("    Standup : 05/01/2026 09:00, 15m\n", (new GanttChartSerializer())->serialize($chart));
    }

    public function testATaskMayStartWithAWordMermaidReadsAsAStatementOnlyBeforeADay(): void
    {
        $source = "gantt\n    dateFormat YYYY-MM-DD\n    Weekend party : 2026-01-05, 1d\n    Weekday standup : 1d\n    Sections review : 1d\n";
        $chart = (new GanttChartParser())->parse($source);

        $this->assertSame(['Weekend party', 'Weekday standup', 'Sections review'], array_map(static fn (GanttTask $task): string => $task->label, $chart->tasks()));
        $this->assertSame($source, (new GanttChartSerializer())->serialize($chart));
    }

    public function testATagWrittenTwiceIsOneTag(): void
    {
        $chart = (new GanttChartParser())->parse("gantt\n    A : crit, crit, 2026-01-05, 1d\n");

        $this->assertSame([GanttTag::Crit], $chart->sections[0]->tasks[0]->tags);
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function rejected(): iterable
    {
        yield 'another header' => ["gantt chart\n    A : 2026-01-05, 1d\n", 1, 'Expected "gantt"'];
        yield 'no task' => ["gantt\n    title Empty\n", 1, 'Gantt chart must contain at least one task'];
        yield 'an empty section' => ["gantt\n    section Empty\n    section Full\n    A : 2026-01-05, 1d\n", 1, 'Gantt section "Empty" must contain at least one task'];
        yield 'excluded days' => ["gantt\n    excludes weekends\n    A : 2026-01-05, 1d\n", 2, 'Unsupported gantt chart syntax'];
        yield 'a statement with a colon' => ["gantt\n    todayMarker stroke:#f00\n    A : 2026-01-05, 1d\n", 2, 'Unsupported gantt chart syntax'];
        yield 'a vertical marker' => ["gantt\n    A : vert, 2026-01-05, 1d\n", 2, 'Unsupported gantt chart syntax'];
        yield 'four items' => ["gantt\n    A : a, 2026-01-05, 1d, 2d\n", 2, 'Gantt task takes an end, a start and an end, or an id, a start and an end'];
        yield 'tags only' => ["gantt\n    A : crit, done\n", 2, 'Gantt task takes an end'];
        yield 'a start in another format' => ["gantt\n    A : 05/01/2026, 1d\n", 2, 'Gantt task start "05/01/2026" is neither "after" a task nor a date in the "YYYY-MM-DD" format'];
        yield 'an end that is no duration' => ["gantt\n    A : 2026-01-05, soon\n", 2, 'Gantt task end "soon" is neither "until" a task'];
        yield 'an id that is a tag' => ["gantt\n    A : a b, 2026-01-05, 1d\n", 2, 'Gantt task id "a b" must match'];
        yield 'the first task after nothing' => ["gantt\n    A : 1d\n", 2, 'starts when the task before it ends, but it is the first task'];
        yield 'an unknown reference' => ["gantt\n    A : after nowhere, 1d\n", 2, 'Gantt task "A" refers to unknown task "nowhere"'];
        yield 'a cycle' => ["gantt\n    A : a, after b, 1d\n    B : b, after a, 1d\n", 2, 'Gantt task "A" cannot be placed in time'];
        yield 'an end before the start' => ["gantt\n    dateFormat YYYY-MM-DD\n    A : 2026-01-05, 2026-01-01\n", 3, 'Gantt task "A" ends before it starts'];
        yield 'an id taken twice' => ["gantt\n    A : 2026-01-05, 1d\n    B : task1, 2026-01-05, 1d\n", 3, 'Duplicate gantt task id "task1"'];
        yield 'an end date without a dateFormat' => ["gantt\n    A : 2026-01-05, 2026-01-08\n", 2, 'Gantt task end "2026-01-08" is a date, which Mermaid reads only after a dateFormat line'];
        yield 'a label Mermaid reads as a comment' => ["gantt\n    5% rollout : 2026-01-05, 3d\n", 2, 'Unsupported gantt chart syntax'];
        yield 'an HTML entity' => ["gantt\n    Fix #12; : 2026-01-05, 3d\n", 2, 'Mermaid reads "#name;" as an HTML entity'];
        yield 'days past the last JavaScript date' => ["gantt\n    A : 2026-01-05, 200000000000d\n", 2, 'Gantt task "A" lasts past the year 275760'];
        yield 'months past the last JavaScript date' => ["gantt\n    A : 2026-01-05, 99999999999999M\n", 2, 'Gantt task "A" lasts past the year 275760'];
        yield 'milliseconds just past the last JavaScript date' => ["gantt\n    A : 2026-01-05, 8639000000000000ms\n", 2, 'Gantt task "A" lasts past the year 275760'];
        yield 'a tick interval followed by spaces' => ["gantt\n    tickInterval 1week \n    A : 2026-01-05, 3d\n", 2, 'Mermaid ignores a tickInterval followed by spaces'];
        yield 'a tick interval after two spaces' => ["gantt\n    tickInterval  1week\n    A : 2026-01-05, 3d\n", 2, 'Gantt tick interval " 1week"'];
        yield 'ids split by a tab' => ["gantt\n    a : a, 2026-01-05, 3d\n    b : b, 2026-01-05, 9d\n    c : after a\tb, 1d\n", 4, "Gantt task id \"a\tb\" must match"];
        yield 'a year dayjs reads as 19xx' => ["gantt\n    A : 0050-01-01, 9d\n", 2, 'Gantt task start "0050-01-01" is neither'];
        yield 'a date format without a day' => ["gantt\n    dateFormat YYYY-MM\n    A : 2026-01, 1d\n", 2, 'must name the year, the month and the day'];
    }

    #[DataProvider('rejected')]
    public function testWhatMermaidWouldNotDrawTheSameIsRejectedAtItsLine(string $source, int $lineNumber, string $message): void
    {
        try {
            (new GanttChartParser())->parse($source);
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame($lineNumber, $exception->getLineNumber());
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }

    public function testAChartWithoutDateFormatIsWrittenWithoutOne(): void
    {
        $source = "gantt\n    A : 2026-01-05, 3d\n    Fix #12 : 5d\n";
        $chart = (new GanttChartParser())->parse($source);

        $this->assertNull($chart->dateFormat);
        $this->assertSame(['A' => ['2026-01-05', '2026-01-08'], 'Fix #12' => ['2026-01-08', '2026-01-13']], self::dates($chart));
        $this->assertSame($source, (new GanttChartSerializer())->serialize($chart));
    }

    public function testTheTitleMayComeFromTheFrontmatter(): void
    {
        $chart = (new GanttChartParser())->parse("---\ntitle: From the frontmatter\n---\ngantt\n    A : 2026-01-05, 1d\n");

        $this->assertSame('From the frontmatter', $chart->title?->text);
    }

    public function testAParserNeedsAHeader(): void
    {
        $this->expectException(ParseException::class);

        (new GanttChartParser())->parse('');
    }

    public function testLenientModeDropsWhatOnlyChangesTheLook(): void
    {
        $result = Diagram::tryFromMermaid("gantt\n    A : a, 2026-01-05, 1d\n    click a href \"https://example.com\"\n    todayMarker stroke-width:5px\n    topAxis\n    CLICK a call f()\n    TodayMarker OFF\n    TopAxis\n    todayMarker off\n", strict: false);

        $this->assertTrue($result->isSuccess());
        $this->assertSame([3, 4, 5, 6, 7, 8], array_map(static fn ($warning): int => $warning->lineNumber(), $result->getWarnings()), 'Keywords read in any case; only "off" hides the today line.');
        $this->assertTrue(Diagram::tryFromMermaid("gantt\n    excludes weekends\n    A : 2026-01-05, 1d\n", strict: false)->isFailure(), 'Excluded days move dates.');
    }

    public function testTheBuilderTakesStringsDatesAndModelObjects(): void
    {
        $chart = Diagram::gantt()
            ->title('Built')
            ->dateFormat('YYYY-MM-DD HH:mm')
            ->axisFormat('%H:%M')
            ->tickInterval('1hour')
            ->task('Setup', new \DateTimeImmutable('2026-01-05 09:00 UTC'), new GanttDuration(30, 'm'), id: 'setup')
            ->section('Talks')
            ->task('Keynote', null, '2026-01-05 10:30', tags: [GanttTag::Crit, GanttTag::Active])
            ->task('Panel', GanttStart::after('setup'), GanttEnd::until('task2'))
            ->task('Lunch', '2026-01-05 12:00', new \DateTimeImmutable('2026-01-05 13:00 UTC'))
            ->task('Wrap-up', GanttStart::at(new \DateTimeImmutable('2026-01-05 13:00 UTC')), GanttEnd::at(new \DateTimeImmutable('2026-01-05 13:15 UTC')))
            ->build();

        $this->assertSame(['Setup' => ['2026-01-05 09:00', '2026-01-05 09:30'], 'Keynote' => ['2026-01-05 09:30', '2026-01-05 10:30'], 'Panel' => ['2026-01-05 09:30', '2026-01-05 09:30'], 'Lunch' => ['2026-01-05 12:00', '2026-01-05 13:00'], 'Wrap-up' => ['2026-01-05 13:00', '2026-01-05 13:15']], self::dates($chart, 'Y-m-d H:i'));
        $this->assertSame(<<<'MERMAID'
            gantt
                title Built
                dateFormat YYYY-MM-DD HH:mm
                axisFormat %H:%M
                tickInterval 1hour
                Setup : setup, 2026-01-05 09:00, 30m
                section Talks
                Keynote : crit, active, 2026-01-05 10:30
                Panel : after setup, until task2
                Lunch : 2026-01-05 12:00, 2026-01-05 13:00
                Wrap-up : 2026-01-05 13:00, 2026-01-05 13:15

            MERMAID, (new GanttChartSerializer())->serialize($chart));
        $this->assertStringContainsString('<svg', Diagram::of($chart)->toSvg());
    }

    public function testATaskWithAnIdStartsAfterTheTaskBeforeWhenWritten(): void
    {
        $chart = (new GanttChartBuilder())->task('A', '2026-01-05', '1d')->task('B', null, '2d', id: 'b')->task('C', null, '1d', id: 'c')->build();

        $this->assertStringContainsString("    B : b, after task1, 2d\n    C : c, after b, 1d\n", (new GanttChartSerializer())->serialize($chart));
    }

    public function testTheBuilderNeedsATaskInEverySection(): void
    {
        foreach ([
            'Gantt chart must contain at least one task.' => static fn (): GanttChart => (new GanttChartBuilder())->build(),
            'Gantt section "Empty" must contain at least one task.' => static fn (): GanttChart => (new GanttChartBuilder())->section('Empty')->build(),
            'Gantt section title must be non-empty.' => static fn (): GanttChartBuilder => (new GanttChartBuilder())->section(' '),
        ] as $message => $build) {
            try {
                $build();
                $this->fail('Expected an InvalidArgumentException.');
            } catch (InvalidArgumentException $exception) {
                $this->assertSame($message, $exception->getMessage());
            }
        }
    }

    public function testTheModelChecksWhatTheParserChecks(): void
    {
        $task = new GanttTask('A', GanttStart::at(new \DateTimeImmutable('2026-01-05 UTC')), GanttEnd::lasting(new GanttDuration(1, 'd')));
        foreach ([
            'Gantt chart must contain at least one task.' => static fn (): GanttChart => new GanttChart([]),
            'Only the first gantt section may be unnamed.' => static fn (): GanttChart => new GanttChart([new GanttSection('A', [$task]), new GanttSection('', [$task])]),
            'Gantt section title " A" must be on one line, without surrounding spaces.' => static fn (): GanttSection => new GanttSection(' A', [$task]),
            'Gantt section "A" must contain at least one task.' => static fn (): GanttSection => new GanttSection('A', []),
            "Gantt task label \"A\nB\" must be non-empty, on one line, without surrounding spaces." => static fn (): GanttTask => new GanttTask("A\nB", $task->start, $task->end),
            'Gantt task id "crit" must match' => static fn (): GanttTask => new GanttTask('A', $task->start, $task->end, 'crit'),
            'Gantt task "A" has the same tag twice.' => static fn (): GanttTask => new GanttTask('A', $task->start, $task->end, tags: [GanttTag::Done, GanttTag::Done]),
            'Gantt task id "vert" must match' => static fn (): GanttStart => GanttStart::after('vert'),
            'Gantt task "A" ends on a date, which Mermaid reads only after a dateFormat line' => static fn (): GanttChart => new GanttChart([new GanttSection('', [new GanttTask('A', $task->start, GanttEnd::at(new \DateTimeImmutable('2026-01-08 UTC')))])]),
        ] as $message => $build) {
            try {
                $build();
                $this->fail('Expected an InvalidArgumentException for: '.$message);
            } catch (InvalidArgumentException $exception) {
                $this->assertStringStartsWith($message, $exception->getMessage());
            }
        }
    }

    public function testWhatMermaidWouldReadOtherwiseIsNeverWritten(): void
    {
        $start = GanttStart::at(new \DateTimeImmutable('2026-01-05 10:00 UTC'));
        $end = GanttEnd::lasting(new GanttDuration(1, 'd'));
        foreach ([
            'label of task "Step 1: plan" holds a colon' => new GanttChart([new GanttSection('', [new GanttTask('Step 1: plan', GanttStart::at(new \DateTimeImmutable('2026-01-05 UTC')), $end)])]),
            'label of task "Section B" holds a colon or an entity such as "#35;", or starts as a Mermaid statement or comment' => new GanttChart([new GanttSection('', [new GanttTask('Section B', GanttStart::at(new \DateTimeImmutable('2026-01-05 UTC')), $end)])]),
            'a date of task "A" has a part the date format "YYYY-MM-DD" does not write' => new GanttChart([new GanttSection('', [new GanttTask('A', $start, $end)])]),
            'label of task "5% rollout" holds a colon or an entity' => new GanttChart([new GanttSection('', [new GanttTask('5% rollout', GanttStart::at(new \DateTimeImmutable('2026-01-05 UTC')), $end)])]),
            'label of task "Fix #12;" holds a colon or an entity' => new GanttChart([new GanttSection('', [new GanttTask('Fix #12;', GanttStart::at(new \DateTimeImmutable('2026-01-05 UTC')), $end)])]),
            'title of section "Fix #12;" contains an entity' => new GanttChart([new GanttSection('Fix #12;', [new GanttTask('A', GanttStart::at(new \DateTimeImmutable('2026-01-05 UTC')), $end)])]),
            'title contains a line break or an entity' => new GanttChart([new GanttSection('', [new GanttTask('A', GanttStart::at(new \DateTimeImmutable('2026-01-05 UTC')), $end)])], new Title('Fix #12;')),
            'title contains a line break' => new GanttChart([new GanttSection('', [new GanttTask('A', GanttStart::at(new \DateTimeImmutable('2026-01-05 UTC')), $end)])], new Title("Two\nlines")),
        ] as $message => $chart) {
            try {
                (new GanttChartSerializer())->serialize($chart);
                $this->fail('Expected an InvalidArgumentException for: '.$message);
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString($message, $exception->getMessage());
            }
        }
    }

    public function testEndsAreReadInTheOrderMermaidTriesThem(): void
    {
        $format = new GanttDateFormat();

        $this->assertSame(['b', 'c'], GanttEnd::read('until b c', $format)->until);
        $this->assertSame('2026-01-06', GanttEnd::read('2026-01-06', $format)->date?->format('Y-m-d'));
        $this->assertSame('2w', GanttEnd::read('2w', $format)->duration?->toMermaid());
        $this->assertSame('2w', GanttEnd::read('2w', null)->duration?->toMermaid());
        $this->assertSame(['b'], GanttEnd::read('until b', null)->until);
        $this->assertSame('2026-01-05', GanttStart::read('2026-01-05', null)->date?->format('Y-m-d'), 'Without a format, Mermaid reads a start as an ISO date.');
        try {
            GanttEnd::read('soon', null);
            $this->fail('Expected an InvalidArgumentException.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('a date in the "YYYY-MM-DD" format', $exception->getMessage());
        }
        $this->assertSame(['a', 'b'], GanttStart::read('after a  b', $format)->after);
        $this->assertFalse(GanttStart::read('2026-01-05', $format)->isPrevious());
        $this->assertTrue(GanttStart::previous()->isPrevious());
    }

    /**
     * @return array<string, array{string, string}>
     */
    private static function dates(GanttChart $chart, string $format = 'Y-m-d'): array
    {
        $schedule = GanttSchedule::of($chart);
        $dates = [];
        foreach ($schedule->tasks as $position => $task) {
            $dates[$task->label] = [GanttTime::fromMilliseconds($schedule->starts[$position])->format($format), GanttTime::fromMilliseconds($schedule->ends[$position])->format($format)];
        }

        return $dates;
    }
}
