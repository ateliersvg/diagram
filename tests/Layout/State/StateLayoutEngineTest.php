<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\State;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Layout\State\StateLayoutEngine;
use Atelier\Diagram\Model\Direction;
use Atelier\Diagram\Renderer\Svg\SvgRenderer;
use Atelier\Diagram\Scene\CircleNode;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\State\State;
use Atelier\Diagram\State\StateDiagram;
use Atelier\Diagram\State\StateDiagramBuilder;
use Atelier\Diagram\State\Transition;
use Atelier\Diagram\Tests\ExampleFixtures;
use Atelier\Diagram\Tests\Layout\Support\SceneGeometry;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Geometry\Rect;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(StateLayoutEngine::class)]
#[CoversClass(StateDiagram::class)]
#[CoversClass(StateDiagramBuilder::class)]
#[CoversClass(State::class)]
#[CoversClass(Transition::class)]
final class StateLayoutEngineTest extends TestCase
{
    use SceneGeometry;

    use ExampleFixtures;

    /**
     * End-to-end snapshot: builder -> layout -> SvgRenderer against the
     * frozen, visually reviewed examples/output/state-tb.svg artifact.
     */
    public function testLayoutMatchesFrozenStateMachineSnapshot(): void
    {
        self::loadExample('state-machine.php');

        $diagram = buildStateMachineDiagram(Direction::TopToBottom, 'Order lifecycle');
        $scene = (new StateLayoutEngine())->layout($diagram, Theme::default());
        $svg = (new SvgRenderer())->render($scene);

        $snapshot = file_get_contents(__DIR__.'/__snapshots__/state-machine-tb.svg');
        $this->assertNotFalse($snapshot);
        $this->assertSame(trim($snapshot), trim($svg));
    }

    public function testThemeCanSetMinimumStateNodeSize(): void
    {
        $diagram = (new StateDiagramBuilder())
            ->direction(Direction::LeftToRight)
            ->initial('A')
            ->transition('A', 'B', 'next')
            ->final('B')
            ->build();

        $theme = new Theme(
            backgroundColor: '#fff',
            nodeFillColor: '#eee',
            nodeStrokeColor: '#333',
            textColor: '#111',
            mutedTextColor: '#666',
            accentColors: ['#00f'],
            fontFamily: 'sans-serif',
            fontSize: 14.0,
            spacingUnit: 8.0,
            minNodeWidth: 100.0,
            minNodeHeight: 88.0,
        );

        $svg = (new SvgRenderer())->render((new StateLayoutEngine())->layout($diagram, $theme));

        $this->assertStringContainsString('width="100"', $svg);
        $this->assertStringContainsString('height="88"', $svg);
    }

    public function testATransitionSkippingRanksGoesAroundTheStatesBetween(): void
    {
        // H12: A->D skipped B and C on a bow that cut through them.
        foreach ([Direction::TopToBottom, Direction::LeftToRight] as $direction) {
            $diagram = (new StateDiagramBuilder())
                ->direction($direction)
                ->transition('A', 'B', 'step')
                ->transition('B', 'C')
                ->transition('C', 'D')
                ->transition('A', 'D', 'skip')
                ->transition('D', 'A', 'again')
                ->build();
            $theme = Theme::default();
            $scene = (new StateLayoutEngine())->layout($diagram, $theme);

            $edges = self::paths($scene->nodes, $theme->edgeColor);
            $this->assertCount(5, $edges);
            foreach ($edges as $edge) {
                $this->assertDoesNotMatchRegularExpression('/C /', $edge->data);
            }
            $boxes = array_map(static fn (string $state): Rect => self::boxOf($scene, $state), ['A', 'B', 'C', 'D']);
            self::assertPathsClearOf($edges, $boxes);
            foreach (['step', 'skip', 'again'] as $label) {
                self::assertClearOf(self::boxOf($scene, $label), $boxes);
            }
        }
    }

    public function testASelfLoopGoesRoundTheFarSideOfItsState(): void
    {
        $diagram = (new StateDiagramBuilder())
            ->direction(Direction::LeftToRight)
            ->transition('A', 'B')
            ->transition('A', 'A', 'retry')
            ->build();
        $theme = Theme::default();
        $scene = (new StateLayoutEngine())->layout($diagram, $theme);

        $a = self::boxOf($scene, 'A');
        $edges = self::paths($scene->nodes, $theme->edgeColor);
        self::assertPathsClearOf($edges, [$a, self::boxOf($scene, 'B')]);
        // Left to right, the far side across the flow is below: the loop
        // leaves and enters A's bottom and hangs below it.
        $loop = self::pathPoints($edges[1]);
        $this->assertEqualsWithDelta($a->y + $a->height, $loop[0][1], 0.01);
        $this->assertEqualsWithDelta($a->y + $a->height, $loop[\count($loop) - 1][1], 0.01);
        $this->assertGreaterThan($a->y + $a->height + 8.0, max(array_column($loop, 1)));
        self::assertClearOf(self::boxOf($scene, 'retry'), [$a]);
    }

