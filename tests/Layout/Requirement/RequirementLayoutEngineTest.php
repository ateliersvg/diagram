<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Requirement;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Layout\Requirement\RequirementLayoutEngine;
use Atelier\Diagram\Model\LineStyle;
use Atelier\Diagram\Renderer\Svg\SvgRenderer;
use Atelier\Diagram\Requirement\RequirementDiagram;
use Atelier\Diagram\Requirement\RequirementDiagramBuilder;
use Atelier\Diagram\Requirement\RequirementNode;
use Atelier\Diagram\Requirement\RequirementNodeKind;
use Atelier\Diagram\Requirement\RequirementRelationship;
use Atelier\Diagram\Requirement\RequirementRelationshipKind;
use Atelier\Diagram\Scene\CircleNode;
use Atelier\Diagram\Scene\LineNode;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Tests\Layout\Support\SceneGeometry;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Geometry\Rect;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RequirementLayoutEngine::class)]
#[CoversClass(RequirementDiagram::class)]
#[CoversClass(RequirementDiagramBuilder::class)]
#[CoversClass(RequirementNode::class)]
#[CoversClass(RequirementNodeKind::class)]
#[CoversClass(RequirementRelationship::class)]
#[CoversClass(RequirementRelationshipKind::class)]
final class RequirementLayoutEngineTest extends TestCase
{
    use SceneGeometry;

