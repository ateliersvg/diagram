<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Block;

use Atelier\Diagram\Block\BlockDiagram;
use Atelier\Diagram\Block\BlockDiagramBuilder;
use Atelier\Diagram\Block\BlockGroup;
use Atelier\Diagram\Block\BlockNode;
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Layout\Block\BlockLayoutEngine;
use Atelier\Diagram\Layout\Support\ElementStyle;
use Atelier\Diagram\Model\LineStyle;
use Atelier\Diagram\Model\Style;
use Atelier\Diagram\Model\StyleSheet;
use Atelier\Diagram\Parser\BlockDiagramParser;
use Atelier\Diagram\Parser\Support\Preamble;
use Atelier\Diagram\Renderer\Markdown\BlockDiagramSerializer;
use Atelier\Diagram\Renderer\Markdown\MermaidStyleStatements;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Text\FontWeight;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(BlockDiagram::class)]
#[CoversClass(BlockDiagramBuilder::class)]
#[CoversClass(BlockDiagramParser::class)]
#[CoversClass(BlockDiagramSerializer::class)]
#[CoversClass(MermaidStyleStatements::class)]
#[CoversClass(BlockLayoutEngine::class)]
#[CoversClass(ElementStyle::class)]
#[CoversClass(Preamble::class)]
#[CoversClass(Diagram::class)]
final class BlockStyleTest extends TestCase
{
    private const string STYLED = <<<'MERMAID'
        block-beta
            columns 2
            block:Core["Core"]
                Api Db
            end
            Web
            Web --> Api
            classDef hot fill:#fee2e2,stroke:#b91c1c
            classDef calm fill:#dcfce7
            class Api,Web hot
            class Api calm
            style Web color:#7f1d1d,font-weight:normal
        MERMAID;

    public function testEveryStyleStatementIsRead(): void
    {
        $styles = (new BlockDiagramParser())->parse(self::STYLED)->styles;

        $this->assertSame(['hot', 'calm'], array_keys($styles->classDefs));
        $this->assertSame(['Api' => ['hot', 'calm'], 'Web' => ['hot']], $styles->classes);
        $this->assertSame('color:#7f1d1d,font-weight:normal', $styles->styles['Web']->toMermaid());
    }

