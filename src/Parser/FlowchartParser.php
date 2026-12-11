<?php

declare(strict_types=1);

namespace Atelier\Diagram\Parser;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Flow\Flowchart;
use Atelier\Diagram\Flow\FlowchartBuilder;
use Atelier\Diagram\Flow\FlowLine;
use Atelier\Diagram\Flow\FlowShape;
use Atelier\Diagram\Model\ArrowHead;
use Atelier\Diagram\Model\Direction;
use Atelier\Diagram\Parser\Support\BlockScanner;
use Atelier\Diagram\Parser\Support\HeaderMatch;
use Atelier\Diagram\Parser\Support\HeaderParser;
use Atelier\Diagram\Parser\Support\IdentifierPattern;
use Atelier\Diagram\Parser\Support\ParseErrors;
use Atelier\Diagram\Parser\Support\ParserDiagnosticCode;
use Atelier\Diagram\Parser\Support\ParserInputLimits;
use Atelier\Diagram\Parser\Support\ParserValues;
use Atelier\Diagram\Parser\Support\StatementMatcher;
use Atelier\Diagram\Parser\Support\StatementRule;
use Atelier\Diagram\Parser\Support\StatementRules;

/**
 * Parses Mermaid flowcharts:
 *
 *     flowchart TD
 *     A[Start] --> B{Ready?}
 *     B -->|yes| C([Ship])
 *     B -. no .-> D[(Backlog)] & E[[Review]]
 *
 * Eight node shapes, solid, dotted and thick links with or without an
 * arrowhead, chains, `&` groups and nested subgraphs. Styling statements,
 * markdown labels and the `@{ }` shape form are not part of the grammar.
 *
 * @implements MermaidDiagramParserInterface<Flowchart>
 */
final class FlowchartParser implements MermaidDiagramParserInterface
{
    private const string HEADER = 'flowchart.header';
    private const string SUBGRAPH = 'flowchart.subgraph';
    private const string TITLE = 'flowchart.title';

    /**
     * Longest opening delimiter first, so `([` wins over `(`.
     */
    private const array SHAPES = [
        FlowShape::Stadium,
        FlowShape::Subroutine,
        FlowShape::Cylinder,
        FlowShape::Circle,
        FlowShape::Hexagon,
        FlowShape::Rectangle,
        FlowShape::Rounded,
        FlowShape::Diamond,
    ];

    /**
     * Link patterns anchored at the cursor, each with two captures: the
     * inline label (empty when the form has none) and the head, `>`, `x` or
     * none. A cross stands alone: `--x B`, never the start of a node id.
     */
    private const array LINKS = [
        ['/\G--\s+(.+?)\s+-{2,}(>|x(?![A-Za-z0-9_])|)/', FlowLine::Solid],
        ['/\G-\.\s+(.+?)\s+\.+-(>|x(?![A-Za-z0-9_])|)/', FlowLine::Dotted],
        ['/\G==\s+(.+?)\s+={2,}(>|x(?![A-Za-z0-9_])|)/', FlowLine::Thick],
        ['/\G()-{2,}(>|x(?![A-Za-z0-9_]))/', FlowLine::Solid],
        ['/\G()-{3,}()/', FlowLine::Solid],
        ['/\G()-\.+-(>|x(?![A-Za-z0-9_])|)/', FlowLine::Dotted],
        ['/\G()={2,}(>|x(?![A-Za-z0-9_]))/', FlowLine::Thick],
        ['/\G()={3,}()/', FlowLine::Thick],
    ];

