<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Parser\Support;

use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Parser\Support\ParserInputLimits;
use Atelier\Diagram\Parser\Support\Preamble;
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
            "stateDiagram-v2\n    A:::hot --> B\n    classDef hot fill:#f00\n    class B hot\n    style A fill:#0f0\n",
            strict: false,
        );

        $this->assertSame(['stateDiagram-v2', '    A --> B', '', '', ''], explode("\n", $preamble->source));
        $this->assertSame([2, 3, 4, 5], array_map(static fn ($warning): int => $warning->lineNumber(), $preamble->warnings));
        foreach ($preamble->warnings as $warning) {
            $this->assertSame('warning', $warning->severity);
            $this->assertSame('parser.ignored_statement', $warning->code);
        }
        $this->assertSame('classDef hot fill:#f00', $preamble->warnings[1]->source?->content);
    }

    public function testLenientModeKeepsThreeColonsThatBelongToALabel(): void
    {
        $preamble = Preamble::read("erDiagram\n    CUSTOMER[\"ratio a:::b\"]:::hot\n    ORDER(x:::y):::cold\n", strict: false);

        $this->assertSame(['    CUSTOMER["ratio a:::b"]', '    ORDER(x:::y)'], \array_slice(explode("\n", $preamble->source), 1));
        $this->assertCount(2, $preamble->warnings);
    }

    public function testLenientModeLeavesTheFlowchartStylesToTheParser(): void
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
        $this->assertNull($preamble->withoutStyleAt(2), 'An edge is no style statement.');
        $this->assertNull($preamble->withoutStyleAt(0), 'An error without a line drops nothing.');
        $this->assertNull(Preamble::read("flowchart LR\n    style A font-size:20px\n")->withoutStyleAt(2), 'Strict mode drops nothing.');
        $this->assertNull(Preamble::read("stateDiagram-v2\n    A --> B\n    style A font-size:20px\n", strict: false)->withoutStyleAt(3), 'Only the flowchart reads its styles.');
    }

    public function testAColourEndsAStyleStatementBeforeItsSemicolon(): void
    {
        $preamble = Preamble::read("flowchart LR\n    A --> B;\n    classDef hot fill:#f96;\n    style A stroke:#333;\n    A --> C[#35;];\n");

        $this->assertSame(['flowchart LR', '    A --> B', '    classDef hot fill:#f96', '    style A stroke:#333', '    A --> C[#35;]'], explode("\n", $preamble->source));
    }

    public function testLenientModeKeepsAClassDeclarationInAClassDiagram(): void
    {
        $preamble = Preamble::read("classDiagram\n    class User\n    cssClass \"User\" hot\n", strict: false);

        $this->assertSame(['classDiagram', '    class User', ''], explode("\n", $preamble->source));
        $this->assertCount(1, $preamble->warnings);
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
}
