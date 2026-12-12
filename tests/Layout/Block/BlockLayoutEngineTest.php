<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Block;

use Atelier\Diagram\Block\BlockDiagram;
use Atelier\Diagram\Block\BlockDiagramBuilder;
use Atelier\Diagram\Block\BlockGroup;
use Atelier\Diagram\Block\BlockNode;
use Atelier\Diagram\Block\BlockRelationship;
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Flow\FlowLine;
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

    /**
     * As in Mermaid, a `==>` link is drawn thick and a `-.->` one dotted.
     */
    public function testAThickOrDottedLinkKeepsItsStroke(): void
    {
        $diagram = (new BlockDiagramBuilder())
            ->block('a')->block('b')->block('c')
            ->relationship('a', 'b', line: FlowLine::Thick)
            ->relationship('b', 'c', line: FlowLine::Dotted)
            ->build();

        $scene = (new BlockLayoutEngine())->layout($diagram, Theme::default());
        $lines = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof LineNode));

        $this->assertCount(2, $lines);
        $this->assertSame(2.0 * Theme::default()->strokeWidth, $lines[0]->style->strokeWidth);
        $this->assertSame(LineStyle::Solid, $lines[0]->style->lineStyle);
        $this->assertSame(Theme::default()->strokeWidth, $lines[1]->style->strokeWidth);
        $this->assertSame(LineStyle::Dotted, $lines[1]->style->lineStyle);
    }

    /**
     * The shaft stops at the base of the head, so a thick one does not blunt
     * its tip; a dotted line keeps square ends, so its dots stay apart; and
     * a label goes beside the line, not over it.
     */
    public function testALinkStopsAtItsHeadAndItsLabelLeavesItInSight(): void
    {
        $theme = Theme::default();
        $su = $theme->spacingUnit;
        $scene = (new BlockLayoutEngine())->layout(Diagram::fromMermaid("block-beta\n  columns 2\n  a[\"Alpha\"] b[\"Beta\"]\n  c[\"Gamma\"] d[\"Delta\"]\n  a == \"thick label\" ==> b\n  b -.-> d\n  c --> d\n")->getModel(), $theme);
        $lines = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof LineNode));
        $heads = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode && str_ends_with($node->data, 'Z')));
        $this->assertCount(3, $lines);
        $this->assertCount(3, $heads);

        foreach ($lines as $index => $line) {
            preg_match_all('/-?\d+(?:\.\d+)?/', $heads[$index]->data, $numbers);
            [$tipX, $tipY] = [(float) $numbers[0][0], (float) $numbers[0][1]];
            $this->assertEqualsWithDelta(1.15 * $su, hypot($tipX - $line->x2, $tipY - $line->y2), 0.01, 'The shaft stops at the base of the head.');
        }
        $this->assertNull($lines[1]->style->strokeLineCap);

        $halo = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && 0.96 === $node->style->opacity))[0];
        $this->assertLessThanOrEqual($lines[0]->y1 - 0.5 * $lines[0]->style->strokeWidth, $halo->y + $halo->height, 'The label sits above the line.');
    }

    /**
     * As in Mermaid, `---` and `===` end with no head, the line reaching the
     * block, and `--x` with a cross on the line.
     */
    public function testALinkEndsWithTheHeadItNames(): void
    {
        $scene = (new BlockLayoutEngine())->layout(Diagram::fromMermaid("block-beta\n  a b c d\n  a --- b\n  b === c\n  c --x d\n")->getModel(), Theme::default());
        $lines = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof LineNode));
        $heads = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode));

        $this->assertCount(3, $lines);
        $this->assertCount(1, $heads, 'Only the cross: no arrowhead on an open link.');
        $this->assertSame(2, substr_count($heads[0]->data, 'M '), 'A cross is two strokes.');
        foreach ($lines as $line) {
            $this->assertEqualsWithDelta(2.0 * Theme::default()->spacingUnit, $line->x2 - $line->x1, 0.01, 'Each line runs from border to border.');
        }
    }

    public function testBlocksKeepTheirSourceOrderOnOneRowWithoutColumns(): void
    {
        $diagram = Diagram::fromMermaid("block-beta\n    Solver[\"LayoutSolver\"] Grid Text[\"TextBlock\"]\n    block:primitives[\"Primitives\"]\n        Rect\n        Insets\n    end\n    Solver -- \"solves\" --> Grid\n")->getModel();
        $this->assertInstanceOf(BlockDiagram::class, $diagram);
        $scene = (new BlockLayoutEngine())->layout($diagram, Theme::default());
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

    public function testGapsAreNarrowButWhereALabelStands(): void
    {
        $scene = self::scene("block-beta\n    columns 3\n    a b c\n    d e f\n    block:g\n        columns 2\n        h i j k\n    end\n    a -- \"a long link label\" --> b\n    b -- \"down\" --> e\n    h -- \"inside the group\" --> i\n");
        $blocks = self::blocks($scene);
        $su = Theme::default()->spacingUnit;

        // Mermaid's few pixels between blocks no label stands between.
        $this->assertEqualsWithDelta(2.0 * $su, $blocks['c'][0] - $blocks['b'][2], 0.01);
        $this->assertEqualsWithDelta(3.5 * $su, $blocks['h'][1] - $blocks['d'][3], 0.01);
        // The labels have room where they stand, and only there.
        $this->assertGreaterThan(12.0 * $su, $blocks['b'][0] - $blocks['a'][2]);
        $this->assertGreaterThan(4.0 * $su, $blocks['d'][1] - $blocks['a'][3]);
        $this->assertGreaterThan(12.0 * $su, $blocks['i'][0] - $blocks['h'][2]);
        $this->assertEqualsWithDelta($blocks['i'][0] - $blocks['h'][2], $blocks['k'][0] - $blocks['j'][2], 0.01);
        $this->assertEqualsWithDelta(2.0 * $su, $blocks['j'][1] - $blocks['h'][3], 0.01);
    }

    public function testALabelStandsOnItsLinkBetweenTheBlocks(): void
    {
        $scene = self::scene("block-beta\n    columns 3\n    a space b\n    space c space\n    a -- \"across\" --> b\n    a -- \"slant\" --> c\n");
        $blocks = self::blocks($scene);
        $labels = [];
        foreach ($scene->nodes as $node) {
            if ($node instanceof TextNode && \in_array($node->text, ['across', 'slant'], true)) {
                $labels[$node->text] = $node;
            }
        }

        // Above the straight link, half way between the blocks it joins.
        $this->assertEqualsWithDelta(($blocks['a'][2] + $blocks['b'][0]) / 2.0, $labels['across']->x, 1.0);
        $this->assertGreaterThan($blocks['a'][1] - 32.0, $labels['across']->y);
        $this->assertLessThan(($blocks['a'][1] + $blocks['a'][3]) / 2.0, $labels['across']->y);
        // On the slanted one, between its blocks too, not at its start.
        $this->assertGreaterThan($blocks['a'][2], $labels['slant']->x);
        $this->assertLessThan($blocks['c'][0] + 0.01, $labels['slant']->x);
        $this->assertGreaterThan($blocks['a'][3], $labels['slant']->y);
        $this->assertLessThan($blocks['c'][1] + 16.0, $labels['slant']->y);
    }

    public function testALinkMayEndAtAGroup(): void
    {
        $scene = self::scene("block-beta\n    block:g\n        a\n    end\n    c\n    g --> c\n");
        $frame = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && LineStyle::Dashed === $node->style->lineStyle))[0];
        $line = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof LineNode))[0];
        $blocks = self::blocks($scene);

        $this->assertSame(['a', 'c'], array_keys($blocks));
        $this->assertEqualsWithDelta($frame->x + $frame->width, $line->x1, 0.01);
        // The shaft stops at the base of the head.
        $this->assertEqualsWithDelta($blocks['c'][0] - 1.15 * Theme::default()->spacingUnit, $line->x2, 0.01);
    }

    public function testALinkOverTheRowKeepsClearOfTheTitle(): void
    {
        $scene = self::scene("---\ntitle: One row\n---\nblock-beta\n    a b c d\n    a --> d\n");
        $title = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'One row' === $node->text))[0];
        $path = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode && !str_contains($node->data, 'Z')))[0];
        preg_match_all('/(-?\d+(?:\.\d+)?) (-?\d+(?:\.\d+)?)/', $path->data, $matches, \PREG_SET_ORDER);

        foreach ($matches as $match) {
            $this->assertGreaterThan($title->y + 2.0 * Theme::default()->spacingUnit, (float) $match[2]);
        }
    }

    private static function scene(string $source): Scene
    {
        $diagram = Diagram::fromMermaid($source)->getModel();
        self::assertInstanceOf(BlockDiagram::class, $diagram);

        return (new BlockLayoutEngine())->layout($diagram, Theme::default());
    }

    public function testTwoLinksRoundTheRowTakeDifferentGaps(): void
    {
        $scene = self::scene("block-beta\n    a b c d\n    a --> c\n    b --> d\n");
        $blocks = self::blocks($scene);
        $sides = [];
        foreach ($scene->nodes as $node) {
            if ($node instanceof PathNode && !str_contains($node->data, 'Z')) {
                preg_match_all('/(-?\d+(?:\.\d+)?) (-?\d+(?:\.\d+)?)/', $node->data, $matches, \PREG_SET_ORDER);
                $sides[] = (float) $matches[1][2] < $blocks['a'][1] ? 'above' : 'below';
            }
        }

        $this->assertSame(['above', 'below'], $sides);
    }

    public function testATallBlockIsLeftByTheShortestWayRound(): void
    {
        // Going out left and back would cross the block itself: the link goes over or under it.
        $scene = self::scene("block-beta\n    a[\"one<br>two<br>three<br>four<br>five\"] b c\n    a --> c\n    block:g\n        h\n    end\n    h -- \"in\" --> g\n");
        $blocks = self::blocks($scene);
        $path = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode && !str_contains($node->data, 'Z')))[0];
        preg_match_all('/(-?\d+(?:\.\d+)?) (-?\d+(?:\.\d+)?)/', $path->data, $matches, \PREG_SET_ORDER);

        foreach ($matches as $match) {
            $this->assertGreaterThan($blocks['one'][0], (float) $match[1]);
        }
    }
}
