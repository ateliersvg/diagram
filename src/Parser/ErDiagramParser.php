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
use Atelier\Diagram\Parser\Support\ParserInputLimits;
use Atelier\Diagram\Parser\Support\ParserValues;
use Atelier\Diagram\Parser\Support\StatementMatcher;
use Atelier\Diagram\Parser\Support\StatementRule;
use Atelier\Diagram\Parser\Support\StatementRules;

/**
 * @implements MermaidDiagramParserInterface<ErDiagram>
 */
final class ErDiagramParser implements MermaidDiagramParserInterface
{
    private const string ATTRIBUTE = 'er.attribute';
    private const string ENTITY = 'er.entity';
    private const string RELATIONSHIP = 'er.relationship';
    private const string BARE_ENTITY = 'er.bare_entity';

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

        $statement = function (ErDiagramBuilder $builder, Line $line) use ($blocks): void {
            $this->parseLine($builder, $line, $blocks);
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

    private function parseLine(ErDiagramBuilder $builder, Line $line, BlockScanner $blocks): void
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

        if (null !== $match = $matcher->matchRule(self::rule(self::ENTITY, '/^('.$id.')\s*\{$/'))) {
            $builder->entity($match->get(1));
            $blocks->begin('entity', $match->get(1), $match->get(1), $line);

            return;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::BARE_ENTITY, '/^('.$id.')$/'))) {
            $builder->entity($match->get(1));

            return;
        }

        // Each side takes its own tokens (`}o` left, `o{` right); the mirrored
        // spelling this parser accepted before still reads.
        $end = '\|o|o\||\|\||\}o|o\{|\}\||\|\{';
        if (null !== $match = $matcher->matchRule(self::rule(self::RELATIONSHIP, '/^('.$id.')\s+('.$end.')(--|\.\.)('.$end.')\s+('.$id.')(?:\s*:\s*(.+))?$/'))) {
            $label = $match->optional(6);
            if (null !== $label && 1 === preg_match('/^"([^"]*)"$/', trim($label), $quoted)) {
                $label = $quoted[1];
            } elseif (null !== $label && str_contains($label, '"')) {
                throw ParseErrors::syntax($line, 'An ER relationship label is one quoted string or plain text without quotes');
            }
            $builder->relationship(
                $match->get(1),
                $match->get(2),
                $match->get(5),
                $match->get(4),
                ParserValues::optionalNonEmptyLabel($line, $label, 'ER relationship'),
                '--' === $match->get(3),
            );

            return;
        }

        throw ParseErrors::unsupported($line, 'ER diagram');
    }

    private static function rule(string $name, string $pattern): StatementRule
    {
        return StatementRules::get($name, $pattern);
    }
}
