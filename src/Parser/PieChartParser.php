<?php

declare(strict_types=1);

namespace Atelier\Diagram\Parser;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Parser\Support\HeaderMatch;
use Atelier\Diagram\Parser\Support\HeaderParser;
use Atelier\Diagram\Parser\Support\ParseErrors;
use Atelier\Diagram\Parser\Support\ParserInputLimits;
use Atelier\Diagram\Parser\Support\ParserValues;
use Atelier\Diagram\Parser\Support\StatementMatcher;
use Atelier\Diagram\Parser\Support\StatementRule;
use Atelier\Diagram\Parser\Support\StatementRules;
use Atelier\Diagram\Pie\PieChart;
use Atelier\Diagram\Pie\PieChartBuilder;

/**
 * Parses Mermaid pie charts:
 *
 *     pie showData
 *         title Pets adopted by volunteers
 *         "Dogs" : 386
 *         "Cats" : 85.5
 *
 * `showData` and the title may follow `pie` on the header line. A slice is
 * a quoted label, a colon and a number written as Mermaid reads it: `42`,
 * `0` or `42.5`, never `.5` or `1e3`. A value below zero is rejected.
 *
 * @implements MermaidDiagramParserInterface<PieChart>
 */
final class PieChartParser implements MermaidDiagramParserInterface
{
    private const string HEADER = 'pie.header';
    private const string TITLE = 'pie.title';
    private const string SLICE = 'pie.slice';

    public function parse(string $source, ?ParserInputLimits $limits = null, ?HeaderMatch $header = null): PieChart
    {
        $builder = new PieChartBuilder();
        [$source, $header] = HeaderParser::resolve($source, $limits, $header);
        if (null === $header) {
            throw ParseErrors::cannotDetectDiagramType();
        }
        if (null !== $header->title) {
            $builder->title($header->title);
        }
        $headerLine = $header->line;

        $match = StatementMatcher::for($headerLine)->matchRule(self::rule(self::HEADER, '/^pie(\s+showData)?(?:\s+title\s+(.+))?$/'));
        if (null === $match) {
            throw ParseErrors::expectedHeader($headerLine, '"pie", "pie showData" or "pie title Text"');
        }
        $builder->showData('' !== ($match->optional(1) ?? ''));
        $title = $match->optional(2) ?? '';
        if ('' !== $title) {
            $builder->title($title);
        }

        foreach (new LineStream($source, $limits, $header->nextOffset, $headerLine->number + 1) as $line) {
            try {
                $this->parseLine($builder, $line);
            } catch (InvalidArgumentException $exception) {
                throw ParseErrors::wrap($line, $exception);
            }
        }

        try {
            return $builder->build();
        } catch (InvalidArgumentException $exception) {
            throw ParseErrors::wrap($headerLine, $exception);
        }
    }

    private function parseLine(PieChartBuilder $builder, Line $line): void
    {
        $matcher = StatementMatcher::for($line);

        if (null !== $match = $matcher->matchRule(self::rule(self::TITLE, '/^title\s+(.+)$/'))) {
            $builder->title(ParserValues::nonEmpty($line, $match->get(1), 'Pie title'));

            return;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::SLICE, '/^(?|"([^"]*)"|\'([^\']*)\')\s*:\s*(-?(?:\d+\.\d+|0|[1-9]\d*))$/'))) {
            $builder->slice(ParserValues::nonEmptyLabel($line, $match->optional(1) ?? '', 'Pie slice'), (float) $match->get(2));

            return;
        }

        throw ParseErrors::unsupported($line, 'pie chart');
    }

    private static function rule(string $name, string $pattern): StatementRule
    {
        return StatementRules::get($name, $pattern);
    }
}
