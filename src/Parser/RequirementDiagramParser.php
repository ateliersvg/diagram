<?php

declare(strict_types=1);

namespace Atelier\Diagram\Parser;

use Atelier\Diagram\Parser\Support\BlockScanner;
use Atelier\Diagram\Parser\Support\HeaderMatch;
use Atelier\Diagram\Parser\Support\HeaderParser;
use Atelier\Diagram\Parser\Support\IdentifierPattern;
use Atelier\Diagram\Parser\Support\LineParserRunner;
use Atelier\Diagram\Parser\Support\ParseErrors;
use Atelier\Diagram\Parser\Support\ParserDiagnosticCode;
use Atelier\Diagram\Parser\Support\ParserInputLimits;
use Atelier\Diagram\Parser\Support\ParserValues;
use Atelier\Diagram\Parser\Support\StatementMatcher;
use Atelier\Diagram\Parser\Support\StatementRule;
use Atelier\Diagram\Parser\Support\StatementRules;
use Atelier\Diagram\Requirement\RequirementDiagram;
use Atelier\Diagram\Requirement\RequirementDiagramBuilder;
use Atelier\Diagram\Requirement\RequirementNodeKind;
use Atelier\Diagram\Requirement\RequirementRelationshipKind;

/**
 * @implements MermaidDiagramParserInterface<RequirementDiagram>
 */
final class RequirementDiagramParser implements MermaidDiagramParserInterface
{
    private const string FIELD = 'requirement.field';
    private const string NODE = 'requirement.node';
    private const string RELATIONSHIP = 'requirement.relationship';
    private const string REVERSED_RELATIONSHIP = 'requirement.reversed_relationship';

    public function parse(string $source, ?ParserInputLimits $limits = null, ?HeaderMatch $header = null): RequirementDiagram
    {
        [$source, $header] = HeaderParser::resolve($source, $limits, $header);
        $blocks = new BlockScanner();
        // Nodes declared, and each relationship with its line: a
        // relationship may name a node declared after it, so they are
        // checked once the source is read, at their own line.
        /** @var array<string, true> $declared */
        $declared = [];
        /** @var list<array{0: Line, 1: array{string, string}}> $links */
        $links = [];
        $runner = LineParserRunner::exact(['requirementDiagram'], '"requirementDiagram"');

        $builder = new RequirementDiagramBuilder();
        if (null !== $header?->title) {
            $builder->title($header->title);
        }

        return $runner->parseWithHeader(
            $source,
            $builder,
            function (RequirementDiagramBuilder $builder, Line $line) use ($blocks, &$declared, &$links): void {
                $this->parseLine($builder, $line, $blocks, $declared, $links);
            },
            static fn (RequirementDiagramBuilder $builder): RequirementDiagram => $builder->build(),
            $header,
            static function (RequirementDiagramBuilder $_builder, Line $_header) use ($blocks, &$declared, &$links): void {
                $frame = $blocks->current();
                if (null !== $frame) {
                    throw ParseErrors::unclosedBlock($frame->startLine, \sprintf('requirement diagram node "%s"', $frame->id), $blocks->lastLine());
                }
                foreach ($links as [$line, $ends]) {
                    foreach ($ends as $end) {
                        if (!isset($declared[$end])) {
                            throw ParseErrors::syntax($line, \sprintf('Requirement relationship references unknown node "%s"', $end), ParserDiagnosticCode::SemanticError);
                        }
                    }
                }
            },
            $limits,
        );
    }

    /**
     * @param array<string, true>                            $declared
     * @param list<array{0: Line, 1: array{string, string}}> $links
     */
    private function parseLine(RequirementDiagramBuilder $builder, Line $line, BlockScanner $blocks, array &$declared, array &$links): void
    {
        $blocks->observe($line);

        $matcher = new StatementMatcher($line);
        $id = IdentifierPattern::STRICT;
        $currentNode = $blocks->current();

        if (null !== $currentNode) {
            if ('}' === $line->content) {
                $blocks->endExpected($line, 'requirement diagram', 'node');

                return;
            }

            if (null !== $match = $matcher->matchRule(self::rule(self::FIELD, '/^([A-Za-z][A-Za-z0-9_]*)\s*:\s*(.+)$/'))) {
                // A value is a bare word or sentence, or a quoted string,
                // which Mermaid reads up to the next double quote.
                $value = $match->get(2);
                if (str_starts_with($value, '"')) {
                    $value = 1 === preg_match('/^"([^"]*)"$/', $value, $quoted) ? $quoted[1] : throw ParseErrors::syntax($line, 'Mermaid ends a quoted value at its next double quote, with no escape: leave a value that holds quotes unquoted, as in text: say "hi"');
                }
                $builder->field($currentNode->id, $match->get(1), ParserValues::nonEmptyLabel($line, $value, 'Requirement field'));

                return;
            }

            throw ParseErrors::unsupported($line, 'requirement diagram node block');
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::NODE, '/^(requirement|element)\s+('.$id.')\s*\{$/'))) {
            $builder->node($match->get(2), RequirementNodeKind::fromKeyword($match->get(1)));
            $declared[$match->get(2)] = true;
            $blocks->begin('node', $match->get(2), $match->get(2), $line);

            return;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::RELATIONSHIP, '/^('.$id.')\s+-\s+('.RequirementRelationshipKind::pattern().')\s+->\s+('.$id.')$/'))) {
            $builder->relationship($match->get(1), RequirementRelationshipKind::fromToken($match->get(2)), $match->get(3));
            $links[] = [$line, [$match->get(1), $match->get(3)]];

            return;
        }

        // Written the other way round, as Mermaid allows: `b <- satisfies - a`.
        if (null !== $match = $matcher->matchRule(self::rule(self::REVERSED_RELATIONSHIP, '/^('.$id.')\s+<-\s+('.RequirementRelationshipKind::pattern().')\s+-\s+('.$id.')$/'))) {
            $builder->relationship($match->get(3), RequirementRelationshipKind::fromToken($match->get(2)), $match->get(1));
            $links[] = [$line, [$match->get(3), $match->get(1)]];

            return;
        }

        throw ParseErrors::unsupported($line, 'requirement diagram');
    }

    private static function rule(string $name, string $pattern): StatementRule
    {
        return StatementRules::get($name, $pattern);
    }
}
