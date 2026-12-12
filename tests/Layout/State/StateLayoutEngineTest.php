<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\State;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Layout\State\StateLayoutEngine;
use Atelier\Diagram\Model\Direction;
use Atelier\Diagram\Model\LineStyle;
use Atelier\Diagram\Renderer\Svg\SvgRenderer;
use Atelier\Diagram\Scene\CircleNode;
use Atelier\Diagram\Scene\LineNode;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\Scene;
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
use PHPUnit\Framework\Attributes\DataProvider;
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
     * End-to-end snapshot: builder -> layout -> SvgRenderer against a
     * frozen, visually reviewed SVG snapshot.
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

    public function testNotesStayBesideTheirStatesAndKeepEdgesAndLabelsOff(): void
    {
        // The review's notes example, left to right: as in Mermaid, which
        // ranks a note before or after its state, a note left of a state is
        // on its left, one right of it on its right.
        $source = "stateDiagram-v2\n    direction LR\n    State1: The state with a note\n    note right of State1\n        Important information! You can write\n        notes.\n    end note\n    State1 --> State2\n    note left of State2 : This is the note to the left.\n    State2 --> State3 : a long transition label here\n    note right of State3 : right note\n    State3 --> State1 : back\n";
        $theme = Theme::default();
        $scene = (new StateLayoutEngine())->layout(Diagram::fromMermaid($source)->getModel(), $theme);

        $pairs = [['The state with a note', 'notes.', false], ['State2', 'This is the note to the left.', true], ['State3', 'right note', false]];
        $edges = array_values(array_filter(self::paths($scene->nodes, $theme->edgeColor), static fn (PathNode $path): bool => !str_ends_with($path->data, 'Z')));
        $links = self::noteLinks($scene);
        $halos = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && 0.96 === $node->style->opacity));
        $this->assertCount(3, $links);
        foreach ($pairs as [$state, $text, $left]) {
            $owner = self::boxOf($scene, $state);
            $note = self::boxOf($scene, $text);
            $this->assertTrue($left ? $note->right() <= $owner->x : $note->x >= $owner->right(), "{$text} is on its side of {$state}");
        }
        // Links share no stretch with an edge or with each other, cross no
        // other link, and no label sits on one.
        self::assertNoSharedStretch([...$edges, ...$links]);
        foreach ($links as $index => $link) {
            foreach (\array_slice($links, $index + 1) as $other) {
                $this->assertFalse(self::pathsCross($link, $other), 'two note links cross');
            }
            self::assertPathsClearOf([$link], array_map(static fn (RectNode $halo): Rect => new Rect($halo->x, $halo->y, $halo->width, $halo->height), $halos));
        }
    }

    public function testRightToLeftKeepsANoteOnItsOwnSide(): void
    {
        $scene = (new StateLayoutEngine())->layout(Diagram::fromMermaid("stateDiagram-v2\n    direction RL\n    [*] --> A\n    A --> B\n    note left of A : left\n    note right of B : right\n")->getModel(), Theme::default());

        $this->assertLessThanOrEqual(self::boxOf($scene, 'A')->x, self::boxOf($scene, 'left')->right());
        $this->assertGreaterThanOrEqual(self::boxOf($scene, 'B')->right(), self::boxOf($scene, 'right')->x);

        // Left of the first state, the note opens a rank of its own.
        $first = (new StateLayoutEngine())->layout(Diagram::fromMermaid("stateDiagram-v2\n    direction LR\n    A --> B\n    note left of A : first\n")->getModel(), Theme::default());
        $this->assertLessThanOrEqual(self::boxOf($first, 'A')->x, self::boxOf($first, 'first')->right());
    }

    /**
     * @return iterable<string, array{0: string, 1: list<array{0: string, 1: string, 2: bool}>, 2: list<string>}> source, [state, note text, left], all the states
     */
    public static function provideNotesLeftToRight(): iterable
    {
        yield 'documentation figure' => [(string) file_get_contents(__DIR__.'/../../../docs/examples/state-diagram.mmd'), [['Idle', 'Waits for a visitor', false]], ['Idle', 'Checking out', 'Shipped']];
        yield 'notes on both sides' => ["stateDiagram-v2\n  direction LR\n  [*] --> Idle\n  Idle --> Running : start\n  Running --> Paused : pause\n  Paused --> Running : resume\n  Running --> Done : finish\n  Done --> [*]\n  note left of Idle : Waiting for a job\n  note right of Running : Busy processing the queue\n  note left of Paused : Held by the user\n  note right of Done : All done\n", [['Idle', 'Waiting for a job', true], ['Running', 'Busy processing the queue', false], ['Paused', 'Held by the user', true], ['Done', 'All done', false]], ['Idle', 'Running', 'Paused', 'Done']];
        yield 'a branch' => ["stateDiagram-v2\n  direction LR\n  [*] --> A\n  A --> B\n  A --> C\n  B --> D\n  C --> D\n  D --> [*]\n  note right of B : right of B, a longer note\n  note left of C : left of C\n", [['B', 'right of B, a longer note', false], ['C', 'left of C', true]], ['A', 'B', 'C', 'D']];
        yield 'right to left' => ["stateDiagram-v2\n  direction RL\n  [*] --> A\n  A --> B\n  B --> [*]\n  note right of A : right of A\n  note left of B : left of B\n", [['A', 'right of A', false], ['B', 'left of B', true]], ['A', 'B']];
    }

    /**
     * Left to right, a note sits level with its state on the side asked,
     * nearer it than any other state, joined by a short straight link that
     * crosses no edge and no other link: the edges go round it.
     *
     * @param list<array{0: string, 1: string, 2: bool}> $notes
     * @param list<string>                               $states
     */
    #[DataProvider('provideNotesLeftToRight')]
    public function testANoteSitsLevelWithItsStateOnItsSide(string $source, array $notes, array $states): void
    {
        $theme = Theme::default();
        $su = $theme->spacingUnit;
        $scene = (new StateLayoutEngine())->layout(Diagram::fromMermaid($source)->getModel(), $theme);
        $edges = array_values(array_filter(self::paths($scene->nodes, $theme->edgeColor), static fn (PathNode $path): bool => !str_ends_with($path->data, 'Z')));
        $links = self::noteLinks($scene);
        $this->assertCount(\count($notes), $links);

        $distance = static fn (Rect $a, Rect $b): float => hypot(max(0.0, $a->x - $b->right(), $b->x - $a->right()), max(0.0, $a->y - $b->bottom(), $b->y - $a->bottom()));
        foreach ($notes as [$state, $text, $left]) {
            $owner = self::boxOf($scene, $state);
            $note = self::boxOf($scene, $text);
            $this->assertTrue($left ? $note->right() <= $owner->x : $note->x >= $owner->right(), "{$text} is on its side of {$state}");
            $this->assertEqualsWithDelta($owner->y + $owner->height / 2.0, $note->y + $note->height / 2.0, 0.5, "{$text} is level with {$state}");
            $this->assertLessThanOrEqual(4.0 * $su, $distance($owner, $note), "{$text} is near {$state}");
            foreach ($states as $other) {
                if ($other !== $state) {
                    $this->assertLessThan($distance(self::boxOf($scene, $other), $note), $distance($owner, $note), "{$text} is nearer {$state} than {$other}");
                }
            }
        }
        foreach ($links as $index => $link) {
            $this->assertCount(2, self::pathPoints($link), 'a link is straight');
            foreach ([...$edges, ...\array_slice($links, $index + 1)] as $other) {
                $this->assertFalse(self::pathsCross($link, $other), 'a link crosses an edge or another link');
            }
        }
    }

    /**
     * The dashed links of the notes, as paths.
     *
     * @return list<PathNode>
     */
    private static function noteLinks(Scene $scene): array
    {
        $links = [];
        foreach ($scene->nodes as $node) {
            if ($node instanceof LineNode && LineStyle::Dashed === $node->style->lineStyle) {
                $links[] = new PathNode(\sprintf('M %s %s L %s %s', $node->x1, $node->y1, $node->x2, $node->y2), $node->style);
            } elseif ($node instanceof PathNode && LineStyle::Dashed === $node->style->lineStyle) {
                $links[] = $node;
            }
        }

        return $links;
    }

    /**
     * Whether two orthogonal paths cross: a horizontal segment of one
     * passes strictly through a vertical segment of the other.
     */
    private static function pathsCross(PathNode $a, PathNode $b): bool
    {
        $segments = static function (PathNode $path): array {
            $points = self::pathPoints($path);

            return array_map(null, \array_slice($points, 0, -1), \array_slice($points, 1));
        };
        foreach ($segments($a) as [$p, $q]) {
            foreach ($segments($b) as [$r, $t]) {
                foreach ([[$p, $q, $r, $t], [$r, $t, $p, $q]] as [[$hx1, $hy], [$hx2, $hy2], [$vx, $vy1], [$vx2, $vy2]]) {
                    if (abs($hy - $hy2) < 0.01 && abs($vx - $vx2) < 0.01
                        && $vx > min($hx1, $hx2) + 0.5 && $vx < max($hx1, $hx2) - 0.5 && $hy > min($vy1, $vy2) + 0.5 && $hy < max($vy1, $vy2) - 0.5) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    public function testANoteLinkClearsTheSelfLoopsOnItsSide(): void
    {
        $theme = Theme::default();
        $scene = (new StateLayoutEngine())->layout(Diagram::fromMermaid("stateDiagram-v2\n    [*] --> A\n    A --> A : again\n    note right of A : a note\n    A --> B\n")->getModel(), $theme);

        $link = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof LineNode))[0];
        $a = self::boxOf($scene, 'A');
        $loop = array_values(array_filter(self::paths($scene->nodes, $theme->edgeColor), static fn (PathNode $path): bool => self::pathPoints($path)[0][0] >= $a->right() - 0.01))[0];
        $points = self::pathPoints($loop);
        $reach = new Rect($a->right(), min(array_column($points, 1)), max(array_column($points, 0)) - $a->right(), max(array_column($points, 1)) - min(array_column($points, 1)));
        $this->assertFalse(self::crosses($reach, $link), 'the link runs clear of the loop');
        $this->assertFalse(self::crosses(self::boxOf($scene, 'again'), $link), 'the link runs clear of the loop\'s label');
        $this->assertGreaterThan($a->right() + 0.01, self::boxOf($scene, 'a note')->x);
    }

    /**
     * Whether a straight line passes through a rect.
     */
    private static function crosses(Rect|RectNode $rect, LineNode $line): bool
    {
        [$x, $y, $w, $h] = [$rect->x, $rect->y, $rect->width, $rect->height];
        for ($t = 0.0; $t <= 1.0; $t += 0.005) {
            $px = $line->x1 + $t * ($line->x2 - $line->x1);
            $py = $line->y1 + $t * ($line->y2 - $line->y1);
            if ($px > $x + 0.5 && $px < $x + $w - 0.5 && $py > $y + 0.5 && $py < $y + $h - 0.5) {
                return true;
            }
        }

        return false;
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
