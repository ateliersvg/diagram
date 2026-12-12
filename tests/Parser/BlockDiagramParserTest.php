<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Parser;

use Atelier\Diagram\Block\BlockDiagram;
use Atelier\Diagram\Block\BlockDiagramBuilder;
use Atelier\Diagram\Block\BlockGroup;
use Atelier\Diagram\Block\BlockNode;
use Atelier\Diagram\Block\BlockRelationship;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Flow\FlowLine;
use Atelier\Diagram\Model\ArrowHead;
use Atelier\Diagram\Parser\BlockDiagramParser;
use Atelier\Diagram\Parser\Support\HeaderParser;
use Atelier\Diagram\Renderer\Markdown\BlockDiagramSerializer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BlockDiagramParser::class)]
#[CoversClass(BlockDiagramSerializer::class)]
#[CoversClass(BlockDiagramBuilder::class)]
#[CoversClass(BlockDiagram::class)]
#[CoversClass(BlockNode::class)]
#[CoversClass(BlockGroup::class)]
#[CoversClass(BlockRelationship::class)]
final class BlockDiagramParserTest extends TestCase
{
    public function testParsesBlockSubset(): void
    {
        $diagram = (new BlockDiagramParser())->parse(<<<'MERMAID'
            block
                title Layout kernel
                block Solver [LayoutSolver]
                block Grid [Grid]
                group Primitives [Primitives]
                    block Rect [Rect]
                    block Insets [Insets]
                end
                Solver -> Grid : solves
            MERMAID);

        $this->assertSame('Layout kernel', $diagram->title?->text);
        $this->assertSame('LayoutSolver', $diagram->nodes[0]->label);
        $this->assertSame('Primitives', $diagram->groups[0]->label);
        $this->assertSame(['Rect', 'Insets'], $diagram->groups[0]->nodeIds);
        $this->assertSame('solves', $diagram->relationships[0]->label?->text);
    }

    public function testRoundTripsCanonicalMermaid(): void
    {
        $source = <<<'MERMAID'
            block
                title Layout kernel
                block Solver [LayoutSolver]
                group Primitives [Primitives]
                    block Rect [Rect]
                end
                Solver -> Rect : places
            MERMAID;

        $parser = new BlockDiagramParser();
        $serializer = new BlockDiagramSerializer();

        $this->assertSame($serializer->serialize($parser->parse($source)), $serializer->serialize($parser->parse($serializer->serialize($parser->parse($source)))));
    }

