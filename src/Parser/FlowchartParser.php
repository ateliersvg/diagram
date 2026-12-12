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
 * arrowhead, chains, `&` groups and nested subgraphs. `classDef`, `class`,
 * `:::name`, `style` and `linkStyle` style the nodes and links, with the
 * properties `Model\Style` lists. Markdown labels and the `@{ }` shape form
 * are not part of the grammar.
 *
 * @implements MermaidDiagramParserInterface<Flowchart>
 */
final class FlowchartParser implements MermaidDiagramParserInterface
{
    private const string HEADER = 'flowchart.header';
    private const string SUBGRAPH = 'flowchart.subgraph';
    private const string TITLE = 'flowchart.title';
    private const string CLASS_DEF = 'flowchart.class_def';
    private const string CLASS_STATEMENT = 'flowchart.class';
    private const string STYLE = 'flowchart.style';
    private const string LINK_STYLE = 'flowchart.link_style';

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
        // Styles of a subgraph, applied once the subgraph exists.
        /** @var list<array{Line, \Closure(): void}> $deferred */
        $deferred = [];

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

            // A style the builder cannot read is reported at its line.
            try {
                foreach ($this->parseLine($builder, $line, $declared, $reserved, $deferred) as $nodeId) {
                    $blocks->touchAll($nodeId);
                }
            } catch (InvalidArgumentException $exception) {
                throw ParseErrors::wrap($line, $exception);
            }
        }

        $blocks->assertClosed('flowchart');

        foreach ($deferred as [$line, $apply]) {
            try {
                $apply();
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
     * @param array<string, true>                 $declared node ids seen so far
     * @param array<string, int>                  $reserved subgraph ids written in the source
     * @param list<array{Line, \Closure(): void}> $deferred styles of subgraphs
     *
     * @return list<string> node ids touched by the statement
     */
    private function parseLine(FlowchartBuilder $builder, Line $line, array &$declared, array $reserved, array &$deferred): array
    {
        if (null !== $match = StatementMatcher::for($line)->matchRule(self::rule(self::TITLE, '/^title\s+(.+)$/'))) {
            $builder->title(ParserValues::nonEmpty($line, $match->get(1), 'Flow title'));

            return [];
        }

        if ($this->readStyle($builder, $line, $declared, $reserved, $deferred)) {
            return [];
        }

        $offset = 0;
        $from = $this->readGroup($builder, $line, $offset, $declared, $reserved);
        $touched = $from;

        while (null !== $link = $this->readLink($line, $offset)) {
            $to = $this->readGroup($builder, $line, $offset, $declared, $reserved);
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
     * Reads `classDef`, `class`, `style` and `linkStyle`. A style or class
     * given to a subgraph waits for the subgraph, which `end` adds.
     *
     * @param array<string, true>                 $declared node ids seen so far
     * @param array<string, int>                  $reserved subgraph ids written in the source
     * @param list<array{Line, \Closure(): void}> $deferred styles of subgraphs
     */
    private function readStyle(FlowchartBuilder $builder, Line $line, array &$declared, array $reserved, array &$deferred): bool
    {
        $id = IdentifierPattern::STRICT;
        $class = '[A-Za-z_][A-Za-z0-9_-]*';
        $matcher = StatementMatcher::for($line);

        if (null !== $match = $matcher->matchRule(self::rule(self::CLASS_DEF, '/^classDef\s+('.$class.'(?:\s*,\s*'.$class.')*)\s+(.+)$/'))) {
            foreach (preg_split('/\s*,\s*/', $match->get(1)) ?: [] as $name) {
                $builder->classDef(self::className($line, $name), $match->get(2));
            }

            return true;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::CLASS_STATEMENT, '/^class\s+('.$id.'(?:\s*,\s*'.$id.')*)\s+('.$class.')$/'))) {
            $name = self::className($line, $match->get(2));
            foreach (preg_split('/\s*,\s*/', $match->get(1)) ?: [] as $target) {
                $this->styleTarget($line, $target, $declared, $reserved, $deferred, static fn () => $builder->addClass($name, $target));
            }

            return true;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::STYLE, '/^style\s+('.$id.')\s+(.+)$/'))) {
            $properties = $match->get(2);
            $this->styleTarget($line, $match->get(1), $declared, $reserved, $deferred, static fn () => $builder->style($match->get(1), $properties));

            return true;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::LINK_STYLE, '/^linkStyle\s+(default|\d+(?:\s*,\s*\d+)*)\s+(.+)$/'))) {
            if ('default' === $match->get(1)) {
                $builder->defaultEdgeStyle($match->get(2));

                return true;
            }
            foreach (preg_split('/\s*,\s*/', $match->get(1)) ?: [] as $index) {
                $builder->edgeStyle((int) $index, $match->get(2));
            }

            return true;
        }

        return false;
    }

    /**
     * @param array<string, true>                 $declared
     * @param array<string, int>                  $reserved
     * @param list<array{Line, \Closure(): void}> $deferred
     * @param \Closure(): mixed                   $apply
     */
    private function styleTarget(Line $line, string $target, array &$declared, array $reserved, array &$deferred, \Closure $apply): void
    {
        if (isset($reserved[$target])) {
            $deferred[] = [$line, static function () use ($apply): void {
                $apply();
            }];

            return;
        }
        self::nodeId($line, $target);
        $apply();
        $declared[$target] = true;
    }

    private static function nodeId(Line $line, string $id): string
    {
        if (1 === preg_match(Flowchart::MERMAID_KEYWORD, $id)) {
            throw ParseErrors::unsupported($line, 'flowchart');
        }

        return $id;
    }

    private static function className(Line $line, string $name): string
    {
        if (1 === preg_match(Flowchart::MERMAID_KEYWORD, $name)) {
            throw ParseErrors::unsupported($line, 'flowchart');
        }

        return $name;
    }

    /**
     * Reads `A`, `A[Label]` or an `&` separated group of them.
     *
     * @param array<string, true> $declared
     * @param array<string, int>  $reserved subgraph ids written in the source
     *
     * @return non-empty-list<string>
     */
    private function readGroup(FlowchartBuilder $builder, Line $line, int &$offset, array &$declared, array $reserved): array
    {
        $ids = [];
        do {
            $ids[] = $this->readNode($builder, $line, $offset, $declared, $reserved);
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
     * @param array<string, int>  $reserved subgraph ids written in the source
     */
    private function readNode(FlowchartBuilder $builder, Line $line, int &$offset, array &$declared, array $reserved): string
    {
        $text = $line->content;
        $offset += strspn($text, " \t", $offset);
        if (1 !== preg_match('/\G'.IdentifierPattern::STRICT.'/', $text, $match, 0, $offset)) {
            throw ParseErrors::unsupported($line, 'flowchart');
        }

        $id = self::nodeId($line, $match[0]);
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
            $this->readClassSuffix($builder, $line, $offset, $id);

            return $id;
        }

        // A bare subgraph id names the subgraph, not a new node.
        if (!isset($declared[$id]) && !isset($reserved[$id])) {
            $builder->node($id);
            $declared[$id] = true;
        }
        $this->readClassSuffix($builder, $line, $offset, $id);

        return $id;
    }

    /**
     * Reads the `:::name` that gives a node a class.
     */
    private function readClassSuffix(FlowchartBuilder $builder, Line $line, int &$offset, string $id): void
    {
        if (1 === preg_match('/\G:::([A-Za-z_][A-Za-z0-9_-]*)/', $line->content, $match, 0, $offset)) {
            $builder->addClass(self::className($line, $match[1]), $id);
            $offset += \strlen($match[0]);
        }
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
            $label = '' !== $match[1] ? self::unquote($line, $match[1]) : null;
            $head = match ($match[2]) {
                '>' => ArrowHead::Arrow,
                'x' => ArrowHead::Cross,
                default => ArrowHead::None,
            };

            if (1 === preg_match('/\G\s*\|\s*(?:"([^"]*)"|([^|]*?))\s*\|/', $text, $pipe, 0, $offset)) {
                $offset += \strlen($pipe[0]);
                $label = '' !== $pipe[1] ? self::notMarkdown($line, $pipe[1]) : ($pipe[2] ?? '');
            }

            return [
                'label' => ParserValues::optionalMultilineLabel($line, $label, 'Flow edge'),
                'line' => $kind,
                'head' => $head,
            ];
        }

        return null;
    }

    private static function label(Line $line, string $raw, string $what): string
    {
        return ParserValues::multilineLabel($line, self::unquote($line, $raw), $what);
    }

    /**
     * Drops the quotes Mermaid uses to escape a label, so they stay out of the
     * text, and reads its `#quot;` entity back as a double quote. A markdown
     * label, in backticks inside the quotes, is rejected.
     */
    private static function unquote(Line $line, string $value): string
    {
        $value = trim($value);

        if (\strlen($value) >= 2 && str_starts_with($value, '"') && str_ends_with($value, '"')) {
            $value = self::notMarkdown($line, substr($value, 1, -1));
        }

        return str_replace('#quot;', '"', $value);
    }

    /**
     * The text of a quoted label, unless it is a markdown one, in backticks.
     */
    private static function notMarkdown(Line $line, string $quoted): string
    {
        if (\strlen($quoted) >= 2 && str_starts_with($quoted, '`') && str_ends_with($quoted, '`')) {
            throw ParseErrors::syntax($line, 'Markdown labels are not supported; write the label without backticks', ParserDiagnosticCode::UnsupportedSyntax);
        }

        return $quoted;
    }

    private static function rule(string $name, string $pattern): StatementRule
    {
        return StatementRules::get($name, $pattern);
    }
}
