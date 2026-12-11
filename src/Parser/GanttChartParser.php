<?php

declare(strict_types=1);

namespace Atelier\Diagram\Parser;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Gantt\GanttChart;
use Atelier\Diagram\Gantt\GanttChartBuilder;
use Atelier\Diagram\Gantt\GanttTag;
use Atelier\Diagram\Gantt\GanttTaskException;
use Atelier\Diagram\Parser\Support\HeaderMatch;
use Atelier\Diagram\Parser\Support\HeaderParser;
use Atelier\Diagram\Parser\Support\ParseErrors;
use Atelier\Diagram\Parser\Support\ParserInputLimits;
use Atelier\Diagram\Parser\Support\ParserValues;
use Atelier\Diagram\Parser\Support\StatementMatcher;
use Atelier\Diagram\Parser\Support\StatementRule;
use Atelier\Diagram\Parser\Support\StatementRules;

/**
 * Parses Mermaid gantt charts:
 *
 *     gantt
 *         title Release
 *         dateFormat YYYY-MM-DD
 *         section Design
 *         Research  :done, research, 2026-01-05, 10d
 *         Prototype :active, after research, 2w
 *         section Build
 *         API       :3w
 *
 * A task is a label, a colon, then its tags (`active`, `done`, `crit`,
 * `milestone`), and one, two or three items: the end; the start and the
 * end; or an id, the start and the end. Keywords read in any case, as the
 * Mermaid lexer reads them, and `dateFormat` applies to every task wherever
 * it is written. `excludes`, `includes`, `weekend`, `weekday`,
 * `inclusiveEndDates` and the `vert` tag move dates and are rejected;
 * `todayMarker off` is read, since no today line is ever drawn. Without a
 * `dateFormat` line, as in Mermaid, a start is read as `YYYY-MM-DD` and an
 * end cannot be a date.
 *
 * @implements MermaidDiagramParserInterface<GanttChart>
 */
final class GanttChartParser implements MermaidDiagramParserInterface
{
    private const string HEADER = 'gantt.header';
    private const string TITLE = 'gantt.title';
    private const string DATE_FORMAT = 'gantt.date_format';
    private const string AXIS_FORMAT = 'gantt.axis_format';
    private const string TICK_INTERVAL = 'gantt.tick_interval';
    private const string TODAY_MARKER = 'gantt.today_marker';
    private const string SECTION = 'gantt.section';
    private const string TASK = 'gantt.task';

    public function parse(string $source, ?ParserInputLimits $limits = null, ?HeaderMatch $header = null): GanttChart
    {
        // Mermaid has no default dateFormat.
        $builder = (new GanttChartBuilder())->dateFormat(null);
        [$source, $header] = HeaderParser::resolve($source, $limits, $header);
        if (null === $header) {
            throw ParseErrors::cannotDetectDiagramType();
        }
        if (null !== $header->title) {
            $builder->title($header->title);
        }
        $headerLine = $header->line;
        if (null === StatementMatcher::for($headerLine)->matchRule(self::rule(self::HEADER, '/^gantt$/'))) {
            throw ParseErrors::expectedHeader($headerLine, '"gantt"');
        }

        // Sections and tasks wait for the last dateFormat, which applies to every task.
        /** @var list<array{Line, \Closure(): void}> $deferred */
        $deferred = [];
        /** @var list<Line> $taskLines */
        $taskLines = [];
        $raw = preg_split('/\r\n|\r|\n/', $source) ?: [];
        foreach (new LineStream($source, $limits, $header->nextOffset, $headerLine->number + 1) as $line) {
            // Mermaid keeps the spaces after a tickInterval, then cannot read it and draws its default ticks.
            if (1 === preg_match('/^tickInterval\s/i', $line->content) && 1 === preg_match('/\s$/', $raw[$line->number - 1] ?? '')) {
                throw ParseErrors::syntax($line, 'Mermaid ignores a tickInterval followed by spaces');
            }
            try {
                $this->parseLine($builder, $line, $deferred, $taskLines);
            } catch (InvalidArgumentException $exception) {
                throw ParseErrors::wrap($line, $exception);
            }
        }
        foreach ($deferred as [$line, $apply]) {
            try {
                $apply();
            } catch (InvalidArgumentException $exception) {
                throw ParseErrors::wrap($line, $exception);
            }
        }

        try {
            return $builder->build();
        } catch (GanttTaskException $exception) {
            // A task that cannot be placed in time is reported at its own line.
            throw ParseErrors::wrap($taskLines[$exception->position] ?? $headerLine, $exception);
        } catch (InvalidArgumentException $exception) {
            throw ParseErrors::wrap($headerLine, $exception);
        }
    }

