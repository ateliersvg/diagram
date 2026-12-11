<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Mindmap;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Layout\Mindmap\MindmapLayoutEngine;
use Atelier\Diagram\Mindmap\MindmapDiagram;
use Atelier\Diagram\Mindmap\MindmapDiagramBuilder;
use Atelier\Diagram\Renderer\Svg\SvgRenderer;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Theme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MindmapLayoutEngine::class)]
#[CoversClass(MindmapDiagram::class)]
#[CoversClass(MindmapDiagramBuilder::class)]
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
}
