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
        // Read and checked by the preamble, from the frontmatter or an init directive.
        if ('depth' === ($header->settings['mindmap']['colorBy'] ?? null)) {
            $builder->colorByDepth();
        }

        // A generated id keeps clear of the ids written in the source.
        preg_match_all('/^[ ]*([A-Za-z_][A-Za-z0-9_-]*)(?:\(|\[|\{\{|\))/m', $source, $written);
        $reserved = array_fill_keys($written[1], true);

        /** @var list<array{SourceLine, ?string, string, string, MindmapShape, ?string, list<string>}> $nodes line, parent id, id, label, shape, icon, classes */
        $nodes = [];
        foreach (new SourceLineStream($source, $limits, $header->nextOffset, $headerLine->number + 1) as $sourceLine) {
            if ($sourceLine->containsTab()) {
                throw ParseErrors::sourceSyntax($sourceLine, 'Mindmap indentation must use spaces only', ParserDiagnosticCode::IndentationTabs);
            }

            // An icon or classes dress up the node above, wherever they sit.
            if (str_starts_with($sourceLine->trimmed, '::')) {
                if ([] === $nodes) {
                    throw ParseErrors::sourceSyntax($sourceLine, 'A mindmap icon or class line follows the node it decorates', ParserDiagnosticCode::SemanticError);
                }
                $last = array_key_last($nodes);
                if (1 === preg_match('/^::icon\((?=[^)]*\S)([^)]+)\)$/', $sourceLine->trimmed, $icon)) {
                    $nodes[$last][5] = trim($icon[1]);
                } elseif (1 === preg_match('/^:::\s*([A-Za-z0-9_-]+(?:\s+[A-Za-z0-9_-]+)*)$/', $sourceLine->trimmed, $classes)) {
                    $nodes[$last][6] = preg_split('/\s+/', $classes[1]) ?: [];
                } else {
                    throw ParseErrors::sourceSyntax($sourceLine, 'A mindmap decoration is "::icon(name)" or ":::class other-class"', ParserDiagnosticCode::UnsupportedSyntax);
                }

                continue;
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

            if ([] === $stack && [] !== $nodes) {
                throw ParseErrors::sourceSyntax($sourceLine, 'Mindmap diagram must contain exactly one root', ParserDiagnosticCode::SemanticError);
            }

            $nodes[] = [$sourceLine, [] === $stack ? null : $stack[array_key_last($stack)][1], $id, $label, $shape, null, []];
            $stack[] = [$sourceLine->indent, $id];
        }

        // Labels are non-empty, ids unique and the parent known, so the
        // builder has nothing left to refuse here.
        foreach ($nodes as [, $parent, $id, $label, $shape, $icon, $classes]) {
            null === $parent
                ? $builder->root($label, $id, $shape, $icon, $classes)
                : $builder->child($parent, $label, $id, $shape, $icon, $classes);
        }

        try {
            return $builder->build();
        } catch (InvalidArgumentException $exception) {
            throw ParseErrors::wrap($headerLine, $exception);
        }
    }

    /**
     * Reads `Label`, `id[Label]`, `id(Label)`, `id((Label))`, `id))Label((`,
     * `id)Label(` or `id{{Label}}`, the label bare or in double quotes.
     *
     * @return array{0: string, 1: MindmapShape, 2: string|null} label, shape and written id
     */
    private function nodeForLine(SourceLine $sourceLine): array
    {
        $content = $sourceLine->trimmed;

        // A Markdown string on one line is read as its text, its emphasis dropped; one over several lines is not read.
        if (str_contains($content, '"`')) {
            if (1 !== preg_match('/^(.*?)"`(.*?)`"(.*)$/', $content, $markdown)) {
                throw ParseErrors::sourceSyntax($sourceLine, 'Mindmap Markdown strings ("`...`") are read on one line only: write the label plainly, with <br> for a line break', ParserDiagnosticCode::UnsupportedSyntax);
            }
            $text = (string) preg_replace('/(\*\*?)(\S(?:.*?\S)?)\1/', '$2', $markdown[2]);
            $content = '' === $markdown[1] ? $text : $markdown[1].'"'.$text.'"'.$markdown[3];
            $sourceLine = new SourceLine($sourceLine->number, str_repeat(' ', $sourceLine->indent).$content);
        }
        $matcher = SourceStatementMatcher::for($sourceLine);

        if (null !== ($match = $matcher->matchRule(self::rule(self::SHAPED, '/^([A-Za-z_][A-Za-z0-9_-]*)?(\(\(|\{\{|\[|\(|\)\)|\))(.*?)(\)\)|\}\}|\]|\)|\(\(|\()$/')))) {
            // The pattern only lets through delimiters Mermaid reads.
            $shape = MindmapShape::fromDelimiters($match->get(2), $match->get(4)) ?? MindmapShape::Default;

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
