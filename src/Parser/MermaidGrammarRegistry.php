<?php

declare(strict_types=1);

namespace Atelier\Diagram\Parser;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Parser\Support\HeaderParser;
use Atelier\Diagram\Parser\Support\ParseErrors;
use Atelier\Diagram\Parser\Support\ParserDiagnosticCode;
use Atelier\Diagram\Parser\Support\ParserInputLimits;

/**
 * Registry of supported Mermaid-like grammars.
 *
 * Keeps header dispatch data in one place so adding a textual diagram type no
 * longer grows MermaidParser's control flow.
 *
 * @internal
 */
final readonly class MermaidGrammarRegistry
{
    /**
     * @var non-empty-list<MermaidGrammar>
     */
    private array $grammars;

    /**
     * @var array<string, MermaidGrammar>
     */
    private array $grammarByHeader;

    /**
     * @var non-empty-list<string>
     */
    private array $headers;

    private string $expectedHeaders;

    /**
     * Mermaid diagram types this package does not read, as Mermaid detects
     * them: in this case.
     */
    private const array UNSUPPORTED_MERMAID = [
        'agentflow', 'agentflow-beta', 'C4Deployment', 'C4Dynamic', 'cynefin-beta', 'eventmodeling', 'info', 'ishikawa', 'ishikawa-beta',
        'packet', 'packet-beta', 'quadrantChart', 'radar-beta', 'railroad-abnf-beta', 'railroad-beta', 'railroad-ebnf-beta', 'railroad-peg-beta',
        'sankey', 'sankey-beta', 'swimlane-beta', 'treemap', 'treemap-beta', 'treeView-beta', 'usecase-beta', 'venn-beta', 'wardley-beta',
        'xychart', 'xychart-beta', 'zenuml',
    ];

    /**
     * @param non-empty-list<MermaidGrammar> $grammars
     */
    public function __construct(array $grammars)
    {
        $this->grammars = $grammars;

        $grammarByHeader = [];
        $headers = [];

        foreach ($grammars as $grammar) {
            foreach ($grammar->headers as $header) {
                if (isset($grammarByHeader[$header])) {
                    throw new InvalidArgumentException(\sprintf('Duplicate Mermaid header "%s" in registry.', $header));
                }

                $grammarByHeader[$header] = $grammar;
                $headers[] = $header;
            }
        }

        $quoted = array_map(static fn (string $header): string => '"'.$header.'"', $headers);
        if (1 === \count($quoted)) {
            $expectedHeaders = $quoted[0];
        } else {
            $last = array_pop($quoted);
            $expectedHeaders = implode(', ', $quoted).' or '.$last;
        }

        $this->grammarByHeader = $grammarByHeader;
        $this->headers = $headers;
        $this->expectedHeaders = $expectedHeaders;
    }

    public static function default(): self
    {
        /** @var self|null $default */
        static $default = null;

        return $default ??= new self([
            new MermaidGrammar('state', ['stateDiagram-v2', 'stateDiagram'], new StateDiagramParser()),
            new MermaidGrammar('git', ['gitGraph'], new GitGraphParser()),
            new MermaidGrammar('sequence', ['sequenceDiagram'], new SequenceDiagramParser()),
            new MermaidGrammar('flowchart', ['flowchart', 'graph'], new FlowchartParser()),
            new MermaidGrammar('class', ['classDiagram', 'classDiagram-v2'], new ClassDiagramParser()),
            new MermaidGrammar('er', ['erDiagram'], new ErDiagramParser()),
            new MermaidGrammar('timeline', ['timeline'], new TimelineDiagramParser()),
            new MermaidGrammar('pie', ['pie'], new PieChartParser()),
            new MermaidGrammar('gantt', ['gantt'], new GanttChartParser()),
            new MermaidGrammar('journey', ['journey'], new JourneyDiagramParser()),
            new MermaidGrammar('mindmap', ['mindmap'], new MindmapDiagramParser()),
            new MermaidGrammar('requirement', ['requirementDiagram'], new RequirementDiagramParser()),
            new MermaidGrammar('kanban', ['kanban'], new KanbanDiagramParser()),
            new MermaidGrammar('block', ['block', 'block-beta'], new BlockDiagramParser()),
            new MermaidGrammar('architecture', ['architecture', 'architecture-beta'], new ArchitectureDiagramParser()),
            new MermaidGrammar('c4', ['C4Context', 'C4Container', 'C4Component'], new C4DiagramParser()),
        ]);
    }

    /**
     * @return non-empty-list<MermaidGrammar>
     */
    public function grammars(): array
    {
        return $this->grammars;
    }

    /**
     * @return non-empty-list<string>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    public function expectedHeaders(): string
    {
        return $this->expectedHeaders;
    }

    /**
     * @throws ParseException
     */
    public function detect(string $source, ?ParserInputLimits $limits = null): MermaidGrammarMatch
    {
        $header = HeaderParser::firstSignificantLine($source, $limits);
        $line = $header->line;
        $keyword = HeaderParser::keyword($line->content);
        // Mermaid's git graph header takes a colon, as in `gitGraph:`.
        $grammar = 'gitGraph:' === $keyword ? 'gitGraph' : $keyword;

        if (isset($this->grammarByHeader[$grammar])) {
            return new MermaidGrammarMatch(
                $this->grammarByHeader[$grammar],
                $header,
            );
        }

        if (\in_array($keyword, self::UNSUPPORTED_MERMAID, true)) {
            throw ParseErrors::syntax($line, \sprintf('Mermaid "%s" diagrams are not supported, expected %s', $keyword, $this->expectedHeaders()), ParserDiagnosticCode::UnknownHeader);
        }
        $known = self::closest($keyword, $this->headers);
        if ([] !== $known) {
            $quoted = array_map(static fn (string $header): string => '"'.$header.'"', $known);
            $last = array_pop($quoted);
            throw ParseErrors::syntax($line, \sprintf('Unknown diagram header "%s", did you mean %s?', $keyword, ([] !== $quoted ? implode(', ', $quoted).' or ' : '').$last), ParserDiagnosticCode::UnknownHeader);
        }

        throw ParseErrors::unknownHeader($line, $this->expectedHeaders());
    }

    /**
     * The headers $keyword most likely meant: the same in another case,
     * those it is the start of, or one with a letter or two off (one, below
     * six letters).
     *
     * @param non-empty-list<string> $headers
     *
     * @return list<string>
     */
    private static function closest(string $keyword, array $headers): array
    {
        $lower = strtolower($keyword);
        if (\strlen($lower) < 4) {
            return [];
        }
        foreach ($headers as $header) {
            if (strtolower($header) === $lower) {
                return [$header];
            }
        }
        $started = array_values(array_filter($headers, static fn (string $header): bool => str_starts_with(strtolower($header), $lower)));
        if ([] !== $started) {
            return $started;
        }
        $distance = \strlen($lower) < 6 ? 1 : 2;

        return array_values(array_filter($headers, static fn (string $header): bool => levenshtein($lower, strtolower($header)) <= $distance));
    }
}
