<?php

declare(strict_types=1);

namespace Atelier\Diagram\Parser;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Mindmap\MindmapDiagram;
use Atelier\Diagram\Mindmap\MindmapDiagramBuilder;
use Atelier\Diagram\Mindmap\MindmapShape;
use Atelier\Diagram\Parser\Support\HeaderMatch;
use Atelier\Diagram\Parser\Support\HeaderParser;
use Atelier\Diagram\Parser\Support\ParseErrors;
use Atelier\Diagram\Parser\Support\ParserDiagnosticCode;
use Atelier\Diagram\Parser\Support\ParserInputLimits;
use Atelier\Diagram\Parser\Support\ParserValues;
use Atelier\Diagram\Parser\Support\SourceStatementMatcher;
use Atelier\Diagram\Parser\Support\SourceStatementRule;
use Atelier\Diagram\Parser\Support\SourceStatementRules;

/**
 * @implements MermaidDiagramParserInterface<MindmapDiagram>
 */
final class MindmapDiagramParser implements MermaidDiagramParserInterface
{
    private const string SHAPED = 'mindmap.shaped';

    public function parse(string $source, ?ParserInputLimits $limits = null, ?HeaderMatch $header = null): MindmapDiagram
    {
        $builder = new MindmapDiagramBuilder();
        $rootSeen = false;

        /** @var list<array{0: int, 1: string}> $stack indentation and id of the open ancestors */
        $stack = [];
        /** @var array<string, true> $ids */
        $ids = [];
        $sequence = 0;

        [$source, $header] = HeaderParser::resolve($source, $limits, $header);
        if (null === $header) {
            throw ParseErrors::cannotDetectDiagramType();
        }
        $headerLine = $header->line;
        if ('mindmap' !== $headerLine->content) {
            throw ParseErrors::expectedHeader($headerLine, '"mindmap"');
        }

        // A generated id keeps clear of the ids written in the source.
        preg_match_all('/^[ ]*([A-Za-z_][A-Za-z0-9_-]*)(?:\(|\[|\{\{|\))/m', $source, $written);
        $reserved = array_fill_keys($written[1], true);

        foreach (new SourceLineStream($source, $limits, $header->nextOffset, $headerLine->number + 1) as $sourceLine) {
            if ($sourceLine->containsTab()) {
                throw ParseErrors::sourceSyntax($sourceLine, 'Mindmap indentation must use spaces only', ParserDiagnosticCode::IndentationTabs);
            }

            // Indentation is relative: a node hangs under the closest node
            // above it that sits further left.
            while ([] !== $stack && $stack[array_key_last($stack)][0] >= $sourceLine->indent) {
                array_pop($stack);
            }

            [$label, $shape, $writtenId] = $this->nodeForLine($sourceLine);
            ++$sequence;
            $id = null !== $writtenId && !isset($ids[$writtenId]) ? $writtenId : 'mindmap_node_'.$sequence;
            while ($id !== $writtenId && (isset($ids[$id]) || isset($reserved[$id]))) {
                $id = 'mindmap_node_'.(++$sequence);
            }
            $ids[$id] = true;

            // Labels are non-empty, ids unique and the parent known, so the
            // builder has nothing left to refuse here.
            if ([] === $stack) {
                if ($rootSeen) {
                    throw ParseErrors::sourceSyntax($sourceLine, 'Mindmap diagram must contain exactly one root', ParserDiagnosticCode::SemanticError);
                }

                $builder->root($label, $id, $shape);
                $rootSeen = true;
            } else {
                $builder->child($stack[array_key_last($stack)][1], $label, $id, $shape);
            }

            $stack[] = [$sourceLine->indent, $id];
        }

        try {
            return $builder->build();
        } catch (InvalidArgumentException $exception) {
            throw ParseErrors::wrap($headerLine, $exception);
        }
    }

    /**
     * Reads `Label`, `id[Label]`, `id(Label)`, `id((Label))` or
     * `id{{Label}}`, the label bare or in double quotes.
     *
     * @return array{0: string, 1: MindmapShape, 2: string|null} label, shape and written id
     */
    private function nodeForLine(SourceLine $sourceLine): array
    {
        $content = $sourceLine->trimmed;
        $matcher = SourceStatementMatcher::for($sourceLine);

        // Icons and classes dress a node up and carry nothing of the tree.
        if (str_starts_with($content, '::')) {
            throw ParseErrors::sourceSyntax($sourceLine, 'Mindmap icons and classes are not supported', ParserDiagnosticCode::UnsupportedSyntax);
        }

        if (null !== ($match = $matcher->matchRule(self::rule(self::SHAPED, '/^([A-Za-z_][A-Za-z0-9_-]*)?(\(\(|\{\{|\[|\(|\)\)|\))(.*?)(\)\)|\}\}|\]|\)|\(\(|\()$/')))) {
            $shape = MindmapShape::fromDelimiters($match->get(2), $match->get(4));
            if (null === $shape) {
                throw ParseErrors::sourceSyntax($sourceLine, 'Mindmap nodes are plain, square, rounded, circle or hexagon', ParserDiagnosticCode::UnsupportedSyntax);
            }

            $label = trim($match->get(3));
            if (1 === preg_match('/^"([^"]*)"$/', $label, $quoted)) {
                $label = $quoted[1];
            }
            $id = $match->optional(1);

            return [ParserValues::multilineLabel($sourceLine->asRawLine(), $label, 'Mindmap node'), $shape, null !== $id && '' !== $id ? $id : null];
        }

        return [ParserValues::multilineLabel($sourceLine->asRawLine(), $content, 'Mindmap node'), MindmapShape::Default, null];
    }

    private static function rule(string $name, string $pattern): SourceStatementRule
    {
        return SourceStatementRules::get($name, $pattern);
    }
}