    public function parse(string $source, ?ParserInputLimits $limits = null, ?HeaderMatch $header = null): Flowchart
    {
        $builder = new FlowchartBuilder();
        $blocks = new BlockScanner();
        [$source, $header] = HeaderParser::resolve($source, $limits, $header);
        if (null === $header) {
            throw ParseErrors::cannotDetectDiagramType();
        }
        if (null !== $header->title) {
            $builder->title($header->title);
        }
        $headerLine = $header->line;

        $match = StatementMatcher::for($headerLine)->matchRule(self::rule(self::HEADER, '/^(?:flowchart|graph)(?:\s+(TD|TB|LR|RL|BT))?$/'));
        if (null === $match) {
            throw ParseErrors::expectedHeader($headerLine, '"flowchart" or "graph", then TD, TB, LR, BT or RL');
        }

        $builder->direction(Direction::fromKeyword($match->optional(1) ?? 'TB') ?? Direction::TopToBottom);

        /** @var array<string, true> $declared */
        $declared = [];
        $anonymous = 0;
        // Ids written in the source, which a generated subgraph id must not take.
        preg_match_all('/^[ \t]*subgraph[ \t]+('.IdentifierPattern::STRICT.')[ \t]*(?:\[|$)/m', $source, $written);
        $reserved = array_flip($written[1]);

        foreach (new LineStream($source, $limits, $header->nextOffset, $headerLine->number + 1) as $line) {
            $blocks->observe($line);

            if (null !== $match = StatementMatcher::for($line)->matchRule(self::rule(self::SUBGRAPH, '/^subgraph\s+(.+)$/'))) {
                [$id, $label] = $this->subgraphHeader($line, $match->get(1), $anonymous, $reserved);
                $blocks->begin('subgraph', $id, $label, $line);
                continue;
            }

            if ('end' === $line->content) {
                $frame = $blocks->current();
                $span = null !== $frame ? $blocks->endExpected($line, 'flowchart', 'subgraph') : $blocks->end($line, 'flowchart');
                if ([] === $span->touchedValues) {
                    throw ParseErrors::syntax($span->startLine, 'Flow subgraph must contain at least one node', ParserDiagnosticCode::EmptyBlock);
                }

                $builder->subgraph($span->id, $span->label, $span->touchedValues, $span->parentId, $span->depth);
                continue;
            }

            try {
                foreach ($this->parseLine($builder, $line, $declared) as $nodeId) {
                    $blocks->touchAll($nodeId);
                }
            } catch (InvalidArgumentException $exception) {
                throw ParseErrors::wrap($line, $exception);
            }
        }

        $blocks->assertClosed('flowchart');

        try {
            return $builder->build();
        } catch (InvalidArgumentException $exception) {
            throw ParseErrors::wrap($headerLine, $exception);
        }
    }

    /**
     * Reads `id [Label]`, `id["Label"]`, a bare id, or a free-text title.
     *
     * @param array<string, int> $reserved subgraph ids written in the source
     *
     * @return array{0: string, 1: string} id and label
     */
    private function subgraphHeader(Line $line, string $rest, int &$anonymous, array $reserved): array
    {
        $rest = trim($rest);

        if (1 === preg_match('/^('.IdentifierPattern::STRICT.')\s*\[(.*)\]$/', $rest, $match)) {
            return [$match[1], self::label($line, $match[2], 'Flow subgraph')];
        }

        if (1 === preg_match('/^'.IdentifierPattern::STRICT.'$/', $rest)) {
            return [$rest, $rest];
        }

        do {
            $id = 'subGraph'.$anonymous++;
        } while (isset($reserved[$id]));

        return [$id, self::label($line, $rest, 'Flow subgraph')];
    }

    /**
     * @param array<string, true> $declared node ids seen so far
     *
     * @return list<string> node ids touched by the statement
     */
    private function parseLine(FlowchartBuilder $builder, Line $line, array &$declared): array
    {
        if (null !== $match = StatementMatcher::for($line)->matchRule(self::rule(self::TITLE, '/^title\s+(.+)$/'))) {
            $builder->title(ParserValues::nonEmpty($line, $match->get(1), 'Flow title'));

            return [];
        }

        $offset = 0;
        $from = $this->readGroup($builder, $line, $offset, $declared);
        $touched = $from;

        while (null !== $link = $this->readLink($line, $offset)) {
            $to = $this->readGroup($builder, $line, $offset, $declared);
            foreach ($from as $source) {
                foreach ($to as $target) {
                    $builder->edge($source, $target, $link['label'], $link['line'], $link['head']);
                }
            }
            $touched = [...$touched, ...$to];
            $from = $to;
        }

        if ('' !== trim(substr($line->content, $offset))) {
            throw ParseErrors::unsupported($line, 'flowchart');
        }

        return array_values(array_unique($touched));
    }

