<?php

declare(strict_types=1);

namespace Atelier\Diagram\Parser;

use Atelier\Diagram\C4\C4Attributes;
use Atelier\Diagram\C4\C4BoundaryKind;
use Atelier\Diagram\C4\C4Diagram;
use Atelier\Diagram\C4\C4DiagramBuilder;
use Atelier\Diagram\C4\C4ElementKind;
use Atelier\Diagram\C4\C4View;
use Atelier\Diagram\Parser\Support\HeaderMatch;
use Atelier\Diagram\Parser\Support\HeaderParser;
use Atelier\Diagram\Parser\Support\LineParserRunner;
use Atelier\Diagram\Parser\Support\ParseErrors;
use Atelier\Diagram\Parser\Support\ParserDiagnosticCode;
use Atelier\Diagram\Parser\Support\ParserInputLimits;
use Atelier\Diagram\Parser\Support\ParserValues;
use Atelier\Diagram\Parser\Support\StatementMatcher;
use Atelier\Diagram\Parser\Support\StatementRule;
use Atelier\Diagram\Parser\Support\StatementRules;

/**
 * @implements MermaidDiagramParserInterface<C4Diagram>
 */
final class C4DiagramParser implements MermaidDiagramParserInterface
{
    private const string TITLE = 'c4.title';
    private const string BOUNDARY = 'c4.boundary';
    private const string CLOSE_BOUNDARY = 'c4.close_boundary';
    private const string CALL = 'c4.call';

    private ?Line $openBoundaryLine = null;

    public function parse(string $source, ?ParserInputLimits $limits = null, ?HeaderMatch $header = null): C4Diagram
    {
        [$source, $header] = HeaderParser::resolve($source, $limits, $header);
        $builder = new C4DiagramBuilder();
        if (null !== $header?->title) {
            $builder->title($header->title);
        }

        $this->openBoundaryLine = null;
        $runner = LineParserRunner::exact(['C4Context', 'C4Container', 'C4Component'], '"C4Context", "C4Container" or "C4Component"', '"C4Context"');

        return $runner->parseWithHeader(
            $source,
            $builder,
            function (C4DiagramBuilder $builder, Line $line): void {
                $this->parseLine($builder, $line);
            },
            static fn (C4DiagramBuilder $builder): C4Diagram => $builder->build(),
            $header,
            function (C4DiagramBuilder $builder, Line $headerLine): void {
                $this->finalize($builder, $headerLine);
            },
            $limits,
        );
    }

