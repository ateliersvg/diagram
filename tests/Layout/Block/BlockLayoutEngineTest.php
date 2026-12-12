<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Block;

use Atelier\Diagram\Block\BlockDiagram;
use Atelier\Diagram\Block\BlockDiagramBuilder;
use Atelier\Diagram\Block\BlockGroup;
use Atelier\Diagram\Block\BlockNode;
use Atelier\Diagram\Block\BlockRelationship;
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Layout\Block\BlockLayoutEngine;
use Atelier\Diagram\Model\LineStyle;
use Atelier\Diagram\Renderer\Svg\SvgRenderer;
use Atelier\Diagram\Scene\LineNode;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Theme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BlockLayoutEngine::class)]
#[CoversClass(BlockDiagram::class)]
#[CoversClass(BlockDiagramBuilder::class)]
#[CoversClass(BlockNode::class)]
#[CoversClass(BlockGroup::class)]
#[CoversClass(BlockRelationship::class)]
final class BlockLayoutEngineTest extends TestCase
{
    public function testClusterFillFollowsTheme(): void
    {
        $theme = Theme::dark();
        $diagram = (new BlockDiagramBuilder())
            ->block('Solver', 'LayoutSolver')
            ->beginGroup('Primitives', 'Primitives')
                ->block('Rect', 'Rect')
            ->endGroup()
            ->relationship('Solver', 'Rect', 'places')
            ->build();

        $scene = (new BlockLayoutEngine())->layout($diagram, $theme);

        $clusters = array_values(array_filter(
            $scene->nodes,
            static fn ($node): bool => $node instanceof RectNode && LineStyle::Dashed === $node->style->lineStyle,
        ));
        $this->assertNotEmpty($clusters);
        foreach ($clusters as $cluster) {
            $this->assertSame($theme->nodeFillColor, $cluster->style->fill);
        }
    }

    public function testRendersBlockDiagramToSvg(): void
    {
        $diagram = (new BlockDiagramBuilder())
            ->title('Layout kernel')
            ->block('Solver', 'LayoutSolver')
            ->block('Grid', 'Grid')
            ->beginGroup('primitives', 'Primitives')
                ->block('Rect', 'Rect')
            ->endGroup()
            ->relationship('Solver', 'Grid', 'solves')
            ->relationship('Grid', 'Rect', 'places')
            ->build();

        $svg = (new SvgRenderer())->render((new BlockLayoutEngine())->layout($diagram, Theme::default()));

        $this->assertStringContainsString('Layout kernel', $svg);
        $this->assertStringContainsString('LayoutSolver', $svg);
        $this->assertStringContainsString('Primitives', $svg);
        $this->assertStringContainsString('solves', $svg);
    }