    public function testUnsupportedSyntaxThrowsAtSourceLine(): void
    {
        try {
            (new BlockDiagramParser())->parse("block\ncomponent Api [API]\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Unsupported block diagram syntax at line 2: "component Api [API]"', $exception->getMessage());
            $this->assertSame('parser.unsupported_syntax', $exception->getDiagnostic()->code);
            $this->assertSame('component Api [API]', $exception->getDiagnostic()->source?->content);
            $this->assertSame(2, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(2, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testEmptyNodeLabelThrowsAtSourceLine(): void
    {
        try {
            (new BlockDiagramParser())->parse("block\n    block Solver [   ]\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Block label must not be empty at line 2: "block Solver [   ]"', $exception->getMessage());
            $this->assertSame('parser.empty_label', $exception->getDiagnostic()->code);
            $this->assertSame('block Solver [   ]', $exception->getDiagnostic()->source?->content);
            $this->assertSame(2, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(2, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testEmptyGroupLabelThrowsAtSourceLine(): void
    {
        try {
            (new BlockDiagramParser())->parse("block\n    group Empty [   ]\n    block Solver [Solver]\nend\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Block group label must not be empty at line 2: "group Empty [   ]"', $exception->getMessage());
            $this->assertSame('parser.empty_label', $exception->getDiagnostic()->code);
            $this->assertSame('group Empty [   ]', $exception->getDiagnostic()->source?->content);
            $this->assertSame(2, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(2, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testUnexpectedEndThrowsAtSourceLine(): void
    {
        try {
            (new BlockDiagramParser())->parse("block\nend\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Unexpected block diagram block end at line 2: "end"', $exception->getMessage());
            $this->assertSame('parser.unexpected_block_end', $exception->getDiagnostic()->code);
            $this->assertSame('end', $exception->getDiagnostic()->source?->content);
            $this->assertSame(2, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(2, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testNestedGroupThrowsAtSourceLine(): void
    {
        try {
            (new BlockDiagramParser())->parse("block\ngroup A [A]\ngroup B [B]\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Nested block groups are not supported yet at line 3: "group B [B]"', $exception->getMessage());
            $this->assertSame('parser.nested_block', $exception->getDiagnostic()->code);
            $this->assertSame('group B [B]', $exception->getDiagnostic()->source?->content);
            $this->assertSame(3, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(3, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testUnclosedGroupThrowsAtOpeningLine(): void
    {
        try {
            (new BlockDiagramParser())->parse("block\ngroup A [A]\nblock Solver\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Unclosed block group "A" at line 2: "group A [A]"', $exception->getMessage());
            $this->assertSame('parser.unclosed_block', $exception->getDiagnostic()->code);
            $this->assertSame(2, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(3, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testDuplicateGroupThrowsAtSourceLine(): void
    {
        try {
            (new BlockDiagramParser())->parse(<<<'MERMAID'
                block
                    block Solver [LayoutSolver]
                    group Primitives [Primitives]
                        block Rect [Rect]
                    end
                    group Primitives [Duplicate]
                        block Other [Other]
                    end
                MERMAID);
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Duplicate block group id "Primitives" at line 6: "group Primitives [Duplicate]"', $exception->getMessage());
            $this->assertSame('parser.semantic_error', $exception->getDiagnostic()->code);
            $this->assertSame('group Primitives [Duplicate]', $exception->getDiagnostic()->source?->content);
            $this->assertSame(6, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(6, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testEmptyGroupThrowsAtHeaderLine(): void
    {
        try {
            (new BlockDiagramParser())->parse(<<<'MERMAID'
                block
                    block Solver [LayoutSolver]
                    group Empty [Empty]
                    end
                MERMAID);
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Block group "Empty" must contain at least one block at line 1: "block"', $exception->getMessage());
            $this->assertSame('parser.semantic_error', $exception->getDiagnostic()->code);
            $this->assertSame('block', $exception->getDiagnostic()->source?->content);
            $this->assertSame(1, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(1, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testParsesViaHeaderEntryPoint(): void
    {
        $source = "block\ntitle Layout kernel\nblock Solver [LayoutSolver]\ngroup Primitives [Primitives]\nblock Rect [Rect]\nend\nSolver -> Rect : places\n";
        $header = HeaderParser::firstSignificantLine($source);

        $diagram = (new BlockDiagramParser())->parse($source, null, $header);

        $this->assertSame('Layout kernel', $diagram->title?->text);
        $this->assertSame('LayoutSolver', $diagram->nodes[0]->label);
        $this->assertSame('Primitives', $diagram->groups[0]->label);
        $this->assertSame('places', $diagram->relationships[0]->label?->text);
    }

    public function testUnclosedGroupViaHeaderThrowsAtOpeningLine(): void
    {
        $source = "block\ngroup A [A]\nblock Solver\n";
        $header = HeaderParser::firstSignificantLine($source);

        try {
            (new BlockDiagramParser())->parse($source, null, $header);
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Unclosed block group "A" at line 2: "group A [A]"', $exception->getMessage());
            $this->assertSame('parser.unclosed_block', $exception->getDiagnostic()->code);
            $this->assertSame(2, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(3, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testWritesTheMermaidBlockGrammar(): void
    {
        $diagram = (new BlockDiagramBuilder())
            ->title('Layout kernel')
            ->beginGroup('Core', 'Core (v2)')
            ->block('Solver', 'Layout solver')
            ->endGroup()
            ->block('Cache')
            ->relationship('Solver', 'Cache', 'fills')
            ->relationship('Cache', 'Solver')
            ->build();

        $this->assertSame(<<<'MERMAID'
            ---
            title: Layout kernel
            ---
            block-beta
                block:Core["Core (v2)"]
                    Solver["Layout solver"]
                end
                Cache["Cache"]
                Solver -- "fills" --> Cache
                Cache --> Solver

            MERMAID, (new BlockDiagramSerializer())->serialize($diagram));
    }

    public function testReadsTheMermaidBlockGrammar(): void
    {
        $diagram = (new BlockDiagramParser())->parse(<<<'MERMAID'
            block-beta
                columns 3
                block:Core["Core"]:2
                    Solver["Layout solver"] Grid
                end
                space Cache[Cache]:2
                Solver -- "fills" --> Cache
                Grid --- Cache
            MERMAID);

        $this->assertSame(['Solver', 'Grid', 'Cache'], array_map(static fn (BlockNode $node): string => $node->id, $diagram->nodes));
        $this->assertSame(['Layout solver', 'Grid', 'Cache'], array_map(static fn (BlockNode $node): string => $node->label, $diagram->nodes));
        $this->assertSame(['Core', 'Core', null], array_map(static fn (BlockNode $node): ?string => $node->groupId, $diagram->nodes));
        $this->assertSame('fills', $diagram->relationships[0]->label?->text);
        $this->assertNull($diagram->relationships[1]->label);
    }

    public function testTheBareHeaderReadsBothDialects(): void
    {
        $mermaid = (new BlockDiagramParser())->parse("block\n    Solver[\"Solver\"] Grid\n    Solver --> Grid\n");
        $atelier = (new BlockDiagramParser())->parse("block\n    block Solver [Solver]\n    block Grid\n    Solver -> Grid\n");

        $this->assertEquals($atelier, $mermaid);
    }

    public function testRejectsWhatTheMermaidBlockSubsetLeavesOut(): void
    {
        $cases = [
            "block-beta\n    Api((Gateway))\n" => 'Unsupported block diagram syntax',
            "block-beta\n    block\n        A\n    end\n" => 'A block group needs an id, written "block:id"',
            "block-beta\n    block:A\n    block:B\n" => 'Nested block groups are not supported yet',
        ];

        foreach ($cases as $source => $message) {
            try {
                (new BlockDiagramParser())->parse($source);
                $this->fail('Expected a ParseException.');
            } catch (ParseException $exception) {
                $this->assertStringContainsString($message, $exception->getMessage());
            }
        }
    }

    public function testALegacySourceWithOnlyATitleAndArrowsIsReadAsTheAtelierDialect(): void
    {
        foreach (["block\n    title Kernel\n    Solver -> Grid\n", "block\n    Solver -> Grid : uses\n"] as $source) {
            $diagram = (new BlockDiagramParser())->parse($source);

            $this->assertSame(['Solver', 'Grid'], array_map(static fn ($node): string => $node->id, $diagram->nodes));
            $this->assertCount(1, $diagram->relationships);
        }
    }

    public function testTheAtelierDialectRejectsAStatementItDoesNotKnow(): void
    {
        try {
            (new BlockDiagramParser())->parse("block\n    block Api [Api]\n    port Api\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame(3, $exception->getLineNumber());
            $this->assertSame('parser.unsupported_syntax', $exception->getDiagnostic()->code);
        }
    }

    public function testAGroupOfSeveralBlocksIsWrittenOnce(): void
    {
        $mermaid = "block-beta\n    block:Core[\"Core\"]\n        A[\"A\"]\n        B[\"B\"]\n    end\n";

        $this->assertSame($mermaid, (new BlockDiagramSerializer())->serialize((new BlockDiagramParser())->parse($mermaid)));
    }

    public function testABlockIdMermaidReadsAsAKeywordIsNotWritten(): void
    {
        foreach (['end', 'space', 'block', 'default', 'linkStyle', 'interpolate', 'class', 'classDef', 'style'] as $id) {
            try {
                (new BlockDiagramSerializer())->serialize((new BlockDiagramBuilder())->block($id, 'X')->build());
                $this->fail(\sprintf('"%s" was written.', $id));
            } catch (InvalidArgumentException $exception) {
                $this->assertSame(\sprintf('Cannot render block diagram to Mermaid: block id "%s" is a Mermaid keyword.', $id), $exception->getMessage());
            }
        }
    }

    public function testAnArrowInsideALabelDoesNotMakeTheSourceTheOldDialect(): void
    {
        $diagram = (new BlockDiagramParser())->parse("block\n    A[\"x->y\"]\n    A -- \"a->b\" --> B\n");

        $this->assertSame('x->y', $diagram->nodes[0]->label);
        $this->assertSame('a->b', $diagram->relationships[0]->label?->text);
    }

    public function testABlockIsDeclaredOnce(): void
    {
        $this->expectException(ParseException::class);
        $this->expectExceptionMessage('Duplicate block id "A" at line 5');

        (new BlockDiagramParser())->parse("block-beta\n  block:G\n    A\n  end\n  A\n");
    }

    public function testKeepsColumnsSpansAndSpacesInSourceOrder(): void
    {
        $source = <<<'MERMAID'
            block-beta
                columns 3
                a["Load balancer"]:3
                space b space:2
                block:cache["Cache"]:3
                    columns 2
                    r1 space r2:2
                end
                columns auto

            MERMAID;
        $diagram = (new BlockDiagramParser())->parse($source);

        $this->assertSame(3, $diagram->columns);
        $this->assertSame(['a', 1, 'b', 2, 'cache'], $diagram->items());
        $this->assertSame([3, 1, 1, 2], array_map(static fn (BlockNode $node): int => $node->width, $diagram->nodes));
        $this->assertSame(3, $diagram->groups[0]->width);
        $this->assertSame(2, $diagram->groups[0]->columns);
        $this->assertSame(['r1', 1, 'r2'], $diagram->groups[0]->items());

        $mermaid = (new BlockDiagramSerializer())->serialize($diagram);
        $this->assertStringContainsString("    columns 3\n    a[\"Load balancer\"]:3\n    space\n    b[\"b\"]\n    space:2\n    block:cache[\"Cache\"]:3\n        columns 2\n        r1[\"r1\"]\n        space\n        r2[\"r2\"]:2\n    end\n", $mermaid);
        $this->assertEquals($diagram, (new BlockDiagramParser())->parse($mermaid));
    }

    public function testRejectsAGridOfNoColumnAndABlockOfNoWidth(): void
    {
        foreach (["block-beta\n    columns 0\n    a\n" => 'A block grid has at least one column', "block-beta\n    a:0\n" => 'A block spans at least one column'] as $source => $message) {
            try {
                (new BlockDiagramParser())->parse($source);
                $this->fail('Expected a ParseException.');
            } catch (ParseException $exception) {
                $this->assertStringStartsWith($message, $exception->getMessage());
                $this->assertSame(2, $exception->getDiagnostic()->span->startLine);
            }
        }
    }

    public function testReadsAndWritesAGroupSpanAfterItsLabel(): void
    {
        $diagram = (new BlockDiagramParser())->parse("block-beta\n    columns 3\n    block:g[\"Label\"]:2\n        a\n    end\n    block:h:1\n        b\n    end\n");

        $this->assertSame([['g', 'Label', 2], ['h', 'h', 1]], array_map(static fn (BlockGroup $group): array => [$group->id, $group->label, $group->width], $diagram->groups));
        $mermaid = (new BlockDiagramSerializer())->serialize($diagram);
        $this->assertStringContainsString("    block:g[\"Label\"]:2\n", $mermaid);
        $this->assertEquals($diagram, (new BlockDiagramParser())->parse($mermaid));
    }

    public function testALinkToAGroupKeepsTheGroup(): void
    {
        $diagram = (new BlockDiagramParser())->parse("block-beta\n    block:g\n        a\n    end\n    c\n    g --> c\n    c --> g\n");

        $this->assertSame(['a', 'c'], array_map(static fn (BlockNode $node): string => $node->id, $diagram->nodes));
        $mermaid = (new BlockDiagramSerializer())->serialize($diagram);
        $this->assertSame("block-beta\n    block:g[\"g\"]\n        a[\"a\"]\n    end\n    c[\"c\"]\n    g --> c\n    c --> g\n", $mermaid);
        $this->assertEquals($diagram, (new BlockDiagramParser())->parse($mermaid));
    }

    /**
     * Mermaid reads `==>` and `-.->` links, labelled or not, and takes the
     * stroke from the link that closes; they used to be read as a row of
     * blocks and fail with "Duplicate block id".
     */
    public function testReadsThickAndDottedLinksAndWritesThemBack(): void
    {
        $source = "block-beta\n    a b c\n    a ==> b\n    b -.-> c\n    a -- \"x\" --> c\n    b == \"y\" ==> c\n    c -. \"z\" .-> a\n";
        $diagram = (new BlockDiagramParser())->parse($source);

        $this->assertSame([FlowLine::Thick, FlowLine::Dotted, FlowLine::Solid, FlowLine::Thick, FlowLine::Dotted], array_map(static fn (BlockRelationship $link): FlowLine => $link->line, $diagram->relationships));
        $this->assertSame([null, null, 'x', 'y', 'z'], array_map(static fn (BlockRelationship $link): ?string => $link->label?->text, $diagram->relationships));
        $written = (new BlockDiagramSerializer())->serialize($diagram);
        $this->assertStringContainsString("    a ==> b\n    b -.-> c\n    a -- \"x\" --> c\n    b == \"y\" ==> c\n    c -. \"z\" .-> a\n", $written);
        $this->assertEquals($diagram, (new BlockDiagramParser())->parse($written));
    }

    /**
     * Mermaid reads any link its lexer takes, `-.-`, `--->`, `--x`, `===`,
     * and draws the head its last character names: an arrow for `>`, a
     * cross for `x`, none otherwise. They used to fail with "Duplicate
     * block id", or, for `===`, gain an arrowhead.
     */
    public function testReadsEveryLinkMermaidReadsWithTheHeadItNames(): void
    {
        $source = "block-beta\n    a b c\n    a -.- b\n    b ---> c\n    a --x c\n    b === c\n    c -..-x a\n    a ==x b\n    b -- \"x\" --- c\n    c == \"y\" === a\n    a -. \"z\" .-x c\n";
        $diagram = (new BlockDiagramParser())->parse($source);

        $this->assertSame([ArrowHead::None, ArrowHead::Arrow, ArrowHead::Cross, ArrowHead::None, ArrowHead::Cross, ArrowHead::Cross, ArrowHead::None, ArrowHead::None, ArrowHead::Cross], array_map(static fn (BlockRelationship $link): ArrowHead => $link->head, $diagram->relationships));
        $this->assertSame([FlowLine::Dotted, FlowLine::Solid, FlowLine::Solid, FlowLine::Thick, FlowLine::Dotted, FlowLine::Thick, FlowLine::Solid, FlowLine::Thick, FlowLine::Dotted], array_map(static fn (BlockRelationship $link): FlowLine => $link->line, $diagram->relationships));
        $written = (new BlockDiagramSerializer())->serialize($diagram);
        $this->assertStringContainsString("    a -.- b\n    b --> c\n    a --x c\n    b === c\n    c -.-x a\n    a ==x b\n    b -- \"x\" --- c\n    c == \"y\" === a\n    a -. \"z\" .-x c\n", $written);
        $this->assertEquals($diagram, (new BlockDiagramParser())->parse($written));
    }

    /**
     * A circle end and a head at the start Mermaid draws, but the model has
     * neither: they are refused with what to write instead, not read as a
     * row of blocks.
     */
    public function testACircleEndOrAHeadAtTheStartIsRefusedForWhatItIs(): void
    {
        foreach (['a --o b' => 'circle-ended links are not supported', 'a <--> b' => 'links with a head at the start are not supported', 'a x-. "l" .-x b' => 'links with a head at the start are not supported'] as $link => $message) {
            try {
                (new BlockDiagramParser())->parse("block-beta\n    a b\n    ".$link."\n");
                $this->fail('Expected a ParseException for '.$link.'.');
            } catch (ParseException $exception) {
                $this->assertStringContainsString($message, $exception->getMessage());
                $this->assertSame(3, $exception->getLineNumber());
            }
        }
    }

    public function testALinkWithAnOpenArrowheadCannotBeWritten(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('link "a" to "b" uses an open arrowhead');
        (new BlockDiagramSerializer())->serialize((new BlockDiagramBuilder())->relationship('a', 'b', head: ArrowHead::Open)->build());
    }
}
