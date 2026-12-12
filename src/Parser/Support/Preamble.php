<?php

declare(strict_types=1);

namespace Atelier\Diagram\Parser\Support;

use Atelier\Diagram\C4\C4Attributes;
use Atelier\Diagram\C4\C4ElementKind;
use Atelier\Diagram\Parser\Line;
use Atelier\Diagram\Theme\Theme;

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
 * In lenient mode, presentation statements (classes, styles, links) a
 * grammar does not read are dropped and reported as warnings, so the
 * structure still renders; so are the style statements a grammar reads but
 * rejects, once the parser has rejected them (see withoutStyleAt()).
 *
 * The settings of the frontmatter `config` block and of `%%{init: ...}%%`
 * directives are read in both modes: the theme applies when it names a
 * preset, and every other setting is reported as a warning.
 */
final readonly class Preamble
{
    private const array PRESENTATION = [
        'flowchart' => '/^(?:click\s|direction\s+(?:TB|TD|BT|LR|RL)$)/',
        'graph' => '/^(?:click\s|direction\s+(?:TB|TD|BT|LR|RL)$)/',
        'classDiagram' => '/^(?:click\s|link\s|callback\s)/',
        'classDiagram-v2' => '/^(?:click\s|link\s|callback\s)/',
        'sequenceDiagram' => '/^(?:links?\s|properties\s)/',
        'gantt' => '/^(?:(?i:click)\s|(?i:todayMarker)\s(?!off$)|(?i:topAxis)$)/',
        'C4Context' => '/^Update[A-Za-z]+\(.*\)$/',
        'C4Container' => '/^Update[A-Za-z]+\(.*\)$/',
        'C4Component' => '/^Update[A-Za-z]+\(.*\)$/',
    ];

    /**
     * The diagram settings a grammar reads, by diagram key, each with the
     * type it takes: `a|b` takes one of those words. The others are
     * reported as ignored.
     */
    private const array DIAGRAM_SETTINGS = [
        'gitGraph' => ['mainBranchName' => 'name', 'mainBranchOrder' => 'int', 'showBranches' => 'bool', 'showCommitLabel' => 'bool'],
        'mindmap' => ['colorBy' => 'branch|depth'],
    ];

    /**
     * Grammars whose Mermaid lexer reads `;` as the end of a statement.
     */
    private const array TERMINATED_GRAMMARS = ['flowchart', 'graph', 'sequenceDiagram', 'erDiagram', 'requirementDiagram'];

    /**
     * Grammars that read no accTitle or accDescr: Mermaid rejects them in
     * a block diagram, and in a mindmap or a kanban board reads a one-line
     * one as a node or a card, like any other text, and rejects an
     * accDescr block.
     */
    private const array WITHOUT_ACCESSIBILITY = ['block', 'block-beta', 'mindmap', 'kanban'];

    /**
     * Of those, the grammars that read a one-line accTitle or accDescr as
     * a node or a card.
     */
    private const array ACCESSIBILITY_AS_TEXT = ['mindmap', 'kanban'];

    /**
     * Grammars that read their style statements, and those statements: in
     * lenient mode, the parser drops the ones it rejects (see withoutStyleAt()).
     */
    private const array STYLED_GRAMMARS = [
        'flowchart' => '/^(?:classDef|class|style|linkStyle)\s/',
        'graph' => '/^(?:classDef|class|style|linkStyle)\s/',
        'stateDiagram' => '/^(?:classDef|class|style)\s/',
        'stateDiagram-v2' => '/^(?:classDef|class|style)\s/',
        'classDiagram' => '/^(?:classDef|cssClass|style)\s/',
        'classDiagram-v2' => '/^(?:classDef|cssClass|style)\s/',
        'erDiagram' => '/^(?:classDef|class|style)\s/',
        'block' => '/^(?:classDef|class|style)\s/',
        'block-beta' => '/^(?:classDef|class|style)\s/',
    ];

    /**
     * Grammars whose `:::name` a lenient parse strips from a statement the
     * parser rejects, and reads the rest.
     */
    private const array INLINE_CLASS_GRAMMARS = ['stateDiagram', 'stateDiagram-v2', 'classDiagram', 'classDiagram-v2', 'erDiagram'];

    /**
     * @param list<ParserDiagnostic>                        $warnings
     * @param string|null                                   $lenientKeyword  the header keyword, in lenient mode
     * @param Theme|null                                    $theme           the preset named by the source's Mermaid theme setting
     * @param array<string, array<string, string|int|bool>> $diagramSettings the diagram settings a grammar reads (see DIAGRAM_SETTINGS), by diagram key
     */
    private function __construct(
        public string $source,
        public ?string $title,
        public ?string $accessibleTitle,
        public ?string $accessibleDescription,
        public array $warnings,
        private ?string $lenientKeyword = null,
        public ?Theme $theme = null,
        public array $diagramSettings = [],
    ) {
    }

    /**
     * In lenient mode, the same source without the style statement at
     * $lineNumber, which the parser rejected, or without the `:::name` of
     * that statement, and a warning; null when there is nothing to drop.
     */
    public function withoutStyleAt(int $lineNumber): ?self
    {
        $lines = explode("\n", $this->source);
        $raw = $lines[$lineNumber - 1] ?? '';
        $keyword = (string) $this->lenientKeyword;
        if (isset(self::STYLED_GRAMMARS[$keyword]) && 1 === preg_match(self::STYLED_GRAMMARS[$keyword], trim($raw))) {
            $lines[$lineNumber - 1] = '';
            $what = 'presentation statement';
        } elseif (\in_array($keyword, self::INLINE_CLASS_GRAMMARS, true) && $raw !== ($stripped = self::stripInlineClasses($raw))) {
            $lines[$lineNumber - 1] = $stripped;
            $what = 'inline class';
        } else {
            return null;
        }

        $warnings = [...$this->warnings, self::ignored(new Line($lineNumber, trim($raw)), $what)];
        usort($warnings, static fn (ParserDiagnostic $a, ParserDiagnostic $b): int => $a->span->startLine <=> $b->span->startLine);

        return new self(implode("\n", $lines), $this->title, $this->accessibleTitle, $this->accessibleDescription, $warnings, $keyword, $this->theme, $this->diagramSettings);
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
            || (isset(self::STYLED_GRAMMARS[$keyword]) && 1 === preg_match(self::STYLED_GRAMMARS[$keyword], $statement));
    }

    /**
     * Whether Mermaid reads accTitle and accDescr in a diagram whose
     * header keyword is $keyword.
     */
    public static function readsAccessibility(string $keyword): bool
    {
        return !\in_array($keyword, self::WITHOUT_ACCESSIBILITY, true);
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
        [$index, $title, $settings] = self::readFrontmatter($lines);
        for ($blank = 0; $blank < $index; ++$blank) {
            $lines[$blank] = '';
        }

        // The line where each directive can close: the next holding "}%%".
        $closes = [];
        for ($next = null, $line = $count - 1; $line >= 0; --$line) {
            $next = str_contains($lines[$line], '}%%') ? $line : $next;
            $closes[$line] = $next;
        }
        /** @var list<array{Line, list<array{string, mixed, Line}>}> $inits */
        $inits = [];
        $unreadableInit = false;
        $unclosed = false;

        for (; $index < $count; ++$index) {
            $trimmed = trim($lines[$index]);
            // Once a directive is left open, every later one is too: one warning tells it.
            if (str_starts_with($trimmed, '%%{') && !($unclosed && null === $closes[$index])) {
                $unclosed = null === $closes[$index];
                [$index, $read, $init, $unreadable] = self::readDirective($lines, $index, $closes[$index], $warnings);
                $unreadableInit = $unreadableInit || $unreadable;
                if (null === $init) {
                    $settings = [...$settings, ...$read];
                } elseif (!$unreadable) {
                    $inits[] = [$init, $read];
                }
                continue;
            }
            if ('' === $trimmed || str_starts_with($trimmed, '%%')) {
                continue;
            }

            if (null === $keyword) {
                $keyword = rtrim(HeaderParser::keyword($trimmed), ';');
                if (\in_array($keyword, self::TERMINATED_GRAMMARS, true)) {
                    $lines[$index] = self::stripTerminator($lines[$index], $keyword);
                }
                continue;
            }

            if (\in_array($keyword, self::TERMINATED_GRAMMARS, true)) {
                $lines[$index] = self::stripTerminator($lines[$index], $keyword);
                $trimmed = trim($lines[$index]);
            }

            $readsAccessibility = self::readsAccessibility($keyword);
            if (!$readsAccessibility && \in_array($keyword, self::ACCESSIBILITY_AS_TEXT, true) && 1 === preg_match('/^acc(?:Title|Descr)\s*:/', $trimmed)) {
                // A node or a card, as Mermaid reads it.
                continue;
            }
            if (!$readsAccessibility && 1 === preg_match('/^acc(?:Title\s*:|Descr\s*[:{])/', $trimmed)) {
                $start = new Line($index + 1, $trimmed);
                if ($strict) {
                    throw ParseErrors::syntax($start, \sprintf('Mermaid reads no %s in a %s diagram; parse with strict: false to drop it', \in_array($keyword, self::ACCESSIBILITY_AS_TEXT, true) ? 'accDescr block' : 'accTitle or accDescr', $keyword), ParserDiagnosticCode::UnsupportedSyntax);
                }
                $warnings[] = self::ignored($start, 'accessibility statement, which Mermaid does not read in a '.$keyword.' diagram');
            }

            if (1 === preg_match('/^accTitle\s*:\s*(.+)$/', $trimmed, $match)) {
                $accessibleTitle = $readsAccessibility ? trim($match[1]) : null;
                $lines[$index] = '';
                continue;
            }

            if (1 === preg_match('/^accDescr\s*:\s*(.+)$/', $trimmed, $match)) {
                $accessibleDescription = $readsAccessibility ? trim($match[1]) : null;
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
                $accessibleDescription = '' !== $description && $readsAccessibility ? $description : null;
                continue;
            }

            if (str_starts_with($keyword, 'C4') && null !== $shape = self::c4Shape($trimmed)) {
                $warnings[] = self::ignored(new Line($index + 1, $trimmed), $shape);
            }

            if ($strict) {
                continue;
            }

            if (isset(self::PRESENTATION[$keyword]) && 1 === preg_match(self::PRESENTATION[$keyword], $trimmed)) {
                $warnings[] = self::ignored(new Line($index + 1, $trimmed), 'presentation statement');
                $lines[$index] = '';
            }
        }

        // Mermaid reads every init directive in one go: one it cannot read drops them all.
        foreach ($inits as [$line, $read]) {
            if ($unreadableInit) {
                $warnings[] = self::ignored($line, 'init directive, dropped with the unreadable one');
            } else {
                $settings = [...$settings, ...$read];
            }
        }
        [$theme, $ignored, $diagramSettings] = self::applySettings($settings, (string) $keyword);
        $warnings = [...$warnings, ...$ignored];
        usort($warnings, static fn (ParserDiagnostic $a, ParserDiagnostic $b): int => $a->span->startLine <=> $b->span->startLine);

        return new self(implode("\n", $lines), $title, $accessibleTitle, $accessibleDescription, $warnings, $strict ? null : $keyword, $theme, $diagramSettings);
    }

    /**
     * Keeps the last theme set, as Mermaid does, and the diagram settings a
     * grammar reads, and reports every other setting. A theme without a
     * preset here is reported too, and so is a diagram setting of the
     * wrong type, and once the settings of another diagram than $keyword's.
     *
     * @param list<array{string, mixed, Line}> $settings name, value and line of each setting, in source order
     *
     * @return array{Theme|null, list<ParserDiagnostic>, array<string, array<string, string|int|bool>>}
     */
    private static function applySettings(array $settings, string $keyword): array
    {
        $warnings = [];
        $theme = null;
        $diagramSettings = [];
        $elsewhere = [];
        foreach ($settings as [$name, $value, $line]) {
            if ('title' === $name) {
                // Mermaid draws no title in a mindmap.
                if ('mindmap' === $keyword) {
                    $warnings[] = self::ignored($line, 'setting title');
                }
                continue;
            }
            [$diagram, $key] = explode('.', $name, 2) + [1 => ''];
            $type = self::DIAGRAM_SETTINGS[$diagram][$key] ?? null;
            if ('theme' === $name && \is_string($value)) {
                $theme = [$value, $line];
            } elseif (isset(self::DIAGRAM_SETTINGS[$diagram]) && $diagram !== $keyword) {
                if (!isset($elsewhere[$diagram])) {
                    $elsewhere[$diagram] = true;
                    $warnings[] = self::ignored($line, 'setting '.$diagram);
                }
            } elseif (null !== $type && null !== ($read = self::typed($type, $value))) {
                $diagramSettings[$diagram][$key] = $read;
            } else {
                $warnings[] = self::ignored($line, 'setting '.$name);
            }
        }
        if (null === $theme) {
            return [null, $warnings, $diagramSettings];
        }

        $preset = MermaidTheme::preset($theme[0]);
        if (null === $preset) {
            $warnings[] = self::ignored($theme[1], 'theme '.$theme[0]);
        }

        return [$preset, $warnings, $diagramSettings];
    }

    /**
     * $value read as a setting of $type ('bool', 'int', or 'name': text
     * without whitespace), from JSON or YAML text; null when it is none.
     */
    private static function typed(string $type, mixed $value): string|int|bool|null
    {
        $text = \is_scalar($value) ? (\is_bool($value) ? ($value ? 'true' : 'false') : (string) $value) : '';

        return match ($type) {
            'bool' => ['true' => true, 'false' => false][strtolower($text)] ?? null,
            'int' => 1 === preg_match('/^-?\d+$/', $text) ? (int) $text : null,
            'name' => 1 === preg_match('/^\S+$/', $text) ? $text : null,
            default => \in_array($text, explode('|', $type), true) ? $text : null,
        };
    }

    /**
     * Reads a `%%{...}%%` directive, which may span lines, and blanks it;
     * a statement after it on its last line is kept, and read next.
     * Mermaid reads the arguments of `init` (or `initialize`) as JSON once
     * single quotes are turned into double quotes; this does the same.
     *
     * @param array<int, string>     $lines
     * @param int|null               $close    index of the next line holding "}%%", from $index on
     * @param list<ParserDiagnostic> $warnings
     *
     * @return array{int, list<array{string, mixed, Line}>, Line|null, bool} index of the directive's last line, its settings, its line
     *                                                                       when it is an init directive, and whether that one is unreadable
     */
    private static function readDirective(array &$lines, int $index, ?int $close, array &$warnings): array
    {
        $line = new Line($index + 1, trim($lines[$index]));
        if (null === $close) {
            $warnings[] = self::ignored($line, 'unreadable directive');

            return [$index, [], null, false];
        }
        $text = implode("\n", array_map(trim(...), \array_slice($lines, $index, $close - $index + 1)));
        if (1 !== preg_match('/^%%\{\s*(?:(\w+)\s*:|(\w+))\s*(.*?)\s*\}%%/s', $text, $match)) {
            $warnings[] = self::ignored($line, 'unreadable directive');

            return [$index, [], null, false];
        }
        // What follows the directive on its last line, such as the header, stays to be read.
        $rest = ltrim(substr($lines[$close], (int) strpos($lines[$close], '}%%') + 3));
        for ($blank = $index; $blank <= $close; ++$blank) {
            $lines[$blank] = '';
        }
        $lines[$close] = $rest;
        $end = '' === $rest ? $close : $close - 1;
        $type = '' !== $match[1] ? $match[1] : $match[2];
        if (1 !== preg_match('/^init(?:ialize)?$/', $type)) {
            return [$end, [[$type, true, $line]], null, false];
        }

        $settings = self::settingsOf($match[3], $line);
        if (null === $settings) {
            $warnings[] = self::ignored($line, 'unreadable init directive');
        }

        return [$end, $settings ?? [], $line, null === $settings];
    }

    /**
     * The settings of a JSON object, read as Mermaid reads directive
     * arguments: single quotes stand for double quotes.
     *
     * @return list<array{string, mixed, Line}>|null null when $json is no object
     */
    private static function settingsOf(string $json, Line $line): ?array
    {
        $object = json_decode(str_replace("'", '"', $json), true);
        if (!\is_array($object) || ([] !== $object && array_is_list($object))) {
            return null;
        }

        $settings = [];
        foreach ($object as $name => $value) {
            // A diagram's settings are read one by one.
            if (isset(self::DIAGRAM_SETTINGS[$name]) && \is_array($value) && [] !== $value && !array_is_list($value)) {
                foreach ($value as $key => $setting) {
                    $settings[] = [$name.'.'.$key, $setting, $line];
                }
                continue;
            }
            $settings[] = [(string) $name, $value, $line];
        }

        return $settings;
    }

    /**
     * Finds a leading YAML frontmatter block and reads its top-level `title`,
     * the keys of its `config` block, and `displayMode`, which Mermaid reads
     * as a gantt setting. Any other key is left to Mermaid.
     *
     * @param list<string> $lines
     *
     * @return array{0: int, 1: string|null, 2: list<array{string, mixed, Line}>} index of the first line after the block, the title, and the settings
     */
    private static function readFrontmatter(array $lines): array
    {
        $count = \count($lines);
        $open = 0;
        while ($open < $count && '' === trim($lines[$open])) {
            ++$open;
        }
        if ($open >= $count || '---' !== trim($lines[$open])) {
            return [0, null, []];
        }

        // Mermaid reads an indented block as if its opening line were at column 0.
        $indent = strspn($lines[$open], " \t");
        $lines = array_map(static fn (string $raw): string => substr($raw, min($indent, strspn($raw, " \t"))), $lines);

        $title = null;
        $settings = [];
        for ($close = $open + 1; $close < $count; ++$close) {
            if ('---' === trim($lines[$close])) {
                return [$close + 1, $title, $settings];
            }
            $line = new Line($close + 1, trim($lines[$close]));
            if (1 === preg_match('/^(["\']?)displayMode\1\s*:/', $lines[$close])) {
                $settings[] = ['displayMode', true, $line];
                continue;
            }
            if (1 === preg_match('/^(["\']?)config\1\s*:(.*)$/', rtrim($lines[$close]), $match)) {
                $match[1] = $match[2];
                $inline = trim((string) preg_replace('/(?:^|\s)#.*$/', '', $match[1]));
                if ('' !== $inline) {
                    $settings = [...$settings, ...(self::settingsOf($inline, $line) ?? [['config', true, $line]])];
                    continue;
                }
                [$close, $read] = self::readConfigBlock($lines, $close);
                $settings = [...$settings, ...$read];
                continue;
            }
            if (1 !== preg_match('/^title\s*:\s*(.+)$/', rtrim($lines[$close]), $match)) {
                continue;
            }
            $settings[] = ['title', true, $line];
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

    /**
     * Reads the keys of a `config:` block: the indented lines after it, up
     * to the next top-level key. Nested keys belong to the setting above.
     *
     * @param list<string> $lines
     *
     * @return array{int, list<array{string, mixed, Line}>} index of the block's last line, and its settings
     */
    private static function readConfigBlock(array $lines, int $index): array
    {
        $count = \count($lines);
        $indent = null;
        $settings = [];
        $diagram = null;
        // A comment, at any column, does not end the block.
        while ($index + 1 < $count && '---' !== trim($lines[$index + 1]) && 1 === preg_match('/^(?:(\s+)(\S.*)|\s*|\s*#.*)$/', $lines[$index + 1], $child)) {
            ++$index;
            if (!isset($child[2]) || str_starts_with($child[2], '#')) {
                continue;
            }
            $indent ??= \strlen($child[1]);
            if (null !== $diagram && \strlen($child[1]) > $indent && 1 === preg_match('/^(["\']?)([\w-]+)\1\s*:(?:\s+(.*))?$/', rtrim($child[2]), $key)) {
                // A diagram's settings are read one by one, one level down.
                $settings[] = [$diagram.'.'.$key[2], self::yamlScalar($key[3] ?? ''), new Line($index + 1, trim($child[2]))];
                continue;
            }
            if (\strlen($child[1]) !== $indent || 1 !== preg_match('/^(["\']?)([\w-]+)\1\s*:(?:\s+(.*))?$/', rtrim($child[2]), $key)) {
                continue;
            }
            $value = self::yamlScalar($key[3] ?? '');
            $diagram = null === $value && isset(self::DIAGRAM_SETTINGS[$key[2]]) ? $key[2] : null;
            if (null === $diagram) {
                $settings[] = [$key[2], $value, new Line($index + 1, trim($child[2]))];
            }
        }

        return [$index, $settings];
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
            } elseif (!$quoted && 0 === $depth && 1 === preg_match('/\G:::[A-Za-z_][A-Za-z0-9_-]*(?:\s*,\s*[A-Za-z_][A-Za-z0-9_-]*)*/', $raw, $match, 0, $index)) {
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
     * and the end of the statement. A number right before it keeps it, on
     * a sequence diagram's `autonumber` line: Mermaid's lexer reads a
     * number there only when a space or a line end follows, so it rejects
     * `autonumber 10;`. In the other grammars `autonumber` is an id.
     */
    private static function stripTerminator(string $raw, string $keyword): string
    {
        $trimmed = rtrim($raw);
        if ('sequenceDiagram' === $keyword && 1 === preg_match('/^\s*autonumber\b.*[0-9];$/', $trimmed)) {
            return $raw;
        }
        $styled = 1 === preg_match('/^\s*(?:classDef|style|linkStyle)\s.*:\S*#.*;$/', $trimmed);
        if (!str_ends_with($trimmed, ';') || (!$styled && 1 === preg_match('/[#&][A-Za-z0-9]+;$/', $trimmed))) {
            return $raw;
        }

        return rtrim(substr($trimmed, 0, -1));
    }

    /**
     * What Mermaid draws and this package does not for a C4 element whose
     * $sprite or $tags names a shape other than the one of its macro; null
     * for any other statement.
     */
    private static function c4Shape(string $statement): ?string
    {
        if (1 !== preg_match('/^(Person|Person_Ext|System|System_Ext|Container|Container_Ext|ContainerDb|Component|Component_Ext|ComponentDb)\((.*)\)$/', $statement, $match)
            || 1 !== preg_match_all('/\$(sprite|tags)\s*=\s*"([^"]*)"/', $match[2], $attributes, \PREG_SET_ORDER)) {
            return null;
        }
        $read = array_column($attributes, 2, 1);
        $shape = C4Attributes::mermaidShape($read['sprite'] ?? null, $read['tags'] ?? null);
        $kind = C4ElementKind::fromMacro($match[1]);
        if (null === $shape || $shape === $kind->mermaidShape()) {
            return null;
        }

        return \sprintf('shape of $sprite or $tags: Mermaid draws this %s as a %s, this package by its macro', $match[1], $shape);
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
