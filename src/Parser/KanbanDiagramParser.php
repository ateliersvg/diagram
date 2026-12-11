<?php

declare(strict_types=1);

namespace Atelier\Diagram\Parser;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Kanban\KanbanDiagram;
use Atelier\Diagram\Kanban\KanbanDiagramBuilder;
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
 * Parses Mermaid kanban boards:
 *
 *     kanban
 *         todo[Todo]
 *             docs[Write the docs]@{ ticket: MC-2037, assigned: 'knsv', priority: 'High' }
 *         [In progress]
 *             Review the parser
 *
 * Indentation carries the structure: a line indented deeper than the
 * current column is one of its cards. An item is `id[Label]`, `[Label]` or
 * bare text; items without an id get `column1`, `card1`, and so on.
 *
 * @implements MermaidDiagramParserInterface<KanbanDiagram>
 */
final class KanbanDiagramParser implements MermaidDiagramParserInterface
{
    private const string ID = '[A-Za-z_][A-Za-z0-9_-]*';
    private const string TITLE = 'kanban.title';
    private const string ITEM = 'kanban.item';
    private const string BARE_ITEM = 'kanban.bare_item';

    public function parse(string $source, ?ParserInputLimits $limits = null, ?HeaderMatch $header = null): KanbanDiagram
    {
        $builder = new KanbanDiagramBuilder();
        $currentColumnId = null;

        [$source, $header] = HeaderParser::resolve($source, $limits, $header);
        if (null === $header) {
            throw ParseErrors::cannotDetectDiagramType();
        }
        if (null !== $header->title) {
            $builder->title($header->title);
        }
        $headerLine = $header->line;
        if ('kanban' !== $headerLine->content) {
            throw ParseErrors::expectedHeader($headerLine, '"kanban"');
        }

        if (null !== $header->title) {
            $builder->title($header->title);
        }

        // Indentation carries the structure: a line indented deeper than the
        // current column is one of its cards, any other line opens a column.
        $columnIndent = null;
        $columns = 0;
        $cards = 0;
        // Ids written in the source; an item without one takes its text as
        // id only when that is free, as Mermaid gives such items ids of its own.
        preg_match_all('/^[ ]*('.self::ID.')[ ]*\[/m', $source, $written);
        $taken = array_fill_keys($written[1], true);

        foreach (new SourceLineStream($source, $limits, $header->nextOffset, $headerLine->number + 1) as $sourceLine) {
            if ($sourceLine->containsTab()) {
                throw ParseErrors::sourceSyntax($sourceLine, 'Kanban indentation must use spaces only', ParserDiagnosticCode::IndentationTabs);
            }

            try {
                $matcher = SourceStatementMatcher::for($sourceLine);
                $isCard = null !== $columnIndent && $sourceLine->indent > $columnIndent;

                if (!$isCard && null !== ($match = $matcher->matchRule(self::rule(self::TITLE, '/^title\s+(.+)$/')))) {
                    $builder->title(ParserValues::nonEmpty($sourceLine->asRawLine(), $match->get(1), 'Kanban title'));
                    continue;
                }

                $match = $matcher->matchRule(self::rule(self::ITEM, '/^(?:('.self::ID.')\s*)?\[([^\]]*)\](?:\s*@\{(.*)\})?$/'))
                    ?? $matcher->matchRule(self::rule(self::BARE_ITEM, '/^()([^\[\]@{}]+)()$/'));
                if (null === $match) {
                    throw ParseErrors::sourceSyntax($sourceLine, 'Unsupported kanban diagram syntax', ParserDiagnosticCode::UnsupportedSyntax);
                }

                $id = $match->get(1);
                $label = ParserValues::nonEmpty($sourceLine->asRawLine(), $match->get(2), $isCard ? 'Kanban card label' : 'Kanban column label');
                $metadata = $match->optional(3) ?? '';
                if ('' === $id) {
                    $id = 1 === preg_match('/^'.self::ID.'$/', $label) ? $label : '';
                    while ('' === $id || isset($taken[$id])) {
                        $id = $isCard ? 'card'.(++$cards) : 'column'.(++$columns);
                    }
                }
                $taken[$id] = true;

                if ($isCard) {
                    $fields = $this->metadata($sourceLine, $metadata);
                    $builder->card(
                        $currentColumnId ?? throw ParseErrors::sourceSyntax($sourceLine, 'Kanban card must belong to a column', ParserDiagnosticCode::SemanticError),
                        $id,
                        ParserValues::lineBreaks($label),
                        $fields['ticket'] ?? null,
                        $fields['assigned'] ?? null,
                        $fields['priority'] ?? null,
                    );
                    continue;
                }

                if ('' !== trim($metadata)) {
                    throw ParseErrors::sourceSyntax($sourceLine, 'Kanban column takes no metadata', ParserDiagnosticCode::UnsupportedSyntax);
                }

                $columnIndent = $sourceLine->indent;
                $currentColumnId = $id;
                $builder->column($currentColumnId, $label);
            } catch (InvalidArgumentException $exception) {
                throw ParseErrors::sourceSyntax($sourceLine, rtrim($exception->getMessage(), '.'), ParserDiagnosticCode::SemanticError, $exception);
            }
        }

        try {
            return $builder->build();
        } catch (InvalidArgumentException $exception) {
            throw ParseErrors::wrap($headerLine, $exception);
        }
    }

    /**
     * Reads the `@{ key: value, ... }` block of a card.
     *
     * @return array<string, string>
     */
    private function metadata(SourceLine $line, string $block): array
    {
        $fields = [];
        if ('' === trim($block)) {
            return $fields;
        }

        if (false === preg_match_all('/\G\s*([A-Za-z]+)\s*:\s*(?:\'([^\']*)\'|"([^"]*)"|([^,\'"]+?))\s*(?:,|$)/', $block, $pairs, \PREG_SET_ORDER)
            || \strlen(implode('', array_column($pairs, 0))) !== \strlen($block)
        ) {
            throw ParseErrors::sourceSyntax($line, 'Unsupported kanban card metadata', ParserDiagnosticCode::UnsupportedSyntax);
        }

        foreach ($pairs as $pair) {
            if (!\in_array($pair[1], ['ticket', 'assigned', 'priority'], true)) {
                throw ParseErrors::sourceSyntax($line, \sprintf('Unsupported kanban card metadata "%s", expected ticket, assigned or priority', $pair[1]), ParserDiagnosticCode::UnsupportedSyntax);
            }
            $fields[$pair[1]] = ParserValues::nonEmpty($line->asRawLine(), ($pair[2] ?? '').($pair[3] ?? '').($pair[4] ?? ''), 'Kanban card '.$pair[1]);
        }

        return $fields;
    }

    private static function rule(string $name, string $pattern): SourceStatementRule
    {
        return SourceStatementRules::get($name, $pattern);
    }
}
