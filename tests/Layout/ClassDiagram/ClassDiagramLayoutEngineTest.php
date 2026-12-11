<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\ClassDiagram;

use Atelier\Diagram\ClassDiagram\ClassBox;
use Atelier\Diagram\ClassDiagram\ClassDiagram;
use Atelier\Diagram\ClassDiagram\ClassDiagramBuilder;
use Atelier\Diagram\ClassDiagram\ClassMember;
use Atelier\Diagram\ClassDiagram\ClassRelation;
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Layout\ClassDiagram\ClassDiagramLayoutEngine;
use Atelier\Diagram\Renderer\Svg\SvgRenderer;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Theme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ClassDiagramLayoutEngine::class)]
#[CoversClass(ClassDiagram::class)]
#[CoversClass(ClassDiagramBuilder::class)]
#[CoversClass(ClassBox::class)]
#[CoversClass(ClassMember::class)]
#[CoversClass(ClassRelation::class)]
final class ClassDiagramLayoutEngineTest extends TestCase
{
    public function testRendersClassDiagramToSvg(): void
    {
        $diagram = (new ClassDiagramBuilder())
            ->member('User', '+id int')
            ->member('Order', '+total Money')
            ->relation('User', 'Order', 'places')
            ->build();

        $svg = (new SvgRenderer())->render((new ClassDiagramLayoutEngine())->layout($diagram, Theme::default()));

        $this->assertStringContainsString('User', $svg);
        $this->assertStringContainsString('+id int', $svg);
        $this->assertStringContainsString('places', $svg);
    }

    public function testARelationWithinARowStaysOnTheCanvasBelowTheTitle(): void
    {
        $diagram = Diagram::fromMermaid("---\ntitle: Shapes\n---\nclassDiagram\n    class S\n    class M\n    class T {\n        +a\n        +b\n        +c\n        +d\n    }\n    S --> T\n    S --> M\n")->getModel();
        $this->assertInstanceOf(ClassDiagram::class, $diagram);
        $scene = (new ClassDiagramLayoutEngine())->layout($diagram, Theme::default());

        $top = min(array_map(static fn (RectNode $box): float => $box->y, array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && 4.0 === $node->cornerRadius))));
        foreach ($scene->nodes as $node) {
            if ($node instanceof PathNode) {
                preg_match_all('/(-?[0-9.]+) (-?[0-9.]+)/', $node->data, $match);
                $this->assertGreaterThanOrEqual($top, min(array_map(floatval(...), $match[2])), $node->data);
                $this->assertLessThanOrEqual($scene->height, max(array_map(floatval(...), $match[2])), $node->data);
            }
        }
        $title = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'Shapes' === $node->text))[0];
        $this->assertSame($scene->width / 2.0, $title->x);
    }
}
