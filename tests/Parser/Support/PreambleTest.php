<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Parser\Support;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Parser\Support\ParserDiagnostic;
use Atelier\Diagram\Parser\Support\ParserInputLimits;
use Atelier\Diagram\Parser\Support\Preamble;
use Atelier\Diagram\Theme\Theme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Preamble::class)]
final class PreambleTest extends TestCase
{
    public function testLeavesAPlainSourceUntouched(): void
    {
        $preamble = Preamble::read("flowchart LR\n    A --> B\n");

        $this->assertSame("flowchart LR\n    A --> B", $preamble->source);
        $this->assertNull($preamble->title);
        $this->assertNull($preamble->accessibleTitle);
        $this->assertNull($preamble->accessibleDescription);
        $this->assertSame([], $preamble->warnings);
    }

    public function testReadsTheFrontmatterTitleAndKeepsLineNumbers(): void
    {
        $preamble = Preamble::read("---\ntitle: Checkout\nconfig:\n  theme: dark\n---\nflowchart LR\n    A --> B\n");

        $this->assertSame('Checkout', $preamble->title);
        $this->assertSame(['', '', '', '', '', 'flowchart LR', '    A --> B'], explode("\n", $preamble->source));
    }

    #[DataProvider('quotedTitles')]
    public function testUnquotesTheFrontmatterTitle(string $yaml, string $expected): void
    {
        $this->assertSame($expected, Preamble::read("---\ntitle: ".$yaml."\n---\nflowchart LR\n")->title);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function quotedTitles(): iterable
    {
        yield 'double quotes' => ['"Order: flow"', 'Order: flow'];
        yield 'escaped double quote' => ['"Say \"hi\""', 'Say "hi"'];
        yield 'single quotes' => ["'It''s done'", "It's done"];
        yield 'plain' => ['  Plain title  ', 'Plain title'];
        yield 'plain with a comment' => ['Launch plan # draft', 'Launch plan'];
        yield 'quoted with a comment' => ['"Launch # plan" # draft', 'Launch # plan'];
        yield 'folded block' => [">\n  Launch\n  plan", 'Launch plan'];
        yield 'literal block' => ["|-\n  Launch\n  plan", "Launch\nplan"];
    }

    public function testUnclosedFrontmatterPointsAtItsFirstLine(): void
    {
        try {
            Preamble::read("---\ntitle: Checkout\nflowchart LR\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('parser.unclosed_block', $exception->getDiagnostic()->code);
            $this->assertSame(1, $exception->getDiagnostic()->span->startLine);
        }
    }

    public function testCapturesAccessibilityStatements(): void
    {
        $preamble = Preamble::read("flowchart LR\n    accTitle: Deploy pipeline\n    accDescr: Build, then ship\n    A --> B\n");

        $this->assertSame('Deploy pipeline', $preamble->accessibleTitle);
        $this->assertSame('Build, then ship', $preamble->accessibleDescription);
        $this->assertSame(['flowchart LR', '', '', '    A --> B'], explode("\n", $preamble->source));
    }

    #[DataProvider('grammarsWithoutAccessibility')]
    public function testAStrictParseRejectsAccessibilityWhereMermaidHasNone(string $header, string $statement): void
    {
        try {
            Preamble::read($header."\n    ".$statement."\n    A\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame(2, $exception->getLineNumber());
            $this->assertSame('parser.unsupported_syntax', $exception->getDiagnostic()->code);
            $this->assertStringStartsWith(\sprintf('Mermaid reads no %s in a %s diagram; parse with strict: false', str_starts_with($header, 'block') ? 'accTitle or accDescr' : 'accDescr block', $header), $exception->getMessage());
        }
    }

    #[DataProvider('grammarsWithoutAccessibility')]
    public function testALenientParseDropsAccessibilityWhereMermaidHasNone(string $header, string $statement): void
    {
        $preamble = Preamble::read($header."\n    ".$statement."\n    A\n", strict: false);

        $this->assertNull($preamble->accessibleTitle);
        $this->assertNull($preamble->accessibleDescription);
        $this->assertStringNotContainsString('acc', $preamble->source);
        $this->assertStringEndsWith("\n    A", $preamble->source);
        $this->assertSame(['parser.ignored_statement'], array_map(static fn (ParserDiagnostic $warning): string => $warning->code, $preamble->warnings));
        $this->assertSame(2, $preamble->warnings[0]->span->startLine);
        $this->assertSame('Ignored accessibility statement, which Mermaid does not read in a '.$header.' diagram', $preamble->warnings[0]->message);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function grammarsWithoutAccessibility(): iterable
    {
        yield 'block title' => ['block-beta', 'accTitle: Blocks'];
        yield 'block description' => ['block', 'accDescr: Blocks'];
        yield 'mindmap description block' => ['mindmap', "accDescr {\n        Ideas\n    }"];
        yield 'kanban description block' => ['kanban', "accDescr {\n        Board\n    }"];
    }

    /**
     * Mermaid reads a one-line accTitle or accDescr in a mindmap or a
     * kanban board as a node or a card, like any other text.
     */
    #[DataProvider('grammarsReadingAccessibilityAsText')]
    public function testAMindmapOrKanbanKeepsAOneLineAccessibilityStatementAsText(string $header, string $statement): void
    {
        foreach ([true, false] as $strict) {
            $preamble = Preamble::read($header."\n    A\n        ".$statement."\n", strict: $strict);

            $this->assertNull($preamble->accessibleTitle);
            $this->assertNull($preamble->accessibleDescription);
            $this->assertSame($header."\n    A\n        ".$statement, $preamble->source);
            $this->assertSame([], $preamble->warnings);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function grammarsReadingAccessibilityAsText(): iterable
    {
        yield 'mindmap title' => ['mindmap', 'accTitle: Ideas'];
        yield 'mindmap description' => ['mindmap', 'accDescr: Ideas'];
        yield 'kanban title' => ['kanban', 'accTitle: Board'];
        yield 'kanban description' => ['kanban', 'accDescr : Board'];
    }

    public function testCapturesAMultiLineAccessibleDescription(): void
    {
        $preamble = Preamble::read("flowchart LR\n    accDescr {\n        Build first,\n        then ship.\n    }\n    A --> B\n");

        $this->assertSame("Build first,\nthen ship.", $preamble->accessibleDescription);
        $this->assertSame(['flowchart LR', '', '', '', '', '    A --> B'], explode("\n", $preamble->source));
    }

    public function testAStatementAfterAnAccessibleDescriptionBlockIsRejected(): void
    {
        try {
            Preamble::read("flowchart TD\n    accDescr { Overview } A --> B\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame(2, $exception->getLineNumber());
            $this->assertStringStartsWith('Unexpected statement after the accDescr block', $exception->getMessage());
        }
    }

    public function testUnclosedAccessibleDescriptionThrows(): void
    {
        $this->expectException(ParseException::class);

        Preamble::read("flowchart LR\n    accDescr {\n        never closed\n");
    }

    public function testDropsTheStatementTerminatorOfTheGrammarsThatHaveOne(): void
    {
        $preamble = Preamble::read("graph TD;\n    A --> B;\n    B --> C\n");

        $this->assertSame(['graph TD', '    A --> B', '    B --> C'], explode("\n", $preamble->source));
    }

    public function testKeepsTheSemicolonAfterAnAutonumberNumberInSequenceDiagramsOnly(): void
    {
        $this->assertSame("sequenceDiagram\n    autonumber 10;", Preamble::read("sequenceDiagram\n    autonumber 10;")->source);
        // Elsewhere autonumber is an id like any other, and the ; ends the statement.
        $this->assertSame("graph TD\n    autonumber --> B1", Preamble::read("graph TD\n    autonumber --> B1;")->source);
        $this->assertSame("erDiagram\n    autonumber ||--o{ B : has2", Preamble::read("erDiagram\n    autonumber ||--o{ B : has2;")->source);
    }

    #[DataProvider('textThatLooksLikeACommentOrATerminator')]
    public function testACommentTakesAWholeLineAndASemicolonIsTextElsewhere(string $source): void
    {
        $this->assertSame($source, Preamble::read($source)->source);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function textThatLooksLikeACommentOrATerminator(): iterable
    {
        yield 'percent signs in a node label' => ["flowchart TD\n    A[50 %% off] --> B"];
        yield 'percent signs in a message' => ["sequenceDiagram\n    A->>B: Save 20 %% today"];
        yield 'semicolon ending a mindmap node' => ["mindmap\n  Root\n    Done;"];
        yield 'semicolon ending a state transition' => ["stateDiagram-v2\n    A --> B;"];
    }

    public function testKeepsEntitiesThatEndWithASemicolon(): void
    {
        $preamble = Preamble::read("flowchart LR\n    A[\"50 %% off\"] --> B\n    B --> C[Fish &amp;]\n    C -->|#59;| D\n    X->>Y: done &amp;\n");

        $this->assertSame([
            'flowchart LR',
            '    A["50 %% off"] --> B',
            '    B --> C[Fish &amp;]',
            '    C -->|#59;| D',
            '    X->>Y: done &amp;',
        ], explode("\n", $preamble->source));
    }

    public function testStrictModeLeavesPresentationStatementsForTheGrammarToReject(): void
    {
        $preamble = Preamble::read("flowchart LR\n    A --> B\n    classDef hot fill:#f00\n");

        $this->assertStringContainsString('classDef hot', $preamble->source);
        $this->assertSame([], $preamble->warnings);
    }

    public function testLenientModeDropsPresentationStatementsAndReportsThem(): void
    {
        $preamble = Preamble::read(
            "classDiagram\n    class A\n    click A call f()\n    link A \"https://example.com\"\n    callback A \"f\"\n",
            strict: false,
        );

        $this->assertSame(['classDiagram', '    class A', '', '', ''], explode("\n", $preamble->source));
        $this->assertSame([3, 4, 5], array_map(static fn ($warning): int => $warning->lineNumber(), $preamble->warnings));
        foreach ($preamble->warnings as $warning) {
            $this->assertSame('warning', $warning->severity);
            $this->assertSame('parser.ignored_statement', $warning->code);
        }
        $this->assertSame('link A "https://example.com"', $preamble->warnings[1]->source?->content);
    }

    public function testLenientModeStripsTheInlineClassesOfARejectedStatementAndKeepsThreeColonsThatBelongToALabel(): void
    {
        $preamble = Preamble::read("erDiagram\n    CUSTOMER[\"ratio a:::b\"]:::hot, cold\n    ORDER(x:::y):::cold\n", strict: false);
        $this->assertSame([], $preamble->warnings, 'The parser reads the classes first.');

        $stripped = $preamble->withoutStyleAt(2)?->withoutStyleAt(3);

        $this->assertSame(['    CUSTOMER["ratio a:::b"]', '    ORDER(x:::y)'], \array_slice(explode("\n", $stripped?->source ?? ''), 1));
        $this->assertSame(['Ignored inline class', 'Ignored inline class'], array_map(static fn ($warning): string => $warning->message, $stripped?->warnings ?? []));
        $this->assertNull($stripped?->withoutStyleAt(2), 'A statement with no class left has nothing to drop.');
    }

    public function testLenientModeLeavesTheStylesAGrammarReadsToTheParser(): void
    {
        $preamble = Preamble::read(
            "flowchart LR\n    A[Build]:::hot --> B\n    classDef hot fill:#f00\n    style A font-size:20px\n    click A \"https://example.com\"\n    linkStyle 0 interpolate basis\n",
            strict: false,
        );

        $this->assertSame(['flowchart LR', '    A[Build]:::hot --> B', '    classDef hot fill:#f00', '    style A font-size:20px', '', '    linkStyle 0 interpolate basis'], explode("\n", $preamble->source));
        $this->assertSame([5], array_map(static fn ($warning): int => $warning->lineNumber(), $preamble->warnings));

        $dropped = $preamble->withoutStyleAt(6)?->withoutStyleAt(4);
        $this->assertSame(['flowchart LR', '    A[Build]:::hot --> B', '    classDef hot fill:#f00', '', '', ''], explode("\n", $dropped?->source ?? ''));
        $this->assertSame([4, 5, 6], array_map(static fn ($warning): int => $warning->lineNumber(), $dropped?->warnings ?? []));
        $this->assertNull($preamble->withoutStyleAt(2), 'A flowchart edge is no style statement, and its classes stay.');
        $this->assertNull($preamble->withoutStyleAt(0), 'An error without a line drops nothing.');
        $this->assertNull(Preamble::read("flowchart LR\n    style A font-size:20px\n")->withoutStyleAt(2), 'Strict mode drops nothing.');
        $this->assertNull(Preamble::read("sequenceDiagram\n    A->>B: hi\n    style A fill:#f00\n", strict: false)->withoutStyleAt(3), 'A grammar that reads no styles drops nothing.');
        $this->assertSame("stateDiagram-v2\n    A --> B\n", Preamble::read("stateDiagram-v2\n    A --> B\n    style A font-size:20px\n", strict: false)->withoutStyleAt(3)?->source);
    }

    public function testAColourEndsAStyleStatementBeforeItsSemicolon(): void
    {
        $preamble = Preamble::read("flowchart LR\n    A --> B;\n    classDef hot fill:#f96;\n    style A stroke:#333;\n    A --> C[#35;];\n");

        $this->assertSame(['flowchart LR', '    A --> B', '    classDef hot fill:#f96', '    style A stroke:#333', '    A --> C[#35;]'], explode("\n", $preamble->source));
    }

    public function testLenientModeKeepsAClassDeclarationInAClassDiagram(): void
    {
        $preamble = Preamble::read("classDiagram\n    class User:::hot junk\n    cssClass \"User\" hot\n", strict: false);

        $this->assertSame([], $preamble->warnings);
        $this->assertSame(['classDiagram', '    class User:::hot junk', ''], explode("\n", $preamble->withoutStyleAt(3)?->source ?? ''));
        $this->assertSame(['classDiagram', '    class User junk', '    cssClass "User" hot'], explode("\n", $preamble->withoutStyleAt(2)?->source ?? ''));
    }

    public function testLenientModeDropsC4LayoutMacros(): void
    {
        $preamble = Preamble::read("C4Context\n    Person(a, \"A\")\n    UpdateLayoutConfig(\$c4ShapeInRow=\"3\")\n", strict: false);

        $this->assertSame(['C4Context', '    Person(a, "A")', ''], explode("\n", $preamble->source));
    }

    public function testEnforcesInputLimits(): void
    {
        try {
            Preamble::read(str_repeat('a', 20), new ParserInputLimits(maxSourceBytes: 10));
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('parser.source_too_large', $exception->getDiagnostic()->code);
        }

        try {
            Preamble::read("flowchart LR\n".str_repeat('a', 20), new ParserInputLimits(maxLineBytes: 15));
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('parser.line_too_long', $exception->getDiagnostic()->code);
            $this->assertSame(2, $exception->getLineNumber());
        }
    }

    public function testSkipsBlankAndCommentLinesAroundTheStatements(): void
    {
        $preamble = Preamble::read("\n\n---\ntitle: Pipeline\n---\n\nflowchart LR\n    %% a whole-line comment\n\n    accTitle: Deploy\n    A --> B\n");

        $this->assertSame('Pipeline', $preamble->title);
        $this->assertSame('Deploy', $preamble->accessibleTitle);
        $this->assertSame(11, substr_count($preamble->source, "\n") + 1);
        $this->assertStringContainsString('%% a whole-line comment', $preamble->source);
    }

    #[DataProvider('frontmatterThemes')]
    public function testReadsTheThemeOfTheFrontmatterConfig(string $frontmatter, Theme $expected): void
    {
        $preamble = Preamble::read("---\n".$frontmatter."\n---\nflowchart LR\n    A --> B\n");

        $this->assertEquals($expected, $preamble->theme);
        $this->assertSame([], $preamble->warnings);
        $this->assertSame('flowchart LR', trim(explode("\n", $preamble->source)[substr_count($frontmatter, "\n") + 3]));
    }

    /**
     * @return iterable<string, array{string, Theme}>
     */
    public static function frontmatterThemes(): iterable
    {
        yield 'block' => ["config:\n  theme: dark", Theme::dark()];
        yield 'quoted with a comment' => ["config: # settings\n    theme: 'neutral' # warm", Theme::neutral()];
        yield 'after the title' => ["title: Flow\nconfig:\n  theme: default", Theme::default()];
        yield 'before the title' => ["config:\n\n  # the look\n  theme: \"dark\"\ntitle: Flow", Theme::dark()];
        yield 'inline JSON' => ['config: {"theme": "dark"}', Theme::dark()];
        yield 'a comment at the first column' => ["config:\n# the theme\n  theme: dark", Theme::dark()];
        yield 'a quoted key' => ["\"config\":\n  theme: dark", Theme::dark()];
    }

    #[DataProvider('initDirectives')]
    public function testReadsTheThemeOfAnInitDirective(string $directive): void
    {
        $preamble = Preamble::read($directive."\nflowchart LR\n    A --> B\n");

        $this->assertEquals(Theme::dark(), $preamble->theme);
        $this->assertSame([], $preamble->warnings);
        $this->assertSame('flowchart LR', trim(explode("\n", $preamble->source)[substr_count($directive, "\n") + 1]));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function initDirectives(): iterable
    {
        yield 'double quotes' => ['%%{init: {"theme": "dark"}}%%'];
        yield 'single quotes' => ["%%{init: {'theme':'dark'}}%%"];
        yield 'spaced' => ["  %%{ initialize : { 'theme' : 'dark' } }%%"];
        yield 'over several lines' => ["%%{\n  init: {\n    \"theme\": \"dark\"\n  }\n}%%"];
    }

    public function testReadsAnIndentedFrontmatterAsMermaidDoes(): void
    {
        $preamble = Preamble::read("  ---\n  title: Flow\n  config:\n    theme: dark\n  'displayMode': compact\n  ---\nflowchart LR\n    A --> B\n");

        $this->assertSame('Flow', $preamble->title);
        $this->assertEquals(Theme::dark(), $preamble->theme);
        $this->assertSame([[5, 'Ignored setting displayMode']], self::warnings($preamble));
    }

    public function testOneUnreadableInitDirectiveDropsThemAllAsInMermaid(): void
    {
        $preamble = Preamble::read("%%{init: {\"theme\": \"dark\"}}%%\n%%{init: {bad}}%%\nflowchart LR\n    A --> B\n");

        $this->assertNull($preamble->theme);
        $this->assertSame([[1, 'Ignored init directive, dropped with the unreadable one'], [2, 'Ignored unreadable init directive']], self::warnings($preamble));
    }

    public function testDirectivesLeftOpenAreReadInLinearTimeAndReportedOnce(): void
    {
        $source = "flowchart LR\n".str_repeat("%%{\n", 50_000)."    A --> B\n";
        $started = microtime(true);
        $preamble = Preamble::read($source);

        $this->assertLessThan(5.0, microtime(true) - $started);
        $this->assertSame([[2, 'Ignored unreadable directive']], self::warnings($preamble));
    }

    public function testKeepsTheStatementAfterADirectiveOnItsLine(): void
    {
        $preamble = Preamble::read("%%{init: {\"theme\": \"dark\"}}%% %%{wrap}%% flowchart LR\n    A --> B\n");

        $this->assertEquals(Theme::dark(), $preamble->theme);
        $this->assertSame(['flowchart LR', '    A --> B'], explode("\n", $preamble->source));
        $this->assertSame("\n\nflowchart LR\n    A --> B", Preamble::read("%%{\n  init: {\"theme\": \"dark\"}\n}%% flowchart LR\n    A --> B\n")->source);
    }

    public function testReadsAnInitDirectiveAfterTheHeader(): void
    {
        $preamble = Preamble::read("flowchart LR\n    %%{init: {\"theme\": \"neutral\"}}%%\n    A --> B\n");

        $this->assertEquals(Theme::neutral(), $preamble->theme);
        $this->assertSame(['flowchart LR', '', '    A --> B'], explode("\n", $preamble->source));
    }

    public function testTheInitDirectiveWinsOverTheFrontmatterAndTheLastDirectiveWins(): void
    {
        $preamble = Preamble::read("---\nconfig:\n  theme: neutral\n---\n%%{init: {'theme': 'forest'}}%%\n%%{init: {'theme': 'dark'}}%%\nflowchart LR\n");

        $this->assertEquals(Theme::dark(), $preamble->theme);
        $this->assertSame([], $preamble->warnings);
    }

    #[DataProvider('themesWithoutAPreset')]
    public function testAThemeWithoutAPresetIsReportedAndLeftOut(string $source, int $line, string $message): void
    {
        $preamble = Preamble::read($source);

        $this->assertNull($preamble->theme);
        $this->assertSame([[$line, $message]], self::warnings($preamble));
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function themesWithoutAPreset(): iterable
    {
        yield 'forest in the frontmatter' => ["---\nconfig:\n  theme: forest\n---\nflowchart LR\n", 3, 'Ignored theme forest'];
        yield 'base in a directive' => ["%%{init: {\"theme\": \"base\"}}%%\nflowchart LR\n", 1, 'Ignored theme base'];
        yield 'a theme the directive overrides' => ["---\nconfig:\n  theme: dark\n---\n%%{init: {'theme': 'forest'}}%%\nflowchart LR\n", 5, 'Ignored theme forest'];
        yield 'a theme that is no text' => ["%%{init: {\"theme\": 3}}%%\nflowchart LR\n", 1, 'Ignored setting theme'];
        yield 'a theme without a value' => ["---\nconfig:\n  theme:\n---\nflowchart LR\n", 3, 'Ignored setting theme'];
    }

    #[DataProvider('modes')]
    public function testReportsTheSettingsItDoesNotApplyInBothModes(bool $strict): void
    {
        $preamble = Preamble::read(
            "---\ntitle: Flow\ndisplayMode: compact\nconfig:\n  theme: dark\n  themeVariables:\n    primaryColor: \"#ff0000\"\n  \"look\": handDrawn\n   - stray\n  - item\naccessibility:\n  displayMode: nested\n---\n%%{init: {'flowchart': {'curve': 'linear'}, 'theme': 'dark'}}%%\n%%{wrap}%%\nflowchart LR\n    A --> B\n",
            strict: $strict,
        );

        $this->assertEquals(Theme::dark(), $preamble->theme);
        $this->assertSame('Flow', $preamble->title);
        $this->assertSame([
            [3, 'Ignored setting displayMode'],
            [6, 'Ignored setting themeVariables'],
            [8, 'Ignored setting look'],
            [14, 'Ignored setting flowchart'],
            [15, 'Ignored setting wrap'],
        ], self::warnings($preamble));
        foreach ($preamble->warnings as $warning) {
            $this->assertSame('warning', $warning->severity);
            $this->assertSame('parser.ignored_statement', $warning->code);
        }
        $this->assertSame('themeVariables:', $preamble->warnings[1]->source?->content);
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function modes(): iterable
    {
        yield 'strict' => [true];
        yield 'lenient' => [false];
    }

    #[DataProvider('unreadableSettings')]
    public function testUnreadableSettingsAreReportedAndSkipped(string $source, int $line, string $message): void
    {
        $preamble = Preamble::read($source);

        $this->assertNull($preamble->theme);
        $this->assertSame([[$line, $message]], self::warnings($preamble));
        $this->assertStringContainsString('A --> B', $preamble->source);
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function unreadableSettings(): iterable
    {
        yield 'an init directive that is no object' => ["%%{init: dark}%%\nflowchart LR\n    A --> B\n", 1, 'Ignored unreadable init directive'];
        yield 'an init directive that is a list' => ["%%{init: ['dark']}%%\nflowchart LR\n    A --> B\n", 1, 'Ignored unreadable init directive'];
        yield 'a broken directive' => ["%%{ }%%\nflowchart LR\n    A --> B\n", 1, 'Ignored unreadable directive'];
        yield 'an unclosed directive' => ["%%{init: {'theme': 'dark'}\nflowchart LR\n    A --> B\n", 1, 'Ignored unreadable directive'];
        yield 'a YAML flow mapping' => ["---\nconfig: { theme: dark }\n---\nflowchart LR\n    A --> B\n", 2, 'Ignored setting config'];
    }

    public function testAnEmptyInitDirectiveSetsNothing(): void
    {
        $preamble = Preamble::read("%%{init: {}}%%\nflowchart LR\n");

        $this->assertNull($preamble->theme);
        $this->assertSame([], $preamble->warnings);
    }

    public function testDroppingAStyleKeepsTheTheme(): void
    {
        $preamble = Preamble::read("%%{init: {'theme': 'dark'}}%%\nflowchart LR\n    A --> B\n    style A color\n", strict: false);

        $this->assertEquals(Theme::dark(), $preamble->withoutStyleAt(4)?->theme);
    }

    /**
     * @return list<array{int, string}>
     */
    private static function warnings(Preamble $preamble): array
    {
        return array_map(static fn (ParserDiagnostic $warning): array => [$warning->lineNumber(), $warning->message], $preamble->warnings);
    }

    public function testKeepsTheGitGraphSettingsAGrammarReads(): void
    {
        $preamble = Preamble::read("---\nconfig:\n  gitGraph:\n    mainBranchName: trunk\n    showBranches: false\n    rotateCommitLabel: true\n---\n%%{init: {\"gitGraph\": {\"mainBranchOrder\": 2, \"showCommitLabel\": \"no\"}}}%%\ngitGraph\n");

        $this->assertSame(['gitGraph' => ['mainBranchName' => 'trunk', 'showBranches' => false, 'mainBranchOrder' => 2]], $preamble->diagramSettings);
        $this->assertSame([[6, 'Ignored setting gitGraph.rotateCommitLabel'], [8, 'Ignored setting gitGraph.showCommitLabel']], self::warnings($preamble));
    }

    public function testAGitGraphSettingOfTheWrongTypeIsIgnored(): void
    {
        $preamble = Preamble::read("%%{init: {\"gitGraph\": {\"mainBranchName\": \"my trunk\", \"mainBranchOrder\": \"first\", \"showBranches\": [true]}}}%%\ngitGraph\n");

        $this->assertSame([], $preamble->diagramSettings);
        $this->assertSame([[1, 'Ignored setting gitGraph.mainBranchName'], [1, 'Ignored setting gitGraph.mainBranchOrder'], [1, 'Ignored setting gitGraph.showBranches']], self::warnings($preamble));
    }

    public function testGitGraphSettingsOfAnotherDiagramAreReportedOnce(): void
    {
        $preamble = Preamble::read("---\nconfig:\n  gitGraph:\n    mainBranchName: trunk\n    showBranches: false\n---\nflowchart LR\n    A --> B\n");

        $this->assertSame([], $preamble->diagramSettings);
        $this->assertSame([[4, 'Ignored setting gitGraph']], self::warnings($preamble));
    }

    /**
     * Mermaid draws no title in a mindmap: a frontmatter one is dropped,
     * with a warning.
     */
    public function testAFrontmatterTitleIsDroppedWithAWarning(): void
    {
        $result = Diagram::tryFromMermaid("---\ntitle: Plan\n---\nmindmap\n  Root\n");

        $this->assertSame([[2, 'Ignored setting title']], array_map(static fn ($warning): array => [$warning->span->startLine, $warning->message], $result->getWarnings()));
        $this->assertSame([], Diagram::tryFromMermaid("---\ntitle: Plan\n---\nflowchart LR\n  A\n")->getWarnings());
    }
}