    public function testAnUnlabelledRelationshipDrawsOnlyItsArrow(): void
    {
        $diagram = (new BlockDiagramBuilder())
            ->block('Solver', 'LayoutSolver')
            ->block('Grid', 'Grid')
            ->relationship('Solver', 'Grid')
            ->build();

        $scene = (new BlockLayoutEngine())->layout($diagram, Theme::default());
        $texts = array_map(static fn (TextNode $node): string => $node->text, array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode)));

        // A block shows its label, never its id, as in Mermaid.
        $this->assertSame(['LayoutSolver', 'Grid'], $texts);
        $this->assertNotEmpty(array_filter($scene->nodes, static fn ($node): bool => $node instanceof LineNode || $node instanceof PathNode));
    }

    public function testBlocksKeepTheirSourceOrderOnOneRowWithoutColumns(): void
    {
        require_once dirname(__DIR__, 3).'/examples/block-diagram.php';
        $scene = (new BlockLayoutEngine())->layout(buildBlockDiagram(), Theme::default());
        $texts = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode));
        $positions = [];
        foreach ($texts as $text) {
            $positions[$text->text] = $text->x;
        }

        $this->assertLessThan($positions['Grid'], $positions['LayoutSolver']);
        $this->assertLessThan($positions['TextBlock'], $positions['Grid']);
        $this->assertLessThan($positions['Rect'], $positions['TextBlock']);
    }

    public function testBlockAndGroupLabelsBreakAtNewlines(): void
    {
        $diagram = Diagram::fromMermaid("block-beta\n    block:g[\"Back<br>end\"]\n        api[\"Order<br/>API\"]\n    end\n    db[\"Data\"]\n    api --> db")->getModel();
        $this->assertInstanceOf(BlockDiagram::class, $diagram);
        $scene = (new BlockLayoutEngine())->layout($diagram, Theme::default());
        $texts = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode));
        $byText = [];
        foreach ($texts as $node) {
            $byText[$node->text] = $node;
        }

        foreach (['Back', 'end', 'Order', 'API'] as $line) {
            $this->assertArrayHasKey($line, $byText);
        }
        $this->assertArrayNotHasKey('api', $byText);
        // The group's header sits above its blocks.
        $this->assertGreaterThan($byText['end']->y, $byText['Order']->y);
        $this->assertGreaterThan($byText['Order']->y, $byText['API']->y);
    }

    public function testALinkRoundTheOuterRowStaysOnTheCanvas(): void
    {
        $diagram = Diagram::fromMermaid("block-beta\n    a b c\n    a --> c\n")->getModel();
        $this->assertInstanceOf(BlockDiagram::class, $diagram);
        $scene = (new BlockLayoutEngine())->layout($diagram, Theme::default());

        $path = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode && !str_contains($node->data, 'Z')))[0];
        preg_match_all('/(-?\d+(?:\.\d+)?) (-?\d+(?:\.\d+)?)/', $path->data, $matches, \PREG_SET_ORDER);
        $blocks = self::blocks($scene);
        foreach ($matches as $match) {
            $this->assertGreaterThan(8.0, (float) $match[2]);
            $this->assertLessThan($scene->height - 8.0, (float) $match[2]);
        }
        $this->assertCount(4, $matches);
        $this->assertGreaterThan(8.0, $blocks['a'][1]);
    }

    private const string WEB_TIER = <<<'MERMAID'
        block-beta
            columns 5
            A["Load balancer"]:5
            B["Web 1"] C["Web 2"] D["Web 3"] E["Web 4"] F["Web 5"]
            space:2 G["Gateway"] space:2
            block:cache:5
                R1["Redis primary"] R2["Redis replica"]
            end
            A --> B
            A --> F
            B --> G
            F --> G
            G --> R1
        MERMAID;

    public function testFillsTheColumnsInOrderWithSpansAndSpaces(): void
    {
        $blocks = self::blocks(self::webTier());

        $this->assertEqualsWithDelta($blocks['Web 1'][0], $blocks['Load balancer'][0], 0.01);
        $this->assertEqualsWithDelta($blocks['Web 5'][2], $blocks['Load balancer'][2], 0.01);
        $row = ['Web 1', 'Web 2', 'Web 3', 'Web 4', 'Web 5'];
        for ($i = 1; $i < 5; ++$i) {
            $this->assertEqualsWithDelta($blocks[$row[0]][1], $blocks[$row[$i]][1], 0.01);
            $this->assertGreaterThan($blocks[$row[$i - 1]][2], $blocks[$row[$i]][0]);
        }
        // Two spaces, then the gateway under the third web block.
        $this->assertEqualsWithDelta($blocks['Web 3'][0], $blocks['Gateway'][0], 0.01);
        $this->assertGreaterThan($blocks['Web 3'][3], $blocks['Gateway'][1]);
        // The cache group spans the five columns, its two blocks side by side.
        $this->assertLessThan($blocks['Redis replica'][0], $blocks['Redis primary'][2]);
        $this->assertGreaterThan($blocks['Gateway'][3], $blocks['Redis primary'][1]);
        $this->assertGreaterThan($blocks['Web 4'][2], $blocks['Redis replica'][2]);
    }

    public function testALinkPassesThroughNoOtherBlock(): void
    {
        $scene = self::webTier();
        $blocks = self::blocks($scene);
        $paths = [];
        foreach ($scene->nodes as $node) {
            if ($node instanceof LineNode) {
                $paths[] = [[$node->x1, $node->y1], [$node->x2, $node->y2]];
            } elseif ($node instanceof PathNode && str_starts_with($node->data, 'M ') && !str_contains($node->data, 'Z')) {
                preg_match_all('/(-?\d+(?:\.\d+)?) (-?\d+(?:\.\d+)?)/', $node->data, $matches, \PREG_SET_ORDER);
                $paths[] = array_map(static fn (array $match): array => [(float) $match[1], (float) $match[2]], $matches);
            }
        }
        $this->assertCount(5, $paths);

        foreach ($paths as $points) {
            foreach ($blocks as $name => [$left, $top, $right, $bottom]) {
                for ($i = 1; $i < \count($points); ++$i) {
                    // Sampled along the segment: no point inside a block, ends excepted.
                    for ($t = 0.02; $t < 0.99; $t += 0.02) {
                        $x = $points[$i - 1][0] + $t * ($points[$i][0] - $points[$i - 1][0]);
                        $y = $points[$i - 1][1] + $t * ($points[$i][1] - $points[$i - 1][1]);
                        $this->assertFalse($x > $left + 0.5 && $x < $right - 0.5 && $y > $top + 0.5 && $y < $bottom - 0.5, \sprintf('A link runs through "%s".', $name));
                    }
                }
            }
        }
    }

    public function testAGroupHeaderSitsInsideItsFrameAboveItsBlocks(): void
    {
        $diagram = Diagram::fromMermaid("---\ntitle: Kernel\n---\nblock-beta\n    block:core[\"Core\"]\n        a[\"Solver\"]\n    end\n")->getModel();
        $this->assertInstanceOf(BlockDiagram::class, $diagram);
        $scene = (new BlockLayoutEngine())->layout($diagram, Theme::default());

        $frame = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && LineStyle::Dashed === $node->style->lineStyle))[0];
        $texts = [];
        foreach ($scene->nodes as $node) {
            if ($node instanceof TextNode) {
                $texts[$node->text] = $node;
            }
        }
        $block = self::blocks($scene)['Solver'];

        $this->assertGreaterThan($frame->y + 5.0, $texts['Core']->y);
        $this->assertLessThan($block[1], $texts['Core']->y);
        // Below the title, clear of its descenders.
        $this->assertGreaterThan($texts['Kernel']->y + 6.0, $frame->y);
    }

    private static function webTier(): Scene
    {
        $diagram = Diagram::fromMermaid(self::WEB_TIER)->getModel();
        self::assertInstanceOf(BlockDiagram::class, $diagram);

        return (new BlockLayoutEngine())->layout($diagram, Theme::default());
    }

    /**
     * Each block's box, left, top, right and bottom, by its label.
     *
     * @return array<string, array{float, float, float, float}>
     */
    private static function blocks(Scene $scene): array
    {
        $boxes = [];
        $nodes = $scene->nodes;
        foreach ($nodes as $index => $node) {
            $label = $nodes[$index + 1] ?? null;
            if ($node instanceof RectNode && LineStyle::Solid === $node->style->lineStyle && 3.0 === $node->cornerRadius && $label instanceof TextNode) {
                $boxes[$label->text] = [$node->x, $node->y, $node->x + $node->width, $node->y + $node->height];
            }
        }

        return $boxes;
    }
}
