<?php

declare(strict_types=1);

namespace Atelier\Diagram\Parser;

use Atelier\Diagram\Er\ErDiagram;
use Atelier\Diagram\Er\ErDiagramBuilder;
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

/**
 * Parses Mermaid ER diagrams: entities, their attribute blocks and the
 * relationships between them. `classDef`, `class`, `style` and the
 * `:::name` of an entity or a relationship end style the entities; Mermaid
 * styles only an entity declared above the statement.
 *
 * @implements MermaidDiagramParserInterface<ErDiagram>
 */
final class ErDiagramParser implements MermaidDiagramParserInterface
{
    private const string ATTRIBUTE = 'er.attribute';
    private const string ENTITY = 'er.entity';
    private const string RELATIONSHIP = 'er.relationship';
    private const string BARE_ENTITY = 'er.bare_entity';
    private const string CLASS_DEF = 'er.class_def';
    private const string CLASS_STATEMENT = 'er.class';
    private const string STYLE = 'er.style';

    /**
     * One class name or several, comma separated.
     */
    private const string CLASS_LIST = '[A-Za-z_][A-Za-z0-9_-]*(?:\s*,\s*[A-Za-z_][A-Za-z0-9_-]*)*';

    /**
     * Entity names may carry hyphens, as in `LINE-ITEM`.
     */
    private const string ENTITY_ID = '[A-Za-z_][A-Za-z0-9_-]*';

    public function parse(string $source, ?ParserInputLimits $limits = null, ?HeaderMatch $header = null): ErDiagram
    {
        $blocks = new BlockScanner();
        $runner = LineParserRunner::exact(['erDiagram'], '"erDiagram"');
        [$source, $header] = HeaderParser::resolve($source, $limits, $header);

        $builder = new ErDiagramBuilder();
        if (null !== $header?->title) {
            $builder->title($header->title);
        }

        /** @var array<string, true> $known entities declared so far */
        $known = [];
        $statement = function (ErDiagramBuilder $builder, Line $line) use ($blocks, &$known): void {
            $this->parseLine($builder, $line, $blocks, $known);
        };
        $build = static fn (ErDiagramBuilder $builder): ErDiagram => $builder->build();
        $finalize = static function (ErDiagramBuilder $_builder, Line $_header) use ($blocks): void {
            $frame = $blocks->current();
            if (null !== $frame) {
                throw ParseErrors::unclosedBlock($frame->startLine, \sprintf('ER entity "%s"', $frame->id), $blocks->lastLine());
            }
        };

        return $runner->parseWithHeader($source, $builder, $statement, $build, $header, $finalize, $limits);
    }

