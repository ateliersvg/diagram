<?php

declare(strict_types=1);

namespace Atelier\Diagram\Parser;

use Atelier\Diagram\ClassDiagram\ClassDiagram;
use Atelier\Diagram\ClassDiagram\ClassDiagramBuilder;
use Atelier\Diagram\ClassDiagram\ClassRelationKind;
use Atelier\Diagram\Parser\Support\HeaderMatch;
use Atelier\Diagram\Parser\Support\HeaderParser;
use Atelier\Diagram\Parser\Support\IdentifierPattern;
use Atelier\Diagram\Parser\Support\LineParserRunner;
use Atelier\Diagram\Parser\Support\ParseErrors;
use Atelier\Diagram\Parser\Support\ParserInputLimits;
use Atelier\Diagram\Parser\Support\ParserValues;
use Atelier\Diagram\Parser\Support\StatementMatcher;
use Atelier\Diagram\Parser\Support\StatementRule;
use Atelier\Diagram\Parser\Support\StatementRules;

/**
 * Parses Mermaid class diagrams:
 *
 *     classDiagram
 *     class Shape {
 *         <<interface>>
 *         +area() float
 *     }
 *     Circle ..|> Shape
 *     Order "1" --* "1..*" OrderLine : contains
 *
 * Class blocks, `Class : member` rows, stereotypes, the eight relation
 * tokens with the marker on either side, and multiplicities. Namespaces,
 * generics and notes are rejected.
 *
 * @implements MermaidDiagramParserInterface<ClassDiagram>
 */
final class ClassDiagramParser implements MermaidDiagramParserInterface
{
    private const string CLASS_DECLARATION = 'class.declaration';
    private const string CLASS_BLOCK = 'class.block';
    private const string STEREOTYPE = 'class.stereotype';
    private const string MEMBER = 'class.member';
    private const string RELATION = 'class.relation';

    public function parse(string $source, ?ParserInputLimits $limits = null, ?HeaderMatch $header = null): ClassDiagram
    {
        $runner = LineParserRunner::exact(['classDiagram'], '"classDiagram"');
        [$source, $header] = HeaderParser::resolve($source, $limits, $header);

        $builder = new ClassDiagramBuilder();
        if (null !== $header?->title) {
            $builder->title($header->title);
        }

        /** @var array{id: string, line: Line}|null $open class block being read */
        $open = null;
        $last = null;
        $statement = function (ClassDiagramBuilder $builder, Line $line) use (&$open, &$last): void {
            $last = $line;
            if (null === $open) {
                $open = $this->parseLine($builder, $line);

                return;
            }

            if ('}' === $line->content) {
                $open = null;

                return;
            }

            if (1 === preg_match('/^<<\s*(.+?)\s*>>$/', $line->content, $match)) {
                $builder->class($open['id'], $match[1]);

                return;
            }

            $builder->member($open['id'], $line->content);
        };
        $build = static fn (ClassDiagramBuilder $builder): ClassDiagram => $builder->build();
        $finalize = static function () use (&$open, &$last): void {
            if (null !== $open) {
                throw ParseErrors::unclosedBlock($open['line'], \sprintf('class "%s"', $open['id']), $last);
            }
        };

        return $runner->parseWithHeader($source, $builder, $statement, $build, $header, $finalize, $limits);
    }

    /**
     * @return array{id: string, line: Line}|null the class block the statement opened, if any
     */
    private function parseLine(ClassDiagramBuilder $builder, Line $line): ?array
    {
        $matcher = new StatementMatcher($line);
        $id = IdentifierPattern::STRICT;

        if (null !== $match = $matcher->matchRule(self::rule(self::CLASS_BLOCK, '/^class\s+('.$id.')\s*\{(\s*\})?$/'))) {
            $builder->class($match->get(1));

            return null === $match->optional(2) ? ['id' => $match->get(1), 'line' => $line] : null;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::CLASS_DECLARATION, '/^class\s+('.$id.')$/'))) {
            $builder->class($match->get(1));

            return null;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::STEREOTYPE, '/^<<\s*(.+?)\s*>>\s+('.$id.')$/'))) {
            $builder->class($match->get(2), $match->get(1));

            return null;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::MEMBER, '/^('.$id.')\s*:\s*(.*)$/'))) {
            $member = ParserValues::nonEmptyLabel($line, $match->get(2), 'Class member');
            $builder->member($match->get(1), $member);

            return null;
        }

        $token = '<\|--|--\|>|<\|\.\.|\.\.\|>|\*--|--\*|o--|--o|<--|-->|<\.\.|\.\.>|--|\.\.';
        if (null !== $match = $matcher->matchRule(self::rule(self::RELATION, '/^('.$id.')\s*(?:"([^"]*)"\s*)?('.$token.')\s*(?:"([^"]*)"\s*)?('.$id.')(?:\s*:\s*(.*))?$/'))) {
            [$kind, $mirrored] = ClassRelationKind::fromToken($match->get(3)) ?? throw ParseErrors::unsupported($line, 'class diagram');
            $label = ParserValues::optionalNonEmptyLabel($line, $match->optional(6), 'Class relation');
            $left = ['id' => $match->get(1), 'cardinality' => '' !== $match->get(2) ? $match->get(2) : null];
            $right = ['id' => $match->get(5), 'cardinality' => '' !== $match->get(4) ? $match->get(4) : null];
            // The model keeps the marker on the target: `Animal <|-- Dog` is Dog extending Animal.
            [$from, $to] = $mirrored ? [$right, $left] : [$left, $right];
            $builder->class($left['id'])->class($right['id']);
            $builder->relation($from['id'], $to['id'], $label, $kind, $from['cardinality'], $to['cardinality']);

            return null;
        }

        throw ParseErrors::unsupported($line, 'class diagram');
    }

    private static function rule(string $name, string $pattern): StatementRule
    {
        return StatementRules::get($name, $pattern);
    }
}
