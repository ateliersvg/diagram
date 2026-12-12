<?php

declare(strict_types=1);

namespace Atelier\Diagram\Parser;

use Atelier\Diagram\Block\BlockDiagram;
use Atelier\Diagram\Block\BlockDiagramBuilder;
use Atelier\Diagram\Flow\FlowLine;
use Atelier\Diagram\Model\ArrowHead;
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
 * Parses two spellings of a block diagram.
 *
 * `block-beta` is the Mermaid grammar and the form toMermaid() writes, also
 * read under the bare `block` header:
 *
 *     block-beta
 *         columns 2
 *         block:Core["Core"]
 *             Solver["Solver"] Grid["Grid"]
 *         end
 *         Cache
 *         Solver -- "fills" --> Cache
 *
 * `columns` (of the diagram, or of the group it stands in), `space:2` and
 * the `:2` width of a block or a group are kept and laid out as Mermaid
 * lays them out. `classDef`, `class` and `style` style the blocks declared above
 * them, as Mermaid does. Shapes other than the rectangle and nested blocks
 * are rejected.
 *
 * `block` with `block Solver [Solver]`, `group Core [Core]` and
 * `A -> B : label` lines is the Atelier dialect of earlier releases, still
 * read.
 *
 * @implements MermaidDiagramParserInterface<BlockDiagram>
 */
final class BlockDiagramParser implements MermaidDiagramParserInterface
{
    private const string TITLE = 'block.title';
    private const string BLOCK = 'block.block';
    private const string GROUP = 'block.group';
    private const string RELATIONSHIP = 'block.relationship';
    private const string BETA_GROUP = 'block.beta_group';
    private const string BETA_EDGE = 'block.beta_edge';
    private const string BETA_HINT = 'block.beta_hint';
    private const string CLASS_DEF = 'block.class_def';
    private const string CLASS_STATEMENT = 'block.class';
    private const string STYLE = 'block.style';

    /**
     * A class name, as Mermaid's block lexer reads it: a word.
     */
    private const string CLASS_NAME = '[A-Za-z_][A-Za-z0-9_]*';

    public function parse(string $source, ?ParserInputLimits $limits = null, ?HeaderMatch $header = null): BlockDiagram
    {
        [$source, $header] = HeaderParser::resolve($source, $limits, $header);
        $builder = new BlockDiagramBuilder();
        if (null !== $header?->title) {
            $builder->title($header->title);
        }
        $groups = new BlockScanner();
        $runner = LineParserRunner::exact(['block', 'block-beta'], '"block" or "block-beta"', '"block"');

        // Only the Atelier dialect declares `block Solver` and `group Core`
        // with a space, a `title` line or a `->` arrow; everything else is
        // the Mermaid grammar.
        $beta = 'block-beta' === $header?->line->content
            || 1 !== preg_match('/^[ \t]*(?:(?:block|group)[ \t]+[A-Za-z_]|title[ \t]|[A-Za-z_]\w*[ \t]*->)/m', $source);

        /** @var array<string, bool> $known block ids declared so far => whether the id names a group */
        $known = [];

        return $runner->parseWithHeader(
            $source,
            $builder,
            function (BlockDiagramBuilder $builder, Line $line) use ($groups, $beta, &$known): void {
                $beta ? $this->parseBetaLine($builder, $line, $groups, $known) : $this->parseLine($builder, $line, $groups);
            },
            static fn (BlockDiagramBuilder $builder): BlockDiagram => $builder->build(),
            $header,
            static function (BlockDiagramBuilder $_builder, Line $_header) use ($groups): void {
                $frame = $groups->current();
                if (null !== $frame) {
                    throw ParseErrors::unclosedBlock($frame->startLine, \sprintf('block group "%s"', $frame->id), $groups->lastLine());
                }
            },
            $limits,
        );
    }