    /**
     * Reads `A`, `A[Label]` or an `&` separated group of them.
     *
     * @param array<string, true> $declared
     *
     * @return non-empty-list<string>
     */
    private function readGroup(FlowchartBuilder $builder, Line $line, int &$offset, array &$declared): array
    {
        $ids = [];
        do {
            $ids[] = $this->readNode($builder, $line, $offset, $declared);
            $offset += strspn($line->content, " \t", $offset);
            $more = '&' === ($line->content[$offset] ?? '');
            if ($more) {
                ++$offset;
            }
        } while ($more);

        return $ids;
    }

    /**
     * @param array<string, true> $declared
     */
    private function readNode(FlowchartBuilder $builder, Line $line, int &$offset, array &$declared): string
    {
        $text = $line->content;
        $offset += strspn($text, " \t", $offset);
        if (1 !== preg_match('/\G'.IdentifierPattern::STRICT.'/', $text, $match, 0, $offset)) {
            throw ParseErrors::unsupported($line, 'flowchart');
        }

        $id = $match[0];
        $offset += \strlen($id);

        foreach (self::SHAPES as $shape) {
            [$open, $close] = $shape->delimiters();
            if (0 !== substr_compare($text, $open, $offset, \strlen($open))) {
                continue;
            }

            $start = $offset + \strlen($open);
            $start += strspn($text, " \t", $start);
            if ('"' === ($text[$start] ?? '')) {
                // A quoted label ends at the quote that the closing delimiter follows.
                if (1 !== preg_match('/"[ \t]*'.preg_quote($close, '/').'/', $text, $quoted, \PREG_OFFSET_CAPTURE, $start + 1)) {
                    continue;
                }
                $end = $quoted[0][1] + \strlen($quoted[0][0]) - \strlen($close);
            } else {
                $end = strpos($text, $close, $start);
                if (false === $end) {
                    continue;
                }
                if (FlowShape::Rectangle === $shape && \in_array($text[$start] ?? '', ['/', '\\'], true)) {
                    // `[/x/]` and `[\x\]` are slanted shapes, outside the supported set.
                    throw ParseErrors::unsupported($line, 'flowchart');
                }
            }

            $builder->node($id, self::label($line, substr($text, $start, $end - $start), 'Flow node'), $shape);
            $declared[$id] = true;
            $offset = $end + \strlen($close);

            return $id;
        }

        if (!isset($declared[$id])) {
            $builder->node($id);
            $declared[$id] = true;
        }

        return $id;
    }

    /**
     * @return array{label: string|null, line: FlowLine, head: ArrowHead}|null
     */
    private function readLink(Line $line, int &$offset): ?array
    {
        $text = $line->content;
        $offset += strspn($text, " \t", $offset);

        foreach (self::LINKS as [$pattern, $kind]) {
            if (1 !== preg_match($pattern, $text, $match, 0, $offset)) {
                continue;
            }

            $offset += \strlen($match[0]);
            $label = '' !== $match[1] ? self::unquote($match[1]) : null;
            $head = match ($match[2]) {
                '>' => ArrowHead::Arrow,
                'x' => ArrowHead::Cross,
                default => ArrowHead::None,
            };

            if (1 === preg_match('/\G\s*\|\s*(?:"([^"]*)"|([^|]*?))\s*\|/', $text, $pipe, 0, $offset)) {
                $offset += \strlen($pipe[0]);
                $label = '' !== $pipe[1] ? $pipe[1] : ($pipe[2] ?? '');
            }

            return [
                'label' => ParserValues::optionalNonEmptyLabel($line, $label, 'Flow edge'),
                'line' => $kind,
                'head' => $head,
            ];
        }

        return null;
    }

    private static function label(Line $line, string $raw, string $what): string
    {
        return ParserValues::nonEmptyLabel($line, self::unquote($raw), $what);
    }

    /**
     * Drops the quotes Mermaid uses to escape a label, so they stay out of the
     * text, and reads its `#quot;` entity back as a double quote.
     */
    private static function unquote(string $value): string
    {
        $value = trim($value);

        if (\strlen($value) >= 2 && str_starts_with($value, '"') && str_ends_with($value, '"')) {
            $value = substr($value, 1, -1);
        }

        return str_replace('#quot;', '"', $value);
    }

    private static function rule(string $name, string $pattern): StatementRule
    {
        return StatementRules::get($name, $pattern);
    }
}