    private function parseLine(C4DiagramBuilder $builder, Line $line): void
    {
        $matcher = new StatementMatcher($line);

        if (null !== $match = $matcher->matchRule(self::rule(self::TITLE, '/^title\s+(.+)$/'))) {
            $builder->title(ParserValues::nonEmpty($line, $match->get(1), 'C4 title'));

            return;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::BOUNDARY, '/^(System_Boundary|Container_Boundary|Boundary)\((.*)\)\s*\{$/'))) {
            if (null !== $this->openBoundaryLine) {
                throw ParseErrors::syntax($line, 'Nested C4 boundaries are not supported');
            }

            [$args, $attributes] = $this->parseArguments($line, $match->get(2), 2, 2, 'C4 boundary');
            $builder->boundary($args[0], ParserValues::lineBreaks($args[1]), C4BoundaryKind::fromMacro($match->get(1)), $attributes);
            $this->openBoundaryLine = $line;

            return;
        }

        if (null !== $matcher->matchRule(self::rule(self::CLOSE_BOUNDARY, '/^\}$/'))) {
            if (null === $this->openBoundaryLine) {
                throw ParseErrors::unexpectedBlockEnd($line, 'C4 boundary');
            }

            $builder->endBoundary();
            $this->openBoundaryLine = null;

            return;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::CALL, '/^([A-Za-z_][A-Za-z0-9_]*)\((.*)\)$/'))) {
            $this->parseCall($builder, $line, $match->get(1), $match->get(2));

            return;
        }

        throw ParseErrors::unsupported($line, 'C4 diagram');
    }

    private function parseCall(C4DiagramBuilder $builder, Line $line, string $macro, string $source): void
    {
        if ('Rel' === $macro) {
            [$args, $attributes] = $this->parseArguments($line, $source, 3, 4, 'C4 relationship');
            $args = $this->texts($args, 2);
            $builder->relationship($args[0], $args[1], $args[2], $args[3] ?? null, $attributes);

            return;
        }

        if (!\in_array($macro, ['Person', 'Person_Ext', 'System', 'System_Ext', 'Container', 'Container_Ext', 'ContainerDb', 'Component', 'Component_Ext', 'ComponentDb'], true)) {
            throw ParseErrors::unsupported($line, 'C4 diagram');
        }

        $kind = C4ElementKind::fromMacro($macro);
        $people = \in_array($kind, [C4ElementKind::Person, C4ElementKind::PersonExternal, C4ElementKind::System, C4ElementKind::SystemExternal], true);
        [$args, $attributes] = $this->parseArguments($line, $source, 2, $people ? 3 : 4, 'C4 element');
        $args = $this->texts($args, 1);

        if ($people) {
            $builder->element($kind, $args[0], $args[1], null, $args[2] ?? null, attributes: $attributes);

            return;
        }

        $builder->element($kind, $args[0], $args[1], $args[2] ?? null, $args[3] ?? null, attributes: $attributes);
    }

    /**
     * The arguments from $first on are text: Mermaid breaks a line at each
     * `<br>` in them, as everywhere in a C4 diagram.
     *
     * @param array<int, string> $args
     *
     * @return array<int, string>
     */
    private function texts(array $args, int $first): array
    {
        foreach ($args as $index => $arg) {
            if ($index >= $first) {
                $args[$index] = ParserValues::lineBreaks($arg);
            }
        }

        return $args;
    }

    /**
     * The arguments and the `$sprite`, `$tags` and `$link` written
     * `$name="value"`, as Mermaid reads them: each argument fills the next
     * slot, a named one too, and an empty optional one is left out. A named
     * argument may stand in any slot past the required ones; given twice,
     * the last one counts.
     *
     * @return array{array<int, string>, C4Attributes}
     */
    private function parseArguments(Line $line, string $source, int $min, int $max, string $what): array
    {
        $args = [];
        $attributes = [];
        $slot = 0;
        $offset = 0;
        $length = \strlen($source);

        while ($offset < $length) {
            $offset = $this->skipWhitespace($source, $offset, $length);
            if ($offset >= $length) {
                break;
            }

            $quoted = '"' === $source[$offset];
            if (1 === preg_match('/\G\$([^=]*)=[ \t]*"([^"]*)"/', $source, $match, 0, $offset)) {
                $name = trim($match[1]);
                if (!\in_array($name, ['sprite', 'tags', 'link'], true)) {
                    throw ParseErrors::syntax($line, \sprintf('Unsupported C4 attribute "$%s"; this package reads $sprite, $tags and $link', $name), ParserDiagnosticCode::UnsupportedSyntax);
                }
                if ($slot < $min) {
                    throw ParseErrors::syntax($line, \sprintf('A %s needs its first %d arguments before "$%s"', $what, $min, $name));
                }
                $attributes[$name] = trim($match[2]);
                $offset += \strlen($match[0]);
            } elseif ($quoted) {
                ++$offset;
                $start = $offset;
                while ($offset < $length && '"' !== $source[$offset]) {
                    ++$offset;
                }
                if ($offset >= $length) {
                    throw ParseErrors::syntax($line, \sprintf('Invalid %s argument list', $what));
                }
                $args[$slot] = substr($source, $start, $offset - $start);
                ++$offset;
            } else {
                $start = $offset;
                while ($offset < $length && ',' !== $source[$offset] && '"' !== $source[$offset]) {
                    ++$offset;
                }
                $args[$slot] = trim(substr($source, $start, $offset - $start));
            }
            ++$slot;

            $offset = $this->skipWhitespace($source, $offset, $length);
            if ($offset >= $length) {
                break;
            }
            if ('"' === $source[$offset] || ($quoted && ',' !== $source[$offset])) {
                throw ParseErrors::syntax($line, \sprintf('Expected a comma after a %s argument; Mermaid ends a quoted text at its next double quote and has no escape for one', $what));
            }
            if (',' !== $source[$offset]) {
                throw ParseErrors::syntax($line, \sprintf('Invalid %s argument list', $what));
            }
            ++$offset;
        }

        $required = array_filter($args, static fn (string $arg, int $index): bool => $index < $min && '' !== trim($arg), \ARRAY_FILTER_USE_BOTH);
        if (\count($required) < $min || array_key_last($args) >= $max) {
            throw ParseErrors::syntax($line, \sprintf('Invalid %s argument count', $what));
        }

        return [array_filter($args, static fn (string $arg): bool => '' !== trim($arg)), new C4Attributes($attributes['sprite'] ?? null, $attributes['tags'] ?? null, $attributes['link'] ?? null)];
    }

    private function skipWhitespace(string $source, int $offset, int $length): int
    {
        while ($offset < $length && (' ' === $source[$offset] || "\t" === $source[$offset])) {
            ++$offset;
        }

        return $offset;
    }

    private function finalize(C4DiagramBuilder $builder, Line $header): void
    {
        $builder->view(C4View::from($header->content));
        if (null !== $this->openBoundaryLine) {
            throw ParseErrors::unclosedBlock($this->openBoundaryLine, 'C4 boundary', $this->openBoundaryLine);
        }
    }

    private static function rule(string $name, string $pattern): StatementRule
    {
        return StatementRules::get($name, $pattern);
    }
}