    /**
     * @param array<string, true> $known entities declared so far
     */
    private function parseLine(ErDiagramBuilder $builder, Line $line, BlockScanner $blocks, array &$known): void
    {
        $blocks->observe($line);

        $matcher = new StatementMatcher($line);
        $id = self::ENTITY_ID;
        $currentEntity = $blocks->current();

        if (null !== $currentEntity) {
            if ('}' === $line->content) {
                $blocks->endExpected($line, 'ER', 'entity');

                return;
            }

            if (null !== $match = $matcher->matchRule(self::rule(self::ATTRIBUTE, '/^(\S+)\s+('.IdentifierPattern::STRICT.')(?:\s+((?:PK|FK|UK)(?:\s*,\s*(?:PK|FK|UK))*))?(?:\s+"([^"]*)")?$/'))) {
                $keys = $match->optional(3);
                $comment = $match->optional(4);
                $builder->attribute(
                    $currentEntity->id,
                    $match->get(1),
                    $match->get(2),
                    null === $keys || '' === $keys ? [] : ParserValues::commaSeparated($line, $keys, 'ER attribute keys'),
                    null === $comment ? null : ParserValues::nonEmpty($line, $comment, 'ER attribute comment'),
                );

                return;
            }

            throw ParseErrors::unsupported($line, 'ER entity block');
        }

        if ($this->readStyle($builder, $line, $known)) {
            return;
        }

        $classes = '(?::::('.self::CLASS_LIST.'))?';
        if (null !== $match = $matcher->matchRule(self::rule(self::ENTITY, '/^('.$id.')'.$classes.'\s*\{$/'))) {
            $this->declare($line, $builder, $known, $match->get(1), $match->optional(2) ?? '');
            $blocks->begin('entity', $match->get(1), $match->get(1), $line);

            return;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::BARE_ENTITY, '/^('.$id.')'.$classes.'$/'))) {
            $this->declare($line, $builder, $known, $match->get(1), $match->optional(2) ?? '');

            return;
        }

        // Each side takes its own tokens (`}o` left, `o{` right); the mirrored
        // spelling this parser accepted before still reads.
        $end = '\|o|o\||\|\||\}o|o\{|\}\||\|\{';
        if (null !== $match = $matcher->matchRule(self::rule(self::RELATIONSHIP, '/^('.$id.')'.$classes.'\s+('.$end.')(--|\.\.)('.$end.')\s+('.$id.')'.$classes.'(?:\s*:\s*(.+))?$/'))) {
            $label = $match->optional(8);
            if (null !== $label && 1 === preg_match('/^"([^"]*)"$/', trim($label), $quoted)) {
                // `: ""` is Mermaid's way to write a relationship without a label.
                $label = '' === trim($quoted[1]) ? null : $quoted[1];
            } elseif (null !== $label && str_contains($label, '"')) {
                throw ParseErrors::syntax($line, 'An ER relationship label is one quoted string or plain text without quotes');
            }
            $builder->relationship(
                $match->get(1),
                $match->get(3),
                $match->get(6),
                $match->get(5),
                ParserValues::optionalMultilineLabel($line, $label, 'ER relationship'),
                '--' === $match->get(4),
            );
            // Mermaid adds both entities, then gives each its classes.
            $this->declare($line, $builder, $known, $match->get(1), $match->get(2));
            $this->declare($line, $builder, $known, $match->get(6), $match->optional(7) ?? '');

            return;
        }

        throw ParseErrors::unsupported($line, 'ER diagram');
    }

    /**
     * Reads `classDef`, `class` and `style`.
     *
     * @param array<string, true> $known
     */
    private function readStyle(ErDiagramBuilder $builder, Line $line, array $known): bool
    {
        $matcher = new StatementMatcher($line);
        $ids = self::ENTITY_ID.'(?:\s*,\s*'.self::ENTITY_ID.')*';

        if (null !== $match = $matcher->matchRule(self::rule(self::CLASS_DEF, '/^classDef\s+('.self::CLASS_LIST.')\s+(.+)$/'))) {
            self::withoutDot($line, $match->get(2));
            foreach (self::classes($line, $match->get(1)) as $name) {
                $builder->classDef($name, $match->get(2));
            }

            return true;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::CLASS_STATEMENT, '/^class\s+('.$ids.')\s+('.self::CLASS_LIST.')$/'))) {
            foreach (self::split($match->get(1)) as $target) {
                self::known($line, $known, $target);
                foreach (self::classes($line, $match->get(2)) as $name) {
                    $builder->addClass($name, $target);
                }
            }

            return true;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::STYLE, '/^style\s+('.$ids.')\s+(.+)$/'))) {
            self::withoutDot($line, $match->get(2));
            foreach (self::split($match->get(1)) as $target) {
                self::known($line, $known, $target);
                $builder->style($target, $match->get(2));
            }

            return true;
        }

        return false;
    }

    /**
     * Declares an entity, then gives it the classes written after `:::`.
     *
     * @param array<string, true> $known
     */
    private function declare(Line $line, ErDiagramBuilder $builder, array &$known, string $id, string $classes): void
    {
        $builder->entity($id);
        $known[$id] = true;
        foreach ('' !== $classes ? self::classes($line, $classes) : [] as $name) {
            $builder->addClass($name, $id);
        }
    }

    /**
     * @param array<string, true> $known
     */
    private static function known(Line $line, array $known, string $id): void
    {
        if (!isset($known[$id])) {
            throw ParseErrors::syntax($line, \sprintf('"%s" names no entity declared above: Mermaid styles only those', $id), ParserDiagnosticCode::SemanticError);
        }
    }

    /**
     * Mermaid's ER lexer reads no dot in a style, so `stroke-width:1.5px`
     * fails there.
     */
    private static function withoutDot(Line $line, string $style): void
    {
        if (str_contains($style, '.')) {
            throw ParseErrors::syntax($line, 'Mermaid\'s ER grammar reads no dot in a style: write "2px", not "1.5px"', ParserDiagnosticCode::UnsupportedSyntax);
        }
    }

    /**
     * @return list<string>
     */
    private static function split(string $list): array
    {
        return preg_split('/\s*,\s*/', $list) ?: [];
    }

    /**
     * Class names, checked on the line that gives them: Mermaid's ER lexer
     * reads some words as keywords, never as a class.
     *
     * @return list<string>
     */
    private static function classes(Line $line, string $list): array
    {
        $names = self::split($list);
        foreach ($names as $name) {
            if (ErDiagram::readsAsKeyword($name)) {
                throw ParseErrors::syntax($line, \sprintf('ER style class "%s" is a word Mermaid\'s ER grammar reads as a keyword', $name), ParserDiagnosticCode::SemanticError);
            }
        }

        return $names;
    }

    private static function rule(string $name, string $pattern): StatementRule
    {
        return StatementRules::get($name, $pattern);
    }
}
