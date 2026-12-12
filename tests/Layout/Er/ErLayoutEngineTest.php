<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Er;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Er\ErAttribute;
use Atelier\Diagram\Er\ErCardinality;
use Atelier\Diagram\Er\ErDiagram;
use Atelier\Diagram\Er\ErDiagramBuilder;
use Atelier\Diagram\Er\ErEntity;
use Atelier\Diagram\Er\ErRelationship;
use Atelier\Diagram\Layout\Er\ErLayoutEngine;
use Atelier\Diagram\Model\LineStyle;
use Atelier\Diagram\Renderer\Svg\SvgRenderer;
use Atelier\Diagram\Scene\CircleNode;
use Atelier\Diagram\Scene\LineNode;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Tests\Layout\Support\SceneGeometry;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Geometry\Rect;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ErLayoutEngine::class)]
#[CoversClass(ErDiagram::class)]
#[CoversClass(ErDiagramBuilder::class)]
#[CoversClass(ErEntity::class)]
#[CoversClass(ErAttribute::class)]
#[CoversClass(ErRelationship::class)]
#[CoversClass(ErCardinality::class)]
final class ErLayoutEngineTest extends TestCase
{
    use SceneGeometry;

    public function testRelationshipsGoAroundEntitiesAndASelfRelationshipLoopsClearOfTheName(): void
    {
        // The review's er3: EMPLOYEE's name was hidden by its own
        // relationship, and edges ran through DEPARTMENT and DELIVERABLE.
        $diagram = (new ErDiagramBuilder())
            ->relationship('EMPLOYEE', '||', 'EMPLOYEE', 'o{', 'manages')
            ->relationship('EMPLOYEE', '}o', 'DEPARTMENT', '||', 'works in')
            ->relationship('DEPARTMENT', '||', 'PROJECT', '|{', 'runs')
            ->relationship('PROJECT', '}o', 'EMPLOYEE', 'o{', 'staffs')
            ->relationship('PROJECT', '||', 'MILESTONE', 'o{', 'has')
            ->relationship('MILESTONE', '||', 'DELIVERABLE', 'o{', 'produces')
            ->relationship('CONTRACT', '}|', 'PROJECT', '||', 'funds')
            ->build();
        $theme = Theme::default();
        $scene = (new ErLayoutEngine())->layout($diagram, $theme);

        $boxes = array_map(static fn (string $entity): Rect => self::boxOf($scene, $entity), ['EMPLOYEE', 'DEPARTMENT', 'PROJECT', 'MILESTONE', 'DELIVERABLE', 'CONTRACT']);
        // Bars are strokes of several pieces and a crow's foot is curved;
        // an edge is one straight-cornered stroke.
        $paths = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode && $theme->edgeColor === $node->style->stroke && null === $node->style->fill));
        $edges = array_values(array_filter($paths, static fn (PathNode $path): bool => 1 === substr_count($path->data, 'M ') && !str_contains($path->data, 'Q')));
        $this->assertCount(7, $edges);
        self::assertPathsClearOf($edges, $boxes);
        self::assertNoSharedStretch($edges);
        foreach (['manages', 'works in', 'runs', 'staffs', 'has', 'produces', 'funds'] as $label) {
            self::assertClearOf(self::boxOf($scene, $label), $boxes);
        }
        // The loop leaves and enters EMPLOYEE's far side.
        $loop = self::pathPoints($edges[0]);
        $this->assertEqualsWithDelta($boxes[0]->x + $boxes[0]->width, $loop[0][0], 0.01);
        $this->assertEqualsWithDelta($boxes[0]->x + $boxes[0]->width, $loop[3][0], 0.01);
    }

    /**
     * @return iterable<string, array{string, list<float>, ?float, bool}>
     */
    public static function markers(): iterable
    {
        // Mermaid's markers in px out from the entity: bars, the circle's
        // centre, and whether a crow's foot spreads at the border.
        yield 'exactly one' => ['||', [9.0, 15.0], null, false];
        yield 'zero or one' => ['|o', [9.0], 21.0, false];
        yield 'one or more' => ['|{', [24.0], null, true];
        yield 'zero or more' => ['o{', [], 30.0, true];
    }

    /**
     * @param list<float> $bars
     */
    #[DataProvider('markers')]
    public function testACardinalityIsDrawnAsMermaidsCrowsFootMarker(string $token, array $bars, ?float $circle, bool $foot): void
    {
        $theme = Theme::default();
        $px = $theme->spacingUnit / 8.0;
        $scene = (new ErLayoutEngine())->layout((new ErDiagramBuilder())->relationship('A', '||', 'B', $token)->build(), $theme);
        $b = self::boxOf($scene, 'B');
        $paths = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode && $theme->edgeColor === $node->style->stroke && null === $node->style->fill));
        $edge = self::pathPoints($paths[0]);
        [$x, $border] = $edge[\count($edge) - 1];
        $this->assertEqualsWithDelta($b->y, $border, 0.01);

        // The marker at B's end, above its top border.
        $marker = self::pathPoints($paths[2]);
        $across = [];
        foreach ($marker as [$mx, $my]) {
            $across[(string) round(($border - $my) / $px, 2)][] = round(($mx - $x) / $px, 2);
        }
        foreach ($bars as $at) {
            $this->assertSame([-9.0, 9.0], $across[(string) $at] ?? null, "a bar {$at} px out");
        }
        if ($foot) {
            // Mermaid's lens, the half outside the border: two curves from
            // 9 px either side of the line, bowing out to 9 px across at
            // 9 px out, meeting on the line 18 px out.
            preg_match_all('/(-?[\d.]+) (-?[\d.]+)/', $paths[2]->data, $numbers, \PREG_SET_ORDER);
            $points = array_map(static fn (array $match): array => [round(((float) $match[1] - $x) / $px, 2) + 0.0, round(($border - (float) $match[2]) / $px, 2) + 0.0], $numbers);
            $this->assertStringStartsWith('M ', $paths[2]->data);
            $this->assertSame(2, substr_count($paths[2]->data, 'Q'));
            $this->assertEquals([[-9.0, 0.0], [-9.0, 9.0], [0.0, 18.0], [9.0, 9.0], [9.0, 0.0]], \array_slice($points, 0, 5));
        }
        $circles = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof CircleNode));
        if (null === $circle) {
            $this->assertSame([], $circles);
        } else {
            $this->assertCount(1, $circles);
            $this->assertEqualsWithDelta($border - $circle * $px, $circles[0]->cy, 0.01);
            $this->assertEqualsWithDelta(6.0 * $px, $circles[0]->r, 0.01);
            $this->assertSame($theme->backgroundColor, $circles[0]->style->fill);
        }
    }

    public function testEdgesLeaveAnEntityFarEnoughApartAndStraightForTheirMarkers(): void
    {
        $theme = Theme::default();
        $su = $theme->spacingUnit;
        $scene = (new ErLayoutEngine())->layout((new ErDiagramBuilder())->relationship('ORDER', '||', 'LINE', 'o{', 'has')->relationship('ORDER', '||', 'PAYMENT', 'o{', 'paid by')->relationship('ORDER', '||', 'SHIPMENT', 'o{', 'sent as')->build(), $theme);
        $edges = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode && $theme->edgeColor === $node->style->stroke && 1 === substr_count($node->data, 'M ') && !str_contains($node->data, 'Q')));
        $this->assertCount(3, $edges);

        // Ports 4.5 spacing units apart, two of Mermaid's 18 px markers.
        $starts = array_map(static fn (PathNode $edge): float => self::pathPoints($edge)[0][0], $edges);
        sort($starts);
        $this->assertEqualsWithDelta(4.5 * $su, $starts[1] - $starts[0], 0.01);
        $this->assertEqualsWithDelta(4.5 * $su, $starts[2] - $starts[1], 0.01);
        // Each end runs straight for 40 px, past the widest marker, a
        // crow's foot and its circle 36 px out, before it may bend.
        foreach ($edges as $edge) {
            $points = self::pathPoints($edge);
            $last = \count($points) - 1;
            $this->assertGreaterThanOrEqual(40.0 * $su / 8.0 - 0.01, abs($points[1][1] - $points[0][1]));
            $this->assertGreaterThanOrEqual(40.0 * $su / 8.0 - 0.01, abs($points[$last][1] - $points[$last - 1][1]));
        }
    }

    public function testAnEntityHasAHeaderThenRowsThatAlternateAsInMermaid(): void
    {
        $theme = Theme::default();
        $scene = (new ErLayoutEngine())->layout((new ErDiagramBuilder())->attribute('A', 'int', 'one')->attribute('A', 'int', 'two')->attribute('A', 'int', 'three')->build(), $theme);

        $rects = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode));
        [$body, $header, $even, $outline] = $rects;
        $this->assertSame($theme->backgroundColor, $body->style->fill);
        $this->assertSame($theme->accentColors[0], $header->style->fill);
        // Only the second row is shaded, between the first and the third.
        $this->assertSame($theme->nodeFillColor, $even->style->fill);
        $this->assertCount(4, $rects);
        $this->assertNull($outline->style->fill);
        $two = self::textFrame($scene, 'two');
        $this->assertGreaterThan($even->y, $two->y + $two->height / 2.0);
        $this->assertLessThan($even->y + $even->height, $two->y + $two->height / 2.0);
        $this->assertGreaterThanOrEqual($even->y + $even->height, self::textFrame($scene, 'three')->y);
    }

    public function testEntityTitleTextOnAccentHeaderFollowsTheme(): void
    {
        $theme = Theme::dark();
        $diagram = (new ErDiagramBuilder())
            ->attribute('CUSTOMER', 'int', 'id')
            ->build();

        $scene = (new ErLayoutEngine())->layout($diagram, $theme);

        $texts = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode));
        $this->assertEmpty(array_filter($texts, static fn (TextNode $node): bool => '#ffffff' === $node->style->fill));
        $titles = array_values(array_filter($texts, static fn (TextNode $node): bool => 'CUSTOMER' === $node->text));
        $this->assertNotEmpty($titles);
        $this->assertSame($theme->backgroundColor, $titles[0]->style->fill);
    }

    public function testRendersErDiagramToSvg(): void
    {
        $diagram = (new ErDiagramBuilder())
            ->attribute('CUSTOMER', 'string', 'email')
            ->attribute('ORDER', 'decimal', 'total')
            ->relationship('CUSTOMER', '||', 'ORDER', 'o{', 'places')
            ->build();

        $svg = (new SvgRenderer())->render((new ErLayoutEngine())->layout($diagram, Theme::default()));

        $this->assertStringContainsString('CUSTOMER', $svg);
        $this->assertStringContainsString('email', $svg);
        $this->assertStringContainsString('ORDER', $svg);
        $this->assertStringContainsString('places', $svg);
        $this->assertStringNotContainsString('o{', $svg);
    }

    public function testRendersVerticalRelationshipConnections(): void
    {
        $diagram = (new ErDiagramBuilder())
            ->attribute('CUSTOMER', 'string', 'email')
            ->attribute('ORDER', 'decimal', 'total')
            ->attribute('PAYMENT', 'string', 'reference')
            ->relationship('CUSTOMER', '||', 'PAYMENT', 'o{', 'pays')
            ->build();

        $svg = (new SvgRenderer())->render((new ErLayoutEngine())->layout($diagram, Theme::default()));

        $this->assertStringContainsString('PAYMENT', $svg);
        $this->assertStringContainsString('pays', $svg);
    }

    public function testAttributesAreAMermaidTableOfTypeNameKeysAndComment(): void
    {
        $scene = (new ErLayoutEngine())->layout((new ErDiagramBuilder())
            ->attribute('SHIPMENT', 'string', 'trackingNumber', ['PK'], 'from the carrier')
            ->attribute('SHIPMENT', 'datetime', 'at', ['FK'])
            ->build(), Theme::default());

        $type = [self::textFrame($scene, 'string'), self::textFrame($scene, 'datetime')];
        $name = [self::textFrame($scene, 'trackingNumber'), self::textFrame($scene, 'at')];
        $keys = [self::textFrame($scene, 'PK'), self::textFrame($scene, 'FK')];
        $comment = self::textFrame($scene, 'from the carrier');
        $box = self::boxOf($scene, 'SHIPMENT');
        // Every column starts at one x, after the widest cell of the one before.
        foreach ([$type, $name, $keys] as [$first, $second]) {
            $this->assertEqualsWithDelta($first->x, $second->x, 0.01);
        }
        $this->assertGreaterThan(max($type[0]->right(), $type[1]->right()), $name[0]->x);
        $this->assertGreaterThan(max($name[0]->right(), $name[1]->right()), $keys[0]->x);
        $this->assertGreaterThan($keys[0]->right(), $comment->x);
        $this->assertLessThan($box->right(), $comment->right());
    }

    public function testAnEntityWithoutAttributesIsItsHeaderAlone(): void
    {
        $theme = Theme::default();
        $scene = (new ErLayoutEngine())->layout((new ErDiagramBuilder())->relationship('A', '||', 'B', '||')->build(), $theme);

        $box = self::boxOf($scene, 'A');
        $this->assertEqualsWithDelta(3.25 * $theme->spacingUnit, $box->height, 0.01);
        $this->assertSame([], array_filter($scene->nodes, static fn ($node): bool => $node instanceof LineNode));
    }

    /**
     * @return iterable<string, array{0: int, 1: bool}>
     */
    public static function selfRelationships(): iterable
    {
        yield 'one, header alone' => [1, false];
        yield 'two, header alone' => [2, false];
        yield 'one, with attributes' => [1, true];
        yield 'two, with attributes' => [2, true];
    }

    #[DataProvider('selfRelationships')]
    public function testTheMarkersAtTheEndsOfSelfRelationshipsStayApart(int $count, bool $attributes): void
    {
        $theme = Theme::default();
        $px = $theme->spacingUnit / 8.0;
        $builder = new ErDiagramBuilder();
        if ($attributes) {
            $builder->attribute('A', 'int', 'id')->attribute('A', 'string', 'name');
        }
        foreach (\array_slice([['}o', 'o{', 'parent'], ['|o', '||', 'twin']], 0, $count) as [$left, $right, $label]) {
            $builder->relationship('A', $left, 'A', $right, $label);
        }
        $scene = (new ErLayoutEngine())->layout($builder->build(), $theme);

        $box = self::boxOf($scene, 'A');
        $paths = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode && $theme->edgeColor === $node->style->stroke && null === $node->style->fill));
        $ends = [];
        // A loop is one stroke of four points; a single bar is one of two.
        foreach (array_filter($paths, static fn (PathNode $path): bool => 1 === substr_count($path->data, 'M ') && !str_contains($path->data, 'Q') && 4 === \count(self::pathPoints($path))) as $loop) {
            $points = self::pathPoints($loop);
            foreach ([$points[0], $points[\count($points) - 1]] as [$x, $y]) {
                $this->assertEqualsWithDelta($box->x + $box->width, $x, 0.01);
                $this->assertGreaterThan($box->y, $y);
                $this->assertLessThan($box->y + $box->height, $y);
                $ends[] = $y;
            }
        }
        $this->assertCount(2 * $count, $ends);
        sort($ends);
        // A marker spreads 9 px each side of its line: neighbouring ends
        // keep more than 18 px apart.
        for ($k = 1; $k < \count($ends); ++$k) {
            $this->assertGreaterThan(18.0 * $px, $ends[$k] - $ends[$k - 1]);
        }
    }

    public function testRelationshipHalosDoNotReuseTheSameFrame(): void
    {
        require_once dirname(__DIR__, 2).'/Fixtures/Examples/er-diagram.php';
        $theme = Theme::default();
        $scene = (new ErLayoutEngine())->layout(buildErDiagram(), $theme);
        $halos = array_values(array_filter(
            $scene->nodes,
            static fn ($node): bool => $node instanceof RectNode
                && $theme->backgroundColor === $node->style->fill
                && null === $node->style->stroke
                && $node->width > 35.0,
        ));

        $origins = array_map(static fn (RectNode $node): string => $node->x.':'.$node->y, $halos);
        $this->assertSame($origins, array_values(array_unique($origins)));
        foreach ($halos as $index => $halo) {
            foreach (array_slice($halos, $index + 1) as $other) {
                $intersects = $halo->x < $other->x + $other->width
                    && $halo->x + $halo->width > $other->x
                    && $halo->y < $other->y + $other->height
                    && $halo->y + $halo->height > $other->y;
                $this->assertFalse($intersects, 'Relationship label halos must not overlap.');
            }
        }
    }

    /**
     * A dashed line stops at its label's halo, in pieces that start there:
     * the halo cuts no dash, and no line shows through it.
     */
    public function testADashedLineRunsFromEachEntityToItsLabelWithNoFleckOfADash(): void
    {
        $theme = Theme::default();
        $scene = (new ErLayoutEngine())->layout((new ErDiagramBuilder())->entity('CUSTOMER')->entity('ORDER')->relationship('CUSTOMER', ErCardinality::ExactlyOne, 'ORDER', ErCardinality::ZeroOrMore, 'places an order', false)->build(), $theme);

        $halo = self::boxOf($scene, 'places an order');
        $customer = self::boxOf($scene, 'CUSTOMER');
        $order = self::boxOf($scene, 'ORDER');
        $dashed = array_values(array_filter(self::paths($scene->nodes, $theme->edgeColor), static fn (PathNode $path): bool => LineStyle::Dashed === $path->style->lineStyle));
        $this->assertCount(2, $dashed);
        self::assertPathsClearOf($dashed, [$halo]);
        [$dash, $gap] = [6.0 * $theme->strokeWidth, 4.0 * $theme->strokeWidth];
        foreach ($dashed as $index => $path) {
            $points = self::pathPoints($path);
            // From the entity, so that a whole dash runs under its marker.
            $this->assertEqualsWithDelta(0 === $index ? $customer->bottom() : $order->y, $points[0][1], 0.01);
            $length = 0.0;
            for ($k = 1; $k < \count($points); ++$k) {
                $length += hypot($points[$k][0] - $points[$k - 1][0], $points[$k][1] - $points[$k - 1][1]);
            }
            // To the label, ending in a gap or on at least half a dash.
            $over = fmod($length, $dash + $gap);
            $this->assertFalse($over > 0.02 && $over < $dash / 2.0, \sprintf('A piece %s long ends on a fleck of a dash.', $length));
            [$x, $y] = $points[\count($points) - 1];
            $this->assertLessThanOrEqual($dash + $gap + 0.02, min(abs($y - $halo->y), abs($y - $halo->bottom())));
        }
    }

    public function testADashedLineCutAtItsLabelKeepsItsBendInSight(): void
    {
        $theme = Theme::default();
        $scene = (new ErLayoutEngine())->layout(Diagram::fromMermaid("erDiagram\n  CUSTOMER ||..o{ ORDER : \"places many orders over a long period\"\n  ORDER ||..|{ LINE_ITEM : \"contains a variety of line items\"\n  CUSTOMER }|..|{ DELIVERY_ADDRESS : \"uses one or more addresses\"\n")->getModel(), $theme);

        $dashed = array_values(array_filter(self::paths($scene->nodes, $theme->edgeColor), static fn (PathNode $path): bool => LineStyle::Dashed === $path->style->lineStyle));
        foreach (['places many orders', 'uses one or more'] as $text) {
            $halo = self::boxOf($scene, $text);
            // The two pieces ending at the label, either side of it.
            $ends = [];
            foreach ($dashed as $path) {
                $points = self::pathPoints($path);
                [$x, $y] = $points[\count($points) - 1];
                if ($x >= $halo->x && $x <= $halo->right() && min(abs($y - $halo->y), abs($y - $halo->bottom())) < 16.0) {
                    $ends[] = $x;
                }
            }
            $this->assertCount(2, $ends, $text);
            $this->assertEqualsWithDelta($ends[0], $ends[1], 0.01, "The line through \"{$text}\" goes on in line.");
        }
    }
}
