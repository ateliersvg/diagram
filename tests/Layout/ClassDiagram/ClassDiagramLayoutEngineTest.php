<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\ClassDiagram;

use Atelier\Diagram\ClassDiagram\ClassBox;
use Atelier\Diagram\ClassDiagram\ClassDiagram;
use Atelier\Diagram\ClassDiagram\ClassDiagramBuilder;
use Atelier\Diagram\ClassDiagram\ClassMember;
use Atelier\Diagram\ClassDiagram\ClassRelation;
use Atelier\Diagram\ClassDiagram\ClassRelationKind;
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Layout\ClassDiagram\ClassDiagramLayoutEngine;
use Atelier\Diagram\Renderer\Svg\SvgRenderer;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Tests\Layout\Support\SceneGeometry;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Geometry\Rect;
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
    use SceneGeometry;

    public function testASelfAssociationLoopsOutsideItsClassWithItsLabelAndMultiplicities(): void
    {
        // Before, `Node --> Node : next` ran straight through the class and
        // its label covered the class name.
        $diagram = (new ClassDiagramBuilder())
            ->relation('Node', 'Node', 'next', fromCardinality: '1', toCardinality: '0..1')
            ->relation('List', 'Node', 'head')
            ->build();
        $theme = Theme::default();
        $scene = (new ClassDiagramLayoutEngine())->layout($diagram, $theme);

        $node = self::boxOf($scene, 'Node');
        $list = self::boxOf($scene, 'List');
        $edges = self::paths($scene->nodes, $theme->edgeColor);
        $this->assertCount(2, $edges);
        self::assertPathsClearOf($edges, [$node, $list]);
        $loop = self::pathPoints($edges[0]);
        $this->assertEqualsWithDelta($node->x + $node->width, $loop[0][0], 0.01);
        $this->assertGreaterThan($node->x + $node->width + 8.0, max(array_column($loop, 0)));
        foreach (['next', '1', '0..1'] as $text) {
            self::assertClearOf(self::textFrame($scene, $text), [$node, $list]);
        }
        $this->assertGreaterThan($node->x + $node->width, self::textFrame($scene, 'next')->x);
    }

    public function testParallelRelationsNeverShareAStretch(): void
    {
        // The review's cls3: Bike --|> Vehicle and Truck *-- Wheel shared
        // a point and collinear segments, so they read as one line.
        $diagram = (new ClassDiagramBuilder())
            ->relation('Vehicle', 'Car', kind: ClassRelationKind::Inheritance)
            ->relation('Vehicle', 'Truck', kind: ClassRelationKind::Inheritance)
            ->relation('Vehicle', 'Bike', kind: ClassRelationKind::Inheritance)
            ->relation('Car', 'Engine', kind: ClassRelationKind::Aggregation, toCardinality: '1')
            ->relation('Car', 'Wheel', kind: ClassRelationKind::Composition, toCardinality: '4')
            ->relation('Truck', 'Wheel', kind: ClassRelationKind::Composition, toCardinality: '6..18')
            ->relation('Car', 'ElectricCar', kind: ClassRelationKind::Inheritance)
            ->relation('Garage', 'Vehicle', 'stores', ClassRelationKind::Aggregation, '1', '*')
            ->build();
        $theme = Theme::default();
        $scene = (new ClassDiagramLayoutEngine())->layout($diagram, $theme);

        $edges = self::paths($scene->nodes, $theme->edgeColor);
        $this->assertCount(8, $edges);
        self::assertNoSharedStretch($edges);
        self::assertPathsClearOf($edges, array_map(static fn (string $class): Rect => self::boxOf($scene, $class), ['Vehicle', 'Car', 'Truck', 'Bike', 'Engine', 'Wheel', 'ElectricCar', 'Garage']));
    }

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
