<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Mindmap;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Layout\Mindmap\MindmapLayoutEngine;
use Atelier\Diagram\Mindmap\MindmapDiagram;
use Atelier\Diagram\Mindmap\MindmapDiagramBuilder;
use Atelier\Diagram\Mindmap\MindmapNode;
use Atelier\Diagram\Mindmap\MindmapShape;
use Atelier\Diagram\Renderer\Svg\SvgRenderer;
use Atelier\Diagram\Scene\CircleNode;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Contrast;
use Atelier\Diagram\Theme\Theme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MindmapLayoutEngine::class)]
#[CoversClass(MindmapDiagram::class)]
#[CoversClass(MindmapDiagramBuilder::class)]
#[CoversClass(MindmapNode::class)]
#[CoversClass(MindmapShape::class)]
final class MindmapLayoutEngineTest extends TestCase
{
    public function testRootLabelTextOnAccentFillFollowsTheme(): void
    {
        $theme = Theme::dark();
        $diagram = (new MindmapDiagramBuilder())
            ->root('Atelier', 'root')
            ->child('root', 'Layout')
            ->build();

        $scene = (new MindmapLayoutEngine())->layout($diagram, $theme);

        $texts = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode));
        $this->assertEmpty(array_filter($texts, static fn (TextNode $node): bool => '#ffffff' === $node->style->fill));
        $roots = array_values(array_filter($texts, static fn (TextNode $node): bool => 'Atelier' === $node->text));
        $this->assertNotEmpty($roots);
        $this->assertSame($theme->backgroundColor, $roots[0]->style->fill);
    }

    public function testRendersMindmapToSvg(): void
    {
        $diagram = (new MindmapDiagramBuilder())
            ->root('Atelier', 'root')
            ->child('root', 'Layout', 'layout')
            ->child('layout', 'Grid')
            ->child('layout', 'Stack')
            ->child('root', 'Diagram', 'diagram')
            ->child('diagram', 'Sequence')
            ->build();

        $svg = (new SvgRenderer())->render((new MindmapLayoutEngine())->layout($diagram, Theme::default()));

        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('Atelier', $svg);
        $this->assertStringContainsString('Sequence', $svg);
        $this->assertStringContainsString('<path', $svg);
    }

    public function testLabelsBreakAtNewlinesAndWrapAt200Pixels(): void
    {
        $diagram = Diagram::fromMermaid("mindmap\n  root((Root))\n    On effectiveness<br/>and features\n    On Automatic creation of mind maps from text, a very long label that keeps going\n    c((Mermaid<br>diagrams))\n    h{{Pen<br>paper}}")->getModel();
        $this->assertInstanceOf(MindmapDiagram::class, $diagram);
        $theme = Theme::default();
        $scene = (new MindmapLayoutEngine())->layout($diagram, $theme);
        $texts = array_values(array_map(static fn (TextNode $node): string => $node->text, array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode)));

        $this->assertContains('On effectiveness', $texts);
        $this->assertContains('and features', $texts);
        $this->assertContains('Mermaid', $texts);
        $this->assertContains('Pen', $texts);
        $this->assertGreaterThan(7, \count($texts));

        $rects = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && $node->width < $scene->width));
        $this->assertLessThanOrEqual(25.0 * $theme->spacingUnit + 3.5 * $theme->spacingUnit, max(array_map(static fn (RectNode $rect): float => $rect->width, $rects)));
        $this->assertGreaterThan(4.0 * $theme->spacingUnit, max(array_map(static fn (RectNode $rect): float => $rect->height, $rects)));
    }

    public function testBranchesSpreadOverBothSidesOfTheRootWithBalancedHeights(): void
    {
        $source = "mindmap\n  root((Product))\n";
        foreach (['Discovery', 'Design', 'Build', 'Launch', 'Measure', 'Iterate', 'Retire', 'Pricing', 'Legal', 'Partners'] as $branch) {
            $source .= "    {$branch}\n      {$branch} one\n";
        }
        $scene = $this->scene($source);
        $root = $this->circle($scene);

        $right = array_filter($this->boxes($scene), static fn (RectNode $box): bool => $box->x > $root->cx);
        $left = array_filter($this->boxes($scene), static fn (RectNode $box): bool => $box->x + $box->width < $root->cx);
        $this->assertCount(10, $right);
        $this->assertCount(10, $left);
        $this->assertSame(['Discovery', 'Discovery one'], \array_slice(array_keys($right), 0, 2));
        $this->assertSame(['Iterate', 'Iterate one'], \array_slice(array_keys($left), 0, 2));
        $this->assertLessThan($scene->width, $scene->height);
        $this->assertNoOverlap($this->boxes($scene));

        // The lines leaving the root fan out from its outline instead of starting at one point.
        $lines = \array_slice($this->connectors($scene), 0, 10);
        $this->assertCount(10, array_unique(array_map(static fn (array $line): string => $line[0].' '.$line[1], $lines)));
        foreach ($lines as [$sx, $sy]) {
            $this->assertEqualsWithDelta($root->r, hypot($sx - $root->cx, $sy - $root->cy), 0.01);
        }
    }

    public function testEachChildSitsOneGapBeyondItsOwnParent(): void
    {
        $theme = Theme::default();
        $scene = $this->scene("mindmap\n  Root\n    Popularisation of a long idea\n      Buzan\n    Short\n    Other\n      Leaf\n", $theme);
        $boxes = $this->boxes($scene);

        $gap = static fn (RectNode $parent, RectNode $child): float => max($child->x - $parent->x - $parent->width, $parent->x - $child->x - $child->width);
        $this->assertEqualsWithDelta(7.0 * $theme->spacingUnit, $gap($boxes['Popularisation of a long idea'], $boxes['Buzan']), 0.01);
        $this->assertEqualsWithDelta(7.0 * $theme->spacingUnit, $gap($boxes['Other'], $boxes['Leaf']), 0.01);
        $this->assertEqualsWithDelta(7.0 * $theme->spacingUnit, $gap($boxes['Root'], $boxes['Short']), 0.01);

        // Every line spans that gap, plus the rounding of a corner at most.
        foreach ($this->connectors($scene) as [$sx, , $tx]) {
            $this->assertGreaterThanOrEqual(7.0 * $theme->spacingUnit - 0.01, abs($tx - $sx));
            $this->assertLessThanOrEqual(8.5 * $theme->spacingUnit, abs($tx - $sx));
        }
    }

    public function testEachTopLevelBranchHasAColourOfItsOwn(): void
    {
        $theme = Theme::default();
        $scene = $this->scene("mindmap\n  Root\n    A\n      A1\n    B\n      B1\n", $theme);
        $boxes = $this->boxes($scene);

        $this->assertSame($theme->accentColors[0], $boxes['Root']->style->fill);
        $this->assertSame($theme->accentColors[1], $boxes['A']->style->stroke);
        $this->assertSame($theme->accentColors[1], $boxes['A1']->style->stroke);
        $this->assertSame($theme->accentColors[2], $boxes['B']->style->stroke);
        $this->assertSame(Contrast::over($theme->accentColors[2], 0.15, $theme->backgroundColor), $boxes['B1']->style->fill);
        $lineColours = array_map(static fn (PathNode $path): ?string => $path->style->stroke, array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode)));
        $this->assertSame([$theme->accentColors[1], $theme->accentColors[2], $theme->accentColors[1], $theme->accentColors[2]], $lineColours);

        $mono = $this->boxes($this->scene("mindmap\n  Root\n    A\n    B\n", $theme->withAccentColors(['#334155'])));
        $this->assertSame('#334155', $mono['B']->style->stroke);
    }

    public function testElevenBranchesTakeElevenColoursAsMermaidsSections(): void
    {
        $source = "mindmap\n  Root\n";
        foreach (range(1, 12) as $n) {
            $source .= "    B{$n}\n";
        }
        $boxes = $this->boxes($this->scene($source, Theme::default()));
        $strokes = array_map(static fn (int $n): ?string => $boxes['B'.$n]->style->stroke, range(1, 12));

        $this->assertCount(11, array_unique(\array_slice($strokes, 0, 11)));
        $this->assertNotContains($boxes['Root']->style->fill, \array_slice($strokes, 0, 11));
        // The twelfth starts the round again, as Mermaid's section 0.
        $this->assertSame($strokes[0], $strokes[11]);
    }

    public function testColourByDepthGivesEachLevelOneColourAcrossTheBranches(): void
    {
        $theme = Theme::default();
        $boxes = $this->boxes($this->scene("---\nconfig:\n  mindmap:\n    colorBy: depth\n---\nmindmap\n  Root\n    A\n      A1\n        A2\n    B\n      B1\n", $theme));

        $this->assertSame($boxes['A']->style->stroke, $boxes['B']->style->stroke);
        $this->assertSame($boxes['A1']->style->stroke, $boxes['B1']->style->stroke);
        $this->assertNotSame($boxes['A']->style->stroke, $boxes['A1']->style->stroke);
        $this->assertNotSame($boxes['A1']->style->stroke, $boxes['A2']->style->stroke);
        $this->assertSame($theme->accentColors[1], $boxes['A']->style->stroke);
        $this->assertSame($theme->accentColors[2], $boxes['B1']->style->stroke);
    }

    public function testTheCanvasHugsTheContentWithEvenMargins(): void
    {
        $theme = Theme::default();
        foreach (["mindmap\n  Solo\n", "mindmap\n  A\n    B\n      C\n        D\n          E\n"] as $source) {
            $scene = $this->scene($source, $theme);
            $boxes = $this->boxes($scene);
            $left = min(array_map(static fn (RectNode $box): float => $box->x, $boxes));
            $right = max(array_map(static fn (RectNode $box): float => $box->x + $box->width, $boxes));
            $top = min(array_map(static fn (RectNode $box): float => $box->y, $boxes));
            $bottom = max(array_map(static fn (RectNode $box): float => $box->y + $box->height, $boxes));

            $this->assertEqualsWithDelta([4.0 * $theme->spacingUnit, 4.0 * $theme->spacingUnit], [$left, $top], 0.01);
            $this->assertEqualsWithDelta([$scene->width - $right, $scene->height - $bottom], [$left, $top], 0.01);
        }
    }

    public function testBangAndCloudAreDrawnAroundTheirLabelAndReachedByTheirLine(): void
    {
        $theme = Theme::default();
        $scene = $this->scene("mindmap\n  Root\n    a))A bang that is long((\n    b)Cloud(\n    c{{Hexagon}}\n    d(Rounded)\n    e[Square]\n    f((Circle))\n", $theme);
        $paths = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode && !str_contains($node->data, 'C ')));

        $this->assertCount(3, $paths);
        $this->assertSame(12, substr_count($paths[0]->data, 'A'));
        $this->assertGreaterThanOrEqual(6, substr_count($paths[1]->data, 'A'));
        foreach ([$paths[0], $paths[1]] as $path) {
            $this->assertSame(Contrast::over($path->style->stroke ?? '', 0.15, $theme->backgroundColor), $path->style->fill);
        }

        // Each label sits inside its shape's extent, and every line ends on a shape.
        preg_match_all('/(-?[\d.]+) (-?[\d.]+)(?=A|Z)/', $paths[0]->data, $points);
        $xs = array_map('floatval', $points[1]);
        $text = $this->texts($scene)['A bang that is long'];
        $this->assertLessThan($text->x - 60.0, min($xs));
        $this->assertGreaterThan($text->x + 60.0, max($xs));
        $this->assertContains(round(min($xs), 2), array_map(static fn (array $line): float => round($line[2], 2), $this->connectors($scene)));
    }

    /**
     * @return iterable<string, array{string, callable(RectNode|null, float, float): bool}>
     */
    public static function rootShapes(): iterable
    {
        yield 'square' => ['root[Root]', static fn (?RectNode $root, float $x, float $y): bool => null !== $root && abs($x - $root->x - $root->width) < 0.01];
        yield 'rounded' => ['root(Root)', static fn (?RectNode $root, float $x, float $y): bool => null !== $root && abs(hypot($x - ($root->x + $root->width - $root->height / 2.0), $y - $root->y - $root->height / 2.0) - $root->height / 2.0) < 0.01];
        yield 'plain' => ['Root', static fn (?RectNode $root, float $x, float $y): bool => null !== $root && abs(hypot($x - ($root->x + $root->width - $root->cornerRadius), $y - $root->y - $root->cornerRadius) - $root->cornerRadius) < 0.01];
        yield 'hexagon' => ['root{{Root}}', static fn (?RectNode $root, float $x, float $y): bool => null === $root];
        yield 'bang' => ['root))Root((', static fn (?RectNode $root, float $x, float $y): bool => null === $root];
    }

    /**
     * @param callable(RectNode|null, float, float): bool $onOutline
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('rootShapes')]
    public function testLinesLeaveARootOfAnyShapeOnItsOutline(string $root, callable $onOutline): void
    {
        $scene = $this->scene("mindmap\n  {$root}\n    A\n    B\n    C\n    D\n");
        $box = $this->boxes($scene)['Root'] ?? null;
        $lines = $this->connectors($scene);

        $this->assertCount(4, array_unique(array_map(static fn (array $line): string => $line[0].' '.$line[1], $lines)));
        $this->assertTrue($onOutline($box, $lines[0][0], $lines[0][1]));
    }

    private function scene(string $source, ?Theme $theme = null): Scene
    {
        $diagram = Diagram::fromMermaid($source)->getModel();
        $this->assertInstanceOf(MindmapDiagram::class, $diagram);

        return (new MindmapLayoutEngine())->layout($diagram, $theme ?? Theme::default());
    }

    /**
     * @return array<string, TextNode>
     */
    private function texts(Scene $scene): array
    {
        $texts = [];
        foreach ($scene->nodes as $node) {
            if ($node instanceof TextNode) {
                $texts[$node->text] = $node;
            }
        }

        return $texts;
    }

    /**
     * The box of every label drawn in one, in drawing order.
     *
     * @return array<string, RectNode>
     */
    private function boxes(Scene $scene): array
    {
        $boxes = [];
        foreach ($this->texts($scene) as $label => $text) {
            foreach ($scene->nodes as $node) {
                if ($node instanceof RectNode && $node->width < $scene->width && $text->x > $node->x && $text->x < $node->x + $node->width && $text->y > $node->y && $text->y < $node->y + $node->height) {
                    $boxes[$label] = $node;
                }
            }
        }

        return $boxes;
    }

    private function circle(Scene $scene): CircleNode
    {
        $circles = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof CircleNode));
        $this->assertNotEmpty($circles);

        return $circles[0];
    }

    /**
     * Start and end of every connecting line, in drawing order.
     *
     * @return list<array{float, float, float, float}>
     */
    private function connectors(Scene $scene): array
    {
        $lines = [];
        foreach ($scene->nodes as $node) {
            if ($node instanceof PathNode && 1 === preg_match('/^M (\S+) (\S+) C \S+ \S+ \S+ \S+ (\S+) (\S+)$/', $node->data, $match)) {
                $lines[] = [(float) $match[1], (float) $match[2], (float) $match[3], (float) $match[4]];
            }
        }

        return $lines;
    }

    /**
     * @param array<string, RectNode> $boxes
     */
    private function assertNoOverlap(array $boxes): void
    {
        $boxes = array_values($boxes);
        foreach ($boxes as $i => $one) {
            foreach (\array_slice($boxes, $i + 1) as $other) {
                $this->assertFalse(
                    $one->x < $other->x + $other->width && $other->x < $one->x + $one->width && $one->y < $other->y + $other->height && $other->y < $one->y + $one->height,
                    'Two mindmap nodes overlap.',
                );
            }
        }
    }
}
