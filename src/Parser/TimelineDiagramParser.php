<?php

declare(strict_types=1);

namespace Atelier\Diagram\Parser;

use Atelier\Diagram\Parser\Support\HeaderMatch;
use Atelier\Diagram\Parser\Support\HeaderParser;
use Atelier\Diagram\Parser\Support\LineParserRunner;
use Atelier\Diagram\Parser\Support\ParseErrors;
use Atelier\Diagram\Parser\Support\ParserInputLimits;
use Atelier\Diagram\Parser\Support\ParserValues;
use Atelier\Diagram\Parser\Support\SectionContentTracker;
use Atelier\Diagram\Parser\Support\StatementMatcher;
use Atelier\Diagram\Parser\Support\StatementRule;
use Atelier\Diagram\Parser\Support\StatementRules;
use Atelier\Diagram\Timeline\TimelineDiagram;
use Atelier\Diagram\Timeline\TimelineDiagramBuilder;

/**
 * Parses Mermaid timelines:
 *
 *     timeline
 *         title History of social media
 *         section 2000s
 *             2002 : LinkedIn
 *             2004 : Facebook : Google
 *                  : Flickr
 *
 * A line is a time period followed by its events; a line that starts with
 * `:` adds events to the period above. Sections are optional.
 *
 * @implements MermaidDiagramParserInterface<TimelineDiagram>
 */
final class TimelineDiagramParser implements MermaidDiagramParserInterface
{
    private const string TITLE = 'timeline.title';
    private const string SECTION = 'timeline.section';
    private const string EVENT = 'timeline.event';
    private const string CONTINUATION = 'timeline.continuation';

    public function parse(string $source, ?ParserInputLimits $limits = null, ?HeaderMatch $header = null): TimelineDiagram
    {
        [$source, $header] = HeaderParser::resolve($source, $limits, $header);
        $builder = new TimelineDiagramBuilder();
        if (null !== $header?->title) {
            $builder->title($header->title);
        }
        $sections = new SectionContentTracker('Timeline section "%s" must contain at least one event.');
        $runner = LineParserRunner::exact(['timeline'], '"timeline"');
        $period = null;

        return $runner->parseWithHeader(
            $source,
            $builder,
            function (TimelineDiagramBuilder $builder, Line $line) use ($sections, &$period): void {
                $this->parseLine($builder, $line, $sections, $period);
            },
            static fn (TimelineDiagramBuilder $builder): TimelineDiagram => $builder->build(),
            $header,
            static function (TimelineDiagramBuilder $_builder, Line $_header) use ($sections): void {
                $sections->assertClosed();
            },
            $limits,
        );
    }

    private function parseLine(TimelineDiagramBuilder $builder, Line $line, SectionContentTracker $sections, ?string &$period): void
    {
        $matcher = new StatementMatcher($line);

        if (null !== $match = $matcher->matchRule(self::rule(self::TITLE, '/^title\s+(.+)$/'))) {
            $builder->title(ParserValues::nonEmptyLabel($line, $match->get(1), 'Timeline title'));

            return;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::SECTION, '/^section\s+(.+)$/'))) {
            $title = ParserValues::nonEmptyLabel($line, self::breaks($match->get(1)), 'Timeline section');
            $sections->begin($line, $title);
            $builder->section($title);
            $period = null;

            return;
        }

        // `: event` continues the time period of the line above.
        if (null !== $match = $matcher->matchRule(self::rule(self::CONTINUATION, '/^:\s+(.+)$/'))) {
            if (null === $period) {
                throw ParseErrors::syntax($line, 'Timeline event must follow a time period');
            }
            $this->events($builder, $line, $period, $match->get(1));
            $sections->touch();

            return;
        }

        // Mermaid order: the time period, then one event or more. A period
        // holds no colon; an event may, when no space follows it (`10:30`).
        if (null !== $match = $matcher->matchRule(self::rule(self::EVENT, '/^([^:#]+?)\s*:\s+(.+)$/'))) {
            $period = ParserValues::nonEmptyLabel($line, self::breaks($match->get(1)), 'Timeline time period');
            $this->events($builder, $line, $period, $match->get(2));
            $sections->touch();

            return;
        }

        throw ParseErrors::unsupported($line, 'timeline diagram');
    }

    /**
     * Adds one event per label, labels being separated by a colon and a
     * space, all under the same time period.
     */
    private function events(TimelineDiagramBuilder $builder, Line $line, string $period, string $labels): void
    {
        foreach (preg_split('/\s*:(?:\s+|$)/', $labels) ?: [$labels] as $label) {
            $builder->event(ParserValues::nonEmptyLabel($line, self::breaks($label), 'Timeline event'), $period);
        }
    }

    /**
     * Mermaid's timeline breaks a section, a period or an event at the
     * exact `<br>`, and draws any other spelling as text.
     */
    private static function breaks(string $text): string
    {
        return (string) preg_replace('/[ \t]*<br>[ \t]*/', "\n", $text);
    }

    private static function rule(string $name, string $pattern): StatementRule
    {
        return StatementRules::get($name, $pattern);
    }
}