    public function testRelationshipsAreDirectedApartAndClearOfTheBoxesAsMermaidDrawsThem(): void
    {
        // The review's req1: no arrowheads, verifies and satisfies on one
        // trunk, contains through test_req2 with its label on the fields.
        $diagram = (new RequirementDiagramBuilder())
            ->requirement('test_req', ['id' => '1', 'text' => 'the test text.', 'risk' => 'high'])
            ->requirement('test_req2', ['id' => '1.1', 'text' => 'the second test text that is considerably longer than the first one and must wrap.'])
            ->requirement('test_req3', ['id' => '1.2', 'text' => 'the third test text.'])
            ->element('test_entity', ['type' => 'simulation'])
            ->element('test_entity2', ['type' => 'word doc'])
            ->relationship('test_entity', 'satisfies', 'test_req2')
            ->relationship('test_req', 'traces', 'test_req2')
            ->relationship('test_req', 'contains', 'test_req3')
            ->relationship('test_req2', 'derives', 'test_req3')
            ->relationship('test_entity2', 'verifies', 'test_req')
            ->build();
        $theme = Theme::default();
        $scene = (new RequirementLayoutEngine())->layout($diagram, $theme);

        $boxes = array_map(static fn (string $id): Rect => self::boxOf($scene, $id), ['test_req', 'test_req2', 'test_req3', 'test_entity', 'test_entity2']);
        // An open arrowhead is a short solid path of three points.
        $short = static function (PathNode $path) use ($theme): bool {
            $points = self::pathPoints($path);

            return LineStyle::Solid === $path->style->lineStyle && 3 === \count($points) && hypot($points[1][0] - $points[0][0], $points[1][1] - $points[0][1]) < 2.0 * $theme->spacingUnit;
        };
        $edges = array_values(array_filter(self::paths($scene->nodes, $theme->edgeColor), static fn (PathNode $path): bool => !$short($path)));
        $heads = array_values(array_filter(self::paths($scene->nodes, $theme->edgeColor), $short));
        // Five lines; the three a label sits on stop at it.
        $this->assertCount(8, $edges);
        self::assertPathsClearOf($edges, $boxes);
        self::assertNoSharedStretch($edges);
        foreach (['satisfies', 'traces', 'contains', 'derives', 'verifies'] as $kind) {
            self::assertClearOf(self::boxOf($scene, '<<'.$kind.'>>'), $boxes);
        }

        // Every kind but contains is dashed and ends in an open arrowhead on its target.
        $dashed = array_filter($edges, static fn (PathNode $edge): bool => LineStyle::Dashed === $edge->style->lineStyle);
        $this->assertCount(7, $dashed);
        $this->assertCount(4, $heads);

        // A containment starts from a circled cross on the container.
        $circles = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof CircleNode));
        $this->assertCount(1, $circles);
        $container = $boxes[0];
        $this->assertEqualsWithDelta($container->y + $container->height + $circles[0]->r, $circles[0]->cy, 0.01);
    }

    public function testHeaderTextOnAccentBandFollowsTheme(): void
    {
        $theme = Theme::dark();
        $diagram = (new RequirementDiagramBuilder())
            ->requirement('checkout', [
                'id' => 'REQ-1',
                'text' => 'Customer can checkout',
            ])
            ->element('cart', ['type' => 'component'])
            ->relationship('cart', 'satisfies', 'checkout')
            ->build();

        $scene = (new RequirementLayoutEngine())->layout($diagram, $theme);

        $texts = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode));
        $this->assertEmpty(array_filter($texts, static fn (TextNode $node): bool => '#ffffff' === $node->style->fill));
        $this->assertNotEmpty(array_filter($texts, static fn (TextNode $node): bool => $theme->backgroundColor === $node->style->fill));
    }

    public function testRendersRequirementDiagramToSvg(): void
    {
        $diagram = (new RequirementDiagramBuilder())
            ->requirement('checkout', ['id' => 'REQ-1', 'risk' => 'medium'])
            ->element('cart', ['type' => 'component'])
            ->relationship('cart', 'satisfies', 'checkout')
            ->build();

        $svg = (new SvgRenderer())->render((new RequirementLayoutEngine())->layout($diagram, Theme::default()));

        $this->assertStringContainsString('checkout', $svg);
        $this->assertStringContainsString('REQ-1', $svg);
        $this->assertStringContainsString('cart', $svg);
        $this->assertStringContainsString('satisfies', $svg);
    }

    public function testRequirementOnlyDiagramDrawsEveryNodeWithoutGroupLabels(): void
    {
        $diagram = (new RequirementDiagramBuilder())
            ->requirement('login', ['id' => 'REQ-1'])
            ->requirement('logout', ['id' => 'REQ-2'])
            ->build();

        $scene = (new RequirementLayoutEngine())->layout($diagram, Theme::default());

        $this->assertNotEmpty(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'login' === $node->text));
        $this->assertNotEmpty(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'logout' === $node->text));
        // Mermaid lays requirements and elements out as one graph, unlabelled.
        $this->assertEmpty(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'requirements' === $node->text));
    }

    public function testAlignedSingleNodesProduceStraightRelationshipLine(): void
    {
        $diagram = (new RequirementDiagramBuilder())
            ->requirement('checkout', ['id' => 'REQ-1'])
            ->element('cart', ['type' => 'component'])
            ->relationship('cart', 'satisfies', 'checkout')
            ->build();

        $scene = (new RequirementLayoutEngine())->layout($diagram, Theme::default());

        $this->assertNotEmpty(array_filter($scene->nodes, static fn ($node): bool => $node instanceof LineNode));
    }

    public function testNodesWithoutFieldsRenderTheirKind(): void
    {
        $diagram = (new RequirementDiagramBuilder())
            ->requirement('checkout')
            ->element('cart')
            ->relationship('cart', 'satisfies', 'checkout')
            ->build();

        $scene = (new RequirementLayoutEngine())->layout($diagram, Theme::default());

        $this->assertNotEmpty(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'requirement' === $node->text));
        $this->assertNotEmpty(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'element' === $node->text));
    }

    public function testLongFieldNameReservesSpaceBeforeItsValue(): void
    {
        $diagram = (new RequirementDiagramBuilder())
            ->requirement('checkout', ['verifymethod' => 'inspection'])
            ->build();

        $scene = (new RequirementLayoutEngine())->layout($diagram, Theme::default());
        $texts = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode));
        $name = array_values(array_filter($texts, static fn (TextNode $node): bool => 'verifymethod:' === $node->text))[0];
        $value = array_values(array_filter($texts, static fn (TextNode $node): bool => 'inspection' === $node->text))[0];

        // The value clears the name by the column gap, and no more than a
        // tenth of the name besides.
        $theme = Theme::default();
        $width = self::textFrame($scene, 'verifymethod:')->width;
        $this->assertGreaterThanOrEqual($width + 1.5 * $theme->spacingUnit, $value->x - $name->x);
        $this->assertLessThanOrEqual(1.1 * $width + 1.5 * $theme->spacingUnit + 0.01, $value->x - $name->x);
    }

    /**
     * Mermaid draws a requirement diagram's frontmatter title above it: so
     * does this package, and writes it back.
     */
    public function testAFrontmatterTitleIsDrawnAboveTheNodesAndWrittenBack(): void
    {
        $source = "---\ntitle: Checkout requirements and their many elements\n---\nrequirementDiagram\n    element cart {\n    }\n";
        $diagram = Diagram::fromMermaid($source);
        $model = $diagram->getModel();
        $this->assertInstanceOf(RequirementDiagram::class, $model);
        $this->assertSame('Checkout requirements and their many elements', $model->title?->text);
        $this->assertSame($source, $diagram->toMermaid());

        $scene = (new RequirementLayoutEngine())->layout($model, Theme::default());
        $title = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'Checkout requirements and their many elements' === $node->text))[0] ?? null;
        $this->assertInstanceOf(TextNode::class, $title);
        $this->assertSame($scene->width / 2.0, $title->x);
        $this->assertSame('Checkout requirements and their many elements', $scene->title);
        $cart = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'cart' === $node->text))[0];
        $this->assertGreaterThan($title->y + 20.0, $cart->y);
        $this->assertEquals((new RequirementDiagramBuilder())->element('cart')->title('Checkout requirements and their many elements')->build(), $model);
    }
}