    public function testEdgesMeetTheCirclesOfTheStartAndEndAndTheChoiceDiamond(): void
    {
        $diagram = (new StateDiagramBuilder())
            ->choice('pick')
            ->transition(StateDiagram::INITIAL, 'A')
            ->transition(StateDiagram::INITIAL, 'B')
            ->transition(StateDiagram::INITIAL, 'C')
            ->transition('A', 'pick')
            ->transition('pick', 'X')
            ->transition('pick', 'Y')
            ->transition('pick', 'Z')
            ->transition('X', StateDiagram::FINAL)
            ->transition('Y', StateDiagram::FINAL)
            ->transition('Z', StateDiagram::FINAL)
            ->build();
        $theme = Theme::default();
        $su = $theme->spacingUnit;
        $scene = (new StateLayoutEngine())->layout($diagram, $theme);

        $circles = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof CircleNode));
        $start = array_values(array_filter($circles, static fn (CircleNode $circle): bool => abs($circle->r - 0.75 * $su) < 0.01))[0];
        $end = array_values(array_filter($circles, static fn (CircleNode $circle): bool => abs($circle->r - $su) < 0.01))[0];
        // The diamond, unlike an arrowhead, is as wide as it is high.
        $corners = array_values(array_filter(array_map(static fn ($node): array => $node instanceof PathNode && str_ends_with($node->data, 'Z') ? self::pathPoints($node) : [], $scene->nodes), static fn (array $points): bool => 4 === \count($points) && abs($points[0][0] - $points[2][0]) < 0.01 && abs(($points[1][0] - $points[3][0]) - ($points[2][1] - $points[0][1])) < 0.01))[0];
        [$cx, $cy] = [$corners[0][0], $corners[1][1]];
        [$rx, $ry] = [$corners[1][0] - $cx, $corners[2][1] - $cy];

        $ends = [];
        foreach (self::paths($scene->nodes, $theme->edgeColor) as $edge) {
            $points = self::pathPoints($edge);
            if (\count($points) > 1 && !str_ends_with($edge->data, 'Z')) {
                $ends = [...$ends, $points[0], $points[\count($points) - 1]];
            }
        }
        $onStart = $onEnd = $onDiamond = 0;
        foreach ($ends as [$x, $y]) {
            if (hypot($x - $start->cx, $y - $start->cy) < 2.0 * $su) {
                $this->assertEqualsWithDelta($start->r, hypot($x - $start->cx, $y - $start->cy), 0.01);
                ++$onStart;
            } elseif (hypot($x - $end->cx, $y - $end->cy) < 2.0 * $su) {
                $this->assertEqualsWithDelta($end->r, hypot($x - $end->cx, $y - $end->cy), 0.01);
                ++$onEnd;
            } elseif (abs($x - $cx) <= $rx + 0.01 && abs($y - $cy) <= $ry + 0.01) {
                $this->assertEqualsWithDelta(1.0, abs($x - $cx) / $rx + abs($y - $cy) / $ry, 0.001);
                ++$onDiamond;
            }
        }
        $this->assertSame([3, 3, 4], [$onStart, $onEnd, $onDiamond]);
    }

    public function testPureCycleWithoutASourceStateIsLaidOut(): void
    {
        // Every state has in-degree >= 1, so the rank seed pass finds no source;
        // the fallback pass must still visit and place both states.
        $diagram = (new StateDiagramBuilder())
            ->transition('A', 'B')
            ->transition('B', 'A')
            ->build();

        $scene = (new StateLayoutEngine())->layout($diagram, Theme::default());

        $this->assertGreaterThan(0, \count($scene->nodes));
    }

    public function testStateLabelsBreakAtNewlines(): void
    {
        $diagram = Diagram::fromMermaid("stateDiagram-v2\n    state \"Waiting for<br>payment\" as Waiting\n    state \"Fulfilment<br/>centre\" as Ship {\n        [*] --> Pick\n    }\n    Waiting --> Ship : card<br>accepted")->getModel();
        $this->assertInstanceOf(StateDiagram::class, $diagram);
        $scene = (new StateLayoutEngine())->layout($diagram, Theme::default());
        $texts = array_values(array_map(static fn (TextNode $node): string => $node->text, array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode)));

        foreach (['Waiting for', 'payment', 'Fulfilment', 'centre', 'card', 'accepted'] as $line) {
            $this->assertContains($line, $texts);
        }
    }
}