    /**
     * @param list<array{Line, \Closure(): void}> $deferred
     * @param list<Line>                          $taskLines
     */
    private function parseLine(GanttChartBuilder $builder, Line $line, array &$deferred, array &$taskLines): void
    {
        $matcher = StatementMatcher::for($line);
        if (1 === preg_match(GanttChart::MERMAID_ENTITY, $line->content)) {
            throw ParseErrors::syntax($line, 'Mermaid reads "#name;" as an HTML entity in a gantt chart');
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::TITLE, '/^title\s+(.+)$/i'))) {
            $builder->title(ParserValues::nonEmpty($line, $match->get(1), 'Gantt title'));

            return;
        }
        if (null !== $match = $matcher->matchRule(self::rule(self::DATE_FORMAT, '/^dateFormat\s+([^#;]+)$/i'))) {
            $builder->dateFormat(trim($match->get(1)));

            return;
        }
        if (null !== $match = $matcher->matchRule(self::rule(self::AXIS_FORMAT, '/^axisFormat\s+([^#;]+)$/i'))) {
            $builder->axisFormat(trim($match->get(1)));

            return;
        }
        // Mermaid takes everything after "tickInterval" and one space, and ignores what it cannot read.
        if (null !== $match = $matcher->matchRule(self::rule(self::TICK_INTERVAL, '/^tickInterval\s([^#;]+)$/i'))) {
            $builder->tickInterval($match->get(1));

            return;
        }
        if (null !== $matcher->matchRule(self::rule(self::TODAY_MARKER, '/^(?i:todayMarker)\soff$/'))) {
            return;
        }
        if (null !== $match = $matcher->matchRule(self::rule(self::SECTION, '/^section\s+(.+)$/i'))) {
            $title = trim($match->get(1));
            $deferred[] = [$line, static function () use ($builder, $title): void {
                $builder->section($title);
            }];

            return;
        }

        $match = 1 === preg_match(GanttChart::MERMAID_STATEMENT, $line->content) ? null : $matcher->matchRule(self::rule(self::TASK, '/^([^:]+):([^#;]+)$/'));
        if (null === $match) {
            throw ParseErrors::unsupported($line, 'gantt chart');
        }

        $label = trim($match->get(1));
        $items = explode(',', $match->get(2));
        $tags = [];
        while (1 === preg_match('/^\s*(active|done|crit|milestone|vert)\s*$/', $items[0] ?? '', $tag)) {
            $tags[] = GanttTag::tryFrom($tag[1]) ?? throw ParseErrors::unsupported($line, 'gantt chart');
            array_shift($items);
        }
        $items = array_map(trim(...), $items);
        [$id, $start, $end] = match (\count($items)) {
            1 => [null, null, $items[0]],
            2 => [null, $items[0], $items[1]],
            3 => $items,
            default => throw ParseErrors::syntax($line, 'Gantt task takes an end, a start and an end, or an id, a start and an end'),
        };
        $tags = array_values(array_unique($tags, \SORT_REGULAR));
        $taskLines[] = $line;
        $deferred[] = [$line, static function () use ($builder, $label, $id, $start, $end, $tags): void {
            $builder->task($label, $start, $end, $id, $tags);
        }];
    }

    private static function rule(string $name, string $pattern): StatementRule
    {
        return StatementRules::get($name, $pattern);
    }
}