    public function testStylesAreWrittenAfterTheStructureAndReadBackTheSame(): void
    {
        $mermaid = Diagram::fromMermaid(self::STYLED)->toMermaid();

        $this->assertStringEndsWith(<<<'MERMAID'
                Web --> Api
                classDef hot fill:#fee2e2,stroke:#b91c1c
                classDef calm fill:#dcfce7
                class Api,Web hot
                class Api calm
                style Web color:#7f1d1d,font-weight:normal

            MERMAID, $mermaid);
        $this->assertSame($mermaid, Diagram::fromMermaid($mermaid)->toMermaid());
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function rejected(): iterable
    {
        yield 'default class' => ["block-beta\n    A\n    classDef default fill:#f00\n", 3, 'A block diagram takes no "default" class'];
        yield 'class before its block' => ["block-beta\n    class A hot\n    A\n", 2, '"A" names no block declared above'];
        yield 'style before its block' => ["block-beta\n    style A fill:#f00\n    A\n", 2, '"A" names no block declared above'];
        yield 'group' => ["block-beta\n    block:G\n        A\n    end\n    class G hot\n", 5, 'Group "G" cannot take a class or a style'];
        yield 'several blocks in one style' => ["block-beta\n    A B\n    style A,B fill:#f00\n", 3, ''];
        yield 'unknown property' => ["block-beta\n    A\n    style A font-size:20px\n", 3, 'Unsupported style property "font-size"'];
    }

    #[DataProvider('rejected')]
    public function testAStyleMermaidWouldDrawOtherwiseIsRejectedAtItsLine(string $source, int $lineNumber, string $message): void
    {
        try {
            (new BlockDiagramParser())->parse($source);
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame($lineNumber, $exception->getLineNumber());
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }

    public function testARelationshipDeclaresTheBlocksItJoins(): void
    {
        $styles = (new BlockDiagramParser())->parse("block-beta\n    A --> B\n    style B fill:#f00\n")->styles;

        $this->assertSame(['B'], array_keys($styles->styles));
    }

    public function testAStyleWrittenAgainReplacesTheOneBefore(): void
    {
        $styles = (new BlockDiagramParser())->parse("block-beta\n    A B\n    style A fill:#f00\n    style A stroke:#00f\n")->styles;

        $this->assertSame('stroke:#00f', $styles->styles['A']->toMermaid());
    }

    public function testAStyleStatementItCannotReadIsNoRowOfBlocks(): void
    {
        foreach (['class C hot cold', 'style C', 'classDef hot'] as $statement) {
            $result = Diagram::tryFromMermaid("block-beta\n    A B\n    {$statement}\n", strict: false);

            $this->assertSame([3], array_map(static fn ($warning): int => $warning->lineNumber(), $result->getWarnings()), $statement);
            $this->assertSame("block-beta\n    A[\"A\"]\n    B[\"B\"]\n", $result->getModel()?->toMermaid(), $statement);
        }
    }

    public function testLenientModeDrawsTheStylesItCanAndDropsTheRest(): void
    {
        $result = Diagram::tryFromMermaid("block-beta\n    class A hot\n    A\n    classDef hot fill:#f00\n    class A hot\n", strict: false);

        $this->assertTrue($result->isSuccess(), (string) $result->getDiagnostic()?->message);
        $this->assertSame([2], array_map(static fn ($warning): int => $warning->lineNumber(), $result->getWarnings()));
        $this->assertStringEndsWith("    classDef hot fill:#f00\n    class A hot\n", $result->getModel()?->toMermaid() ?? '');
    }

    public function testTheBuilderTakesTheSameStatements(): void
    {
        $diagram = (new BlockDiagramBuilder())
            ->beginGroup('G')
            ->block('A')
            ->endGroup()
            ->classDef('hot', 'fill:#fee2e2')
            ->classDef('hot', new Style(['stroke' => '#b91c1c']))
            ->addClass('hot', 'A', 'B')
            ->addClass('calm', 'A')
            ->addClass('hot', 'A')
            ->style('B', 'color:#14532d')
            ->style('B', 'font-weight:bold')
            ->build();

        $this->assertSame(['A', 'B'], array_map(static fn (BlockNode $node): string => $node->id, $diagram->nodes));
        $this->assertSame('fill:#fee2e2,stroke:#b91c1c', $diagram->styles->classDefs['hot']->toMermaid());
        $this->assertSame(['A' => ['calm', 'hot'], 'B' => ['hot']], $diagram->styles->classes);
        $this->assertSame('font-weight:bold', $diagram->styles->styles['B']->toMermaid(), 'A later style replaces the earlier one, as in Mermaid.');
    }

    public function testTheModelStylesOnlyTheBlocksMermaidStyles(): void
    {
        $nodes = [new BlockNode('A', 'A', 'G')];
        $groups = [new BlockGroup('G', 'G', ['A'])];
        foreach ([
            'Block style references unknown block "G".' => new StyleSheet(styles: ['G' => new Style(['fill' => 'red'])]),
            'Block class name "my-class" is not a word: Mermaid reads no hyphen in it.' => new StyleSheet(classes: ['A' => ['my-class']]),
            'A block diagram takes no "default" class: Mermaid applies it only to the blocks with no class.' => new StyleSheet(['default' => new Style(['fill' => 'red'])]),
        ] as $message => $styles) {
            try {
                new BlockDiagram($nodes, $groups, styles: $styles);
                $this->fail('Expected an InvalidArgumentException.');
            } catch (InvalidArgumentException $exception) {
                $this->assertSame($message, $exception->getMessage());
            }
        }
    }

    public function testABlockIsDrawnWithTheThemeUnderItsStyle(): void
    {
        $diagram = (new BlockDiagramParser())->parse("block-beta\n    Plain[\"Plain block\"] Styled[\"Styled block\"] Light[\"Light block\"]\n    style Styled fill:#fde68a,stroke:#b45309,stroke-width:3px,stroke-dasharray:4 2,color:#7c2d12\n    style Light font-weight:normal\n");
        $scene = (new BlockLayoutEngine())->layout($diagram, Theme::default());
        $theme = Theme::default();

        $rects = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && $node->width < $scene->width / 2.0));
        $styled = array_values(array_filter($rects, static fn (RectNode $rect): bool => '#fde68a' === $rect->style->fill))[0];
        $this->assertSame(['#b45309', 3.0, LineStyle::Dashed], [$styled->style->stroke, $styled->style->strokeWidth, $styled->style->lineStyle]);
        $this->assertNotSame([], array_filter($rects, static fn (RectNode $rect): bool => $theme->mutedTextColor === $rect->style->stroke && LineStyle::Solid === $rect->style->lineStyle));

        $texts = [];
        foreach ($scene->nodes as $node) {
            if ($node instanceof TextNode) {
                $texts[$node->text] = $node->style;
            }
        }
        $this->assertSame(['#7c2d12', FontWeight::Bold], [$texts['Styled block']->fill, $texts['Styled block']->fontWeight]);
        $this->assertSame(FontWeight::Normal, $texts['Light block']->fontWeight);
        $this->assertSame($theme->textColor, $texts['Plain block']->fill);
    }
}