    /**
     * @param array<string, bool> $known
     */
    private function parseBetaLine(BlockDiagramBuilder $builder, Line $line, BlockScanner $groups, array &$known): void
    {
        $groups->observe($line);
        $matcher = new StatementMatcher($line);
        $id = IdentifierPattern::STRICT;
        $label = '(?:\["([^"]*)"\]|\[([^\]"]*)\])?';

        // `columns auto` is the default: every block on one row.
        if (null !== $match = $matcher->matchRule(self::rule(self::BETA_HINT, '/^columns\s+(?:(\d+)|auto)$/'))) {
            $columns = $match->optional(1);
            if (null !== $columns && '' !== $columns) {
                if ((int) $columns < 1) {
                    throw ParseErrors::syntax($line, 'A block grid has at least one column', ParserDiagnosticCode::SemanticError);
                }
                $builder->columns((int) $columns);
            }

            return;
        }

        if ($this->readStyle($builder, $line, $known)) {
            return;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::BETA_GROUP, '/^block(?::('.$id.'))?'.$label.'(?::(\d+))?$/'))) {
            if (null !== $groups->current()) {
                throw ParseErrors::syntax($line, 'Nested block groups are not supported yet', ParserDiagnosticCode::NestedBlock);
            }
            $groupId = $match->optional(1);
            if (null === $groupId || '' === $groupId) {
                throw ParseErrors::syntax($line, 'A block group needs an id, written "block:id"', ParserDiagnosticCode::UnsupportedSyntax);
            }
            $text = self::firstFilled($match->optional(2), $match->optional(3));
            $builder->beginGroup($groupId, $text, self::width($line, $match->optional(4)));
            $known[$groupId] = true;
            $groups->begin('group', $groupId, $text ?? $groupId, $line);

            return;
        }

        if ('end' === $line->content) {
            $frame = $groups->current();
            null !== $frame ? $groups->endExpected($line, 'block diagram', 'group') : $groups->end($line, 'block diagram');
            $builder->endGroup();

            return;
        }

        // As in Mermaid, the link that closes sets the stroke, `==` thick,
        // `.-` dotted, and its last character the head: `>` an arrow, `x` a
        // cross, none otherwise.
        if (null !== $match = $matcher->matchRule(self::rule(self::BETA_EDGE, '/^('.$id.')\s*(?:([xo<]?)(?:--|==|-\.)\s*"([^"]*)"\s*)?([xo<]?)(--+[-xo>]|==+[=xo>]|-?\.+-[xo>]?)\s*('.$id.')$/'))) {
            $link = $match->get(5);
            if ('' !== $match->optional(2).$match->get(4)) {
                throw ParseErrors::syntax($line, 'Unsupported block diagram syntax: links with a head at the start are not supported; write one link each way', ParserDiagnosticCode::UnsupportedSyntax);
            }
            if (str_ends_with($link, 'o')) {
                throw ParseErrors::syntax($line, 'Unsupported block diagram syntax: circle-ended links are not supported; use "-->", "---" or "--x"', ParserDiagnosticCode::UnsupportedSyntax);
            }
            $builder->relationship($match->get(1), $match->get(6), self::firstFilled($match->optional(3)), match (true) {
                str_contains($link, '==') => FlowLine::Thick,
                str_contains($link, '.-') => FlowLine::Dotted,
                default => FlowLine::Solid,
            }, match ($link[-1]) {
                '>' => ArrowHead::Arrow,
                'x' => ArrowHead::Cross,
                default => ArrowHead::None,
            });
            $known[$match->get(1)] ??= false;
            $known[$match->get(6)] ??= false;

            return;
        }

        // A style statement readStyle() did not take is not a row of blocks.
        if (1 === preg_match('/^(?:classDef|class|style)(?:\s|$)/', $line->content)) {
            throw ParseErrors::unsupported($line, 'block diagram');
        }

        // What is left is a row of blocks: `Solver["Solver"] space Grid:2`.
        $offset = 0;
        $length = \strlen($line->content);
        while ($offset < $length) {
            if (1 !== preg_match('/\G('.$id.')'.$label.'(?::(\d+))?(?:\s+|$)/', $line->content, $block, 0, $offset)) {
                throw ParseErrors::unsupported($line, 'block diagram');
            }
            $offset += \strlen($block[0]);
            $width = self::width($line, $block[4] ?? null);
            if ('space' === $block[1] && '' === ($block[2] ?? '') && '' === ($block[3] ?? '')) {
                $builder->space($width);
                continue;
            }
            $builder->block($block[1], self::firstFilled($block[2] ?? null, $block[3] ?? null), $width);
            $known[$block[1]] = false;
        }
    }

    /**
     * Reads `classDef`, `class` and `style`. Mermaid styles only a block
     * declared above: a class given earlier hides the block, and a style
     * given earlier fails.
     *
     * @param array<string, bool> $known
     */
    private function readStyle(BlockDiagramBuilder $builder, Line $line, array $known): bool
    {
        $matcher = new StatementMatcher($line);
        $id = IdentifierPattern::STRICT;

        if (null !== $match = $matcher->matchRule(self::rule(self::CLASS_DEF, '/^classDef\s+('.self::CLASS_NAME.')\s+(.+)$/'))) {
            if (0 === strcasecmp($match->get(1), 'default')) {
                throw ParseErrors::syntax($line, 'A block diagram takes no "default" class: Mermaid applies it only to the blocks with no class', ParserDiagnosticCode::UnsupportedSyntax);
            }
            $builder->classDef($match->get(1), $match->get(2));

            return true;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::CLASS_STATEMENT, '/^class\s+('.$id.'(?:,'.$id.')*)\s+('.self::CLASS_NAME.')$/'))) {
            foreach (explode(',', $match->get(1)) as $target) {
                self::styledBlock($line, $known, $target);
                $builder->addClass($match->get(2), $target);
            }

            return true;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::STYLE, '/^style\s+('.$id.')\s+(.+)$/'))) {
            self::styledBlock($line, $known, $match->get(1));
            $builder->style($match->get(1), $match->get(2));

            return true;
        }

        return false;
    }

    /**
     * @param array<string, bool> $known
     */
    private static function styledBlock(Line $line, array $known, string $id): void
    {
        $group = $known[$id] ?? throw ParseErrors::syntax($line, \sprintf('"%s" names no block declared above: Mermaid styles only those', $id), ParserDiagnosticCode::SemanticError);
        if ($group) {
            throw ParseErrors::syntax($line, \sprintf('Group "%s" cannot take a class or a style: Mermaid draws a group\'s classes over its style', $id), ParserDiagnosticCode::UnsupportedSyntax);
        }
    }

    /**
     * The `:2` written after a block, a group or a space; 1 without one.
     */
    private static function width(Line $line, ?string $written): int
    {
        if (null === $written || '' === $written) {
            return 1;
        }
        if ((int) $written < 1) {
            throw ParseErrors::syntax($line, 'A block spans at least one column', ParserDiagnosticCode::SemanticError);
        }

        return (int) $written;
    }

    /**
     * The label that was written, as an empty one falls back to the id. A
     * `<br>` in it is a line break.
     */
    private static function firstFilled(?string ...$values): ?string
    {
        foreach ($values as $value) {
            $value = trim(ParserValues::lineBreaks($value ?? ''));
            if ('' !== $value) {
                return $value;
            }
        }

        return null;
    }

    private function parseLine(BlockDiagramBuilder $builder, Line $line, BlockScanner $groups): void
    {
        $groups->observe($line);

        $matcher = new StatementMatcher($line);
        $id = IdentifierPattern::STRICT;

        if (null !== $match = $matcher->matchRule(self::rule(self::TITLE, '/^title\s+(.+)$/'))) {
            $builder->title(ParserValues::nonEmptyLabel($line, $match->get(1), 'Block title'));

            return;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::BLOCK, '/^block\s+('.$id.')(?:\s+\[(.+)\])?$/'))) {
            $builder->block($match->get(1), ParserValues::optionalMultilineLabel($line, $match->optional(2), 'Block'));

            return;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::GROUP, '/^group\s+('.$id.')(?:\s+\[(.+)\])?$/'))) {
            if (null !== $groups->current()) {
                throw ParseErrors::syntax($line, 'Nested block groups are not supported yet', ParserDiagnosticCode::NestedBlock);
            }
            $label = ParserValues::optionalMultilineLabel($line, $match->optional(2), 'Block group');
            $builder->beginGroup($match->get(1), $label);
            $groups->begin('group', $match->get(1), $label ?? $match->get(1), $line);

            return;
        }

        if ('end' === $line->content) {
            $frame = $groups->current();
            null !== $frame ? $groups->endExpected($line, 'block diagram', 'group') : $groups->end($line, 'block diagram');
            $builder->endGroup();

            return;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::RELATIONSHIP, '/^('.$id.')\s*->\s*('.$id.')(?:\s*:\s*(.+))?$/'))) {
            $builder->relationship($match->get(1), $match->get(2), ParserValues::optionalMultilineLabel($line, $match->optional(3), 'Block relationship'));

            return;
        }

        throw ParseErrors::unsupported($line, 'block diagram');
    }

    private static function rule(string $name, string $pattern): StatementRule
    {
        return StatementRules::get($name, $pattern);
    }
}
