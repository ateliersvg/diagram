<?php

declare(strict_types=1);

namespace Atelier\Diagram\Parser\Support;

use Atelier\Diagram\Parser\Line;

/**
 * Reads what surrounds a Mermaid diagram body, once, for every grammar.
 *
 * Frontmatter, accessibility statements and comment lines are common to all
 * Mermaid diagrams, and the grammars that end statements with `;` share one
 * rule for it. Handling them here keeps each grammar focused on its own
 * statements. A `%%` comment takes a whole line, as in Mermaid: inside a
 * statement, `%%` and `;` are text. The normalized source keeps
 * the line numbering of the input, so diagnostics still point at the line
 * the author wrote.
 *
 * In lenient mode, presentation statements (classes, styles, links) are
 * dropped and reported as warnings, so the structure still renders.
 */
final readonly class Preamble
{
    private const array PRESENTATION = [
        'flowchart' => '/^(?:click\s|direction\s+(?:TB|TD|BT|LR|RL)$)/',
        'graph' => '/^(?:click\s|direction\s+(?:TB|TD|BT|LR|RL)$)/',
        'stateDiagram' => '/^(?:classDef\s|class\s+\S+\s+\S|style\s)/',
        'stateDiagram-v2' => '/^(?:classDef\s|class\s+\S+\s+\S|style\s)/',
        'classDiagram' => '/^(?:classDef\s|cssClass\s|style\s|click\s|link\s|callback\s)/',
        'erDiagram' => '/^(?:classDef\s|class\s+\S+\s+\S|style\s)/',
        'mindmap' => '/^:::?\S/',
        'block' => '/^(?:classDef\s|class\s+\S+\s+\S|style\s)/',
        'block-beta' => '/^(?:classDef\s|class\s+\S+\s+\S|style\s)/',
        'sequenceDiagram' => '/^(?:links?\s|properties\s)/',
        'gantt' => '/^(?:(?i:click)\s|(?i:todayMarker)\s(?!off$)|(?i:topAxis)$)/',
        'C4Context' => '/^Update[A-Za-z]+\(.*\)$/',
        'C4Container' => '/^Update[A-Za-z]+\(.*\)$/',
        'C4Component' => '/^Update[A-Za-z]+\(.*\)$/',
    ];

    /**
     * Grammars whose Mermaid lexer reads `;` as the end of a statement.
     */
    private const array TERMINATED_GRAMMARS = ['flowchart', 'graph', 'sequenceDiagram', 'erDiagram', 'requirementDiagram'];

    private const array INLINE_CLASS_GRAMMARS = ['stateDiagram', 'stateDiagram-v2', 'classDiagram', 'erDiagram'];

    /**
     * Grammars that read `classDef`, `class`, `style` and `linkStyle`: in
     * lenient mode, the parser drops those it rejects (see withoutStyleAt()).
     */
    private const array STYLED_GRAMMARS = ['flowchart', 'graph'];

    private const string STYLE_STATEMENT = '/^(?:classDef|class|style|linkStyle)\s/';

    /**
     * @param list<ParserDiagnostic> $warnings
     */
    private function __construct(
        public string $source,
        public ?string $title,
        public ?string $accessibleTitle,
        public ?string $accessibleDescription,
        public array $warnings,
        private bool $dropsStyles = false,
    ) {
    }

    /**
     * In lenient mode, the same source without the style statement at
     * $lineNumber, which the parser rejected, and a warning in its place;
     * null when that line is no style statement to drop.
     */
    public function withoutStyleAt(int $lineNumber): ?self
    {
        $lines = explode("\n", $this->source);
        $trimmed = trim($lines[$lineNumber - 1] ?? '');
        if (!$this->dropsStyles || 1 !== preg_match(self::STYLE_STATEMENT, $trimmed)) {
            return null;
        }

        $lines[$lineNumber - 1] = '';
        $warnings = [...$this->warnings, self::ignored(new Line($lineNumber, $trimmed), 'presentation statement')];
        usort($warnings, static fn (ParserDiagnostic $a, ParserDiagnostic $b): int => $a->span->startLine <=> $b->span->startLine);

        return new self(implode("\n", $lines), $this->title, $this->accessibleTitle, $this->accessibleDescription, $warnings, true);
    }

    /**
     * Whether $statement, in a diagram whose header keyword is $keyword, only
     * changes the look: a statement a lenient parse drops whole. An inline
     * `:::class` is not one: a lenient parse strips it and reads the rest.
     */
    public static function isPresentation(string $keyword, string $statement): bool
    {
        $statement = trim($statement);

        return (isset(self::PRESENTATION[$keyword]) && 1 === preg_match(self::PRESENTATION[$keyword], $statement))
            || (\in_array($keyword, self::STYLED_GRAMMARS, true) && 1 === preg_match(self::STYLE_STATEMENT, $statement));
    }

    public static function read(string $source, ?ParserInputLimits $limits = null, bool $strict = true): self
    {
        $limits ??= ParserInputLimits::default();
        $length = \strlen($source);
        if ($length > $limits->maxSourceBytes) {
            throw ParseErrors::sourceTooLarge($length, $limits->maxSourceBytes);
        }

        $lines = [];
        $offset = 0;
        while (null !== ($read = LineBreakScanner::read($source, $offset, $length))) {
            [$raw, $offset] = $read;
            if (\strlen($raw) > $limits->maxLineBytes) {
                throw ParseErrors::lineTooLong(\count($lines) + 1, $raw, $limits->maxLineBytes);
            }
            $lines[] = $raw;
        }

        $accessibleTitle = null;
        $accessibleDescription = null;
        $warnings = [];
        $keyword = null;
        $count = \count($lines);
        [$index, $title] = self::readFrontmatter($lines);
        for ($blank = 0; $blank < $index; ++$blank) {
            $lines[$blank] = '';
        }

        for (; $index < $count; ++$index) {
            $trimmed = trim($lines[$index]);
            if ('' === $trimmed || str_starts_with($trimmed, '%%')) {
                continue;
            }

            if (null === $keyword) {
                $keyword = rtrim(HeaderParser::keyword($trimmed), ';');
                if (\in_array($keyword, self::TERMINATED_GRAMMARS, true)) {
                    $lines[$index] = self::stripTerminator($lines[$index]);
                }
                continue;
            }

            if (\in_array($keyword, self::TERMINATED_GRAMMARS, true)) {
                $lines[$index] = self::stripTerminator($lines[$index]);
                $trimmed = trim($lines[$index]);
            }

            if (1 === preg_match('/^accTitle\s*:\s*(.+)$/', $trimmed, $match)) {
                $accessibleTitle = trim($match[1]);
                $lines[$index] = '';
                continue;
            }

            if (1 === preg_match('/^accDescr\s*:\s*(.+)$/', $trimmed, $match)) {
                $accessibleDescription = trim($match[1]);
                $lines[$index] = '';
                continue;
            }

            if (1 === preg_match('/^accDescr\s*\{(.*)$/', $trimmed, $match)) {
                $start = new Line($index + 1, $trimmed);
                $parts = [];
                $rest = $match[1];
                while (true) {
                    $raw = $lines[$index];
                    $lines[$index] = '';
                    $close = strpos($rest, '}');
                    if (false !== $close) {
                        $parts[] = trim(substr($rest, 0, $close));
                        if ('' !== trim(substr($rest, $close + 1))) {
                            throw ParseErrors::syntax(new Line($index + 1, trim($raw)), 'Unexpected statement after the accDescr block');
                        }
                        break;
                    }
                    $parts[] = trim($rest);
                    if (++$index >= $count) {
                        throw ParseErrors::unclosedBlock($start, 'accDescr block');
                    }
                    $rest = $lines[$index];
                }
                $description = trim(implode("\n", array_filter($parts, static fn (string $part): bool => '' !== $part)));
                $accessibleDescription = '' !== $description ? $description : null;
                continue;
            }

            if ($strict) {
                continue;
            }

            if (isset(self::PRESENTATION[$keyword]) && 1 === preg_match(self::PRESENTATION[$keyword], $trimmed)) {
                $warnings[] = self::ignored(new Line($index + 1, $trimmed), 'presentation statement');
                $lines[$index] = '';
                continue;
            }

            if (\in_array($keyword, self::INLINE_CLASS_GRAMMARS, true) && str_contains($trimmed, ':::')) {
                $stripped = self::stripInlineClasses($lines[$index]);
                if ($stripped !== $lines[$index]) {
                    $warnings[] = self::ignored(new Line($index + 1, $trimmed), 'inline class');
                    $lines[$index] = $stripped;
                }
            }
        }

        return new self(implode("\n", $lines), $title, $accessibleTitle, $accessibleDescription, $warnings, !$strict && \in_array($keyword, self::STYLED_GRAMMARS, true));
    }

    /**
     * Finds a leading YAML frontmatter block. Only the top-level `title` key
     * is read; `config` and any other key carry presentation settings this
     * package has no use for.
     *
     * @param list<string> $lines
     *
     * @return array{0: int, 1: string|null} index of the first line after the block, and the title
     */
    private static function readFrontmatter(array $lines): array
    {
        $count = \count($lines);
        $open = 0;
        while ($open < $count && '' === trim($lines[$open])) {
            ++$open;
        }
        if ($open >= $count || '---' !== trim($lines[$open])) {
            return [0, null];
        }

        $title = null;
        for ($close = $open + 1; $close < $count; ++$close) {
            if ('---' === trim($lines[$close])) {
                return [$close + 1, $title];
            }
            if (1 !== preg_match('/^title\s*:\s*(.+)$/', rtrim($lines[$close]), $match)) {
                continue;
            }
            if (1 !== preg_match('/^([|>])[-+]?\s*(?:#.*)?$/', trim($match[1]), $block)) {
                $title = self::yamlScalar($match[1]);
                continue;
            }

            // A block scalar: the indented lines that follow, joined with
            // line breaks (`|`) or folded into one line (`>`).
            $text = [];
            while ($close + 1 < $count && 1 === preg_match('/^\s+\S/', $lines[$close + 1])) {
                $text[] = trim($lines[++$close]);
            }
            $title = [] !== $text ? implode('|' === $block[1] ? "\n" : ' ', $text) : null;
        }

        throw ParseErrors::unclosedBlock(new Line($open + 1, '---'), 'frontmatter block');
    }

    private static function yamlScalar(string $value): ?string
    {
        $value = trim($value);
        if (1 === preg_match('/^"((?:[^"\\\\]|\\\\.)*)"\s*(?:#.*)?$/', $value, $match)) {
            $value = stripcslashes($match[1]);
        } elseif (1 === preg_match("/^'((?:[^']|'')*)'\\s*(?:#.*)?$/", $value, $match)) {
            $value = str_replace("''", "'", $match[1]);
        } else {
            $value = (string) preg_replace('/\s+#.*$/', '', $value);
        }

        return '' !== trim($value) ? trim($value) : null;
    }

    /**
     * Drops the `:::name` class suffixes of a statement. Label text, in
     * quotes or brackets, is left as written.
     */
    private static function stripInlineClasses(string $raw): string
    {
        $result = '';
        $depth = 0;
        $quoted = false;
        $length = \strlen($raw);
        for ($index = 0; $index < $length; ++$index) {
            $char = $raw[$index];
            if ('"' === $char) {
                $quoted = !$quoted;
            } elseif (!$quoted && str_contains('[({', $char)) {
                ++$depth;
            } elseif (!$quoted && str_contains('])}', $char)) {
                $depth = max(0, $depth - 1);
            } elseif (!$quoted && 0 === $depth && 1 === preg_match('/\G:::[A-Za-z_][A-Za-z0-9_-]*/', $raw, $match, 0, $index)) {
                $index += \strlen($match[0]) - 1;
                continue;
            }
            $result .= $char;
        }

        return $result;
    }

    /**
     * Drops the optional `;` that ends a statement. Entities such as `#59;`
     * and `&amp;` end with the same character and stay, except on a style
     * line that holds a colour, where Mermaid takes `#f96;` for the colour
     * and the end of the statement.
     */
    private static function stripTerminator(string $raw): string
    {
        $trimmed = rtrim($raw);
        $styled = 1 === preg_match('/^\s*(?:classDef|style|linkStyle)\s.*:\S*#.*;$/', $trimmed);
        if (!str_ends_with($trimmed, ';') || (!$styled && 1 === preg_match('/[#&][A-Za-z0-9]+;$/', $trimmed))) {
            return $raw;
        }

        return rtrim(substr($trimmed, 0, -1));
    }

    private static function ignored(Line $line, string $what): ParserDiagnostic
    {
        return new ParserDiagnostic(
            \sprintf('Ignored %s', $what),
            SourceSpan::fromLine($line),
            'warning',
            ParserDiagnosticCode::IgnoredStatement->value,
            SourceExcerpt::forLine($line),
        );
    }
}
