<?php

declare(strict_types=1);

namespace Atelier\Diagram\Parser;

use Atelier\Diagram\ClassDiagram\ClassDiagram;
use Atelier\Diagram\ClassDiagram\ClassDiagramBuilder;
use Atelier\Diagram\ClassDiagram\ClassRelationKind;
use Atelier\Diagram\Model\Style;
use Atelier\Diagram\Parser\Support\ClassStyleOrder;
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
 * tokens with the marker on either side, and multiplicities. `classDef`,
 * `cssClass`, `class A:::name` and `style` style the classes, in the order
 * Mermaid applies them (see ClassStyleOrder). Namespaces, generics and
 * notes are rejected.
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
    private const string CLASS_DEF = 'class.class_def';
    private const string CSS_CLASS = 'class.css_class';
    private const string STYLE = 'class.style';

    /**
     * A style class name, as Mermaid's class diagram lexer reads it: a word.
     */
    private const string CLASS_NAME = '[A-Za-z_][A-Za-z0-9_]*';

    public function parse(string $source, ?ParserInputLimits $limits = null, ?HeaderMatch $header = null): ClassDiagram
    {
        $runner = LineParserRunner::exact(['classDiagram', 'classDiagram-v2'], '"classDiagram" or "classDiagram-v2"', '"classDiagram"');
        [$source, $header] = HeaderParser::resolve($source, $limits, $header);

        $builder = new ClassDiagramBuilder();
        if (null !== $header?->title) {
            $builder->title($header->title);
        }

        /** @var array{id: string, line: Line}|null $open class block being read */
        $open = null;
        $last = null;
        $order = new ClassStyleOrder();
        $statement = function (ClassDiagramBuilder $builder, Line $line) use (&$open, &$last, $order): void {
            $last = $line;
            if (null === $open) {
                $open = $this->parseLine($builder, $line, $order);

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
    private function parseLine(ClassDiagramBuilder $builder, Line $line, ClassStyleOrder $order): ?array
    {
        $matcher = new StatementMatcher($line);
        $id = IdentifierPattern::STRICT;

        if ($this->readStyle($builder, $line, $order)) {
            return null;
        }

        $styleClass = '(?::::('.self::CLASS_NAME.'))?';
        if (null !== $match = $matcher->matchRule(self::rule(self::CLASS_BLOCK, '/^class\s+('.$id.')'.$styleClass.'\s*\{(\s*\})?$/'))) {
            $this->declare($builder, $line, $order, $match->get(1), $match->optional(2) ?? '');

            return null === $match->optional(3) ? ['id' => $match->get(1), 'line' => $line] : null;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::CLASS_DECLARATION, '/^class\s+('.$id.')'.$styleClass.'$/'))) {
            $this->declare($builder, $line, $order, $match->get(1), $match->optional(2) ?? '');

            return null;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::STEREOTYPE, '/^<<\s*(.+?)\s*>>\s+('.$id.')$/'))) {
            $order->declare($match->get(2));
            $builder->class($match->get(2), $match->get(1));

            return null;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::MEMBER, '/^('.$id.')\s*:(?!:)\s*(.*)$/'))) {
            $member = ParserValues::nonEmptyLabel($line, $match->get(2), 'Class member');
            $order->declare($match->get(1));
            $builder->member($match->get(1), $member);

            return null;
        }

        $token = '<\|--|--\|>|<\|\.\.|\.\.\|>|\*--|--\*|o--|--o|<--|-->|<\.\.|\.\.>|--|\.\.';
        if (null !== $match = $matcher->matchRule(self::rule(self::RELATION, '/^('.$id.')\s*(?:"([^"]*)"\s*)?('.$token.')\s*(?:"([^"]*)"\s*)?('.$id.')(?:\s*:\s*(.*))?$/'))) {
            [$kind, $mirrored] = ClassRelationKind::fromToken($match->get(3)) ?? throw ParseErrors::unsupported($line, 'class diagram');
            $label = ParserValues::optionalMultilineLabel($line, $match->optional(6), 'Class relation');
            $left = ['id' => $match->get(1), 'cardinality' => '' !== $match->get(2) ? $match->get(2) : null];
            $right = ['id' => $match->get(5), 'cardinality' => '' !== $match->get(4) ? $match->get(4) : null];
            // The model keeps the marker on the target: `Animal <|-- Dog` is Dog extending Animal.
            [$from, $to] = $mirrored ? [$right, $left] : [$left, $right];
            $order->declare($left['id']);
            $order->declare($right['id']);
            $builder->class($left['id'])->class($right['id']);
            $builder->relation($from['id'], $to['id'], $label, $kind, $from['cardinality'], $to['cardinality']);

            return null;
        }

        throw ParseErrors::unsupported($line, 'class diagram');
    }

    /**
     * Reads `classDef`, `cssClass` and `style`.
     */
    private function readStyle(ClassDiagramBuilder $builder, Line $line, ClassStyleOrder $order): bool
    {
        $matcher = new StatementMatcher($line);
        $id = IdentifierPattern::STRICT;
        $class = self::CLASS_NAME;

        if (null !== $match = $matcher->matchRule(self::rule(self::CLASS_DEF, '/^classDef\s+('.$class.'(?:\s*,\s*'.$class.')*)\s+(.+)$/'))) {
            $style = Style::fromMermaid($match->get(2));
            foreach (preg_split('/\s*,\s*/', $match->get(1)) ?: [] as $name) {
                $order->define($line, $name, $style);
                $builder->classDef($name, $style);
            }

            return true;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::CSS_CLASS, '/^cssClass\s+"('.$id.'(?:,'.$id.')*)"\s+('.$class.')$/'))) {
            foreach (explode(',', $match->get(1)) as $target) {
                $order->give($line, $target, $match->get(2));
                $builder->addClass($match->get(2), $target);
            }

            return true;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::STYLE, '/^style\s+('.$id.')\s+(.+)$/'))) {
            $style = Style::fromMermaid($match->get(2));
            $order->style($line, $match->get(1), $style);
            $builder->style($match->get(1), $style);

            return true;
        }

        return false;
    }

    /**
     * Declares a class, then gives it the style class written after `:::`.
     */
    private function declare(ClassDiagramBuilder $builder, Line $line, ClassStyleOrder $order, string $id, string $class): void
    {
        $order->declare($id);
        $builder->class($id);
        if ('' !== $class) {
            $order->give($line, $id, $class);
            $builder->addClass($class, $id);
        }
    }

    private static function rule(string $name, string $pattern): StatementRule
    {
        return StatementRules::get($name, $pattern);
    }
}
