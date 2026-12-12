<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\State;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Layout\State\StateLayoutEngine;
use Atelier\Diagram\Model\Direction;
use Atelier\Diagram\Renderer\Svg\SvgRenderer;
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
