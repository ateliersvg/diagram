<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Graph;

use Atelier\Diagram\Layout\Graph\GraphRouter;
use Atelier\Diagram\Layout\Support\RankRouter;
use Atelier\Diagram\Model\Direction;
use Atelier\Layout\Connection\OrthogonalConnection;
use Atelier\Layout\Connection\PortSide;
use Atelier\Layout\Geometry\Point;
use Atelier\Layout\Geometry\Rect;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(GraphRouter::class)]
final class GraphRouterTest extends TestCase
{
    private const float SU = 8.0;

    /**
     * Ranks are given in the order they are drawn; an edge runs from a
     * frame in one to a frame in the other.
     *
     * @return iterable<string, array{Direction, Rect, Rect, PortSide, PortSide, Point}>
     */
    public static function flows(): iterable
    {
        $upper = new Rect(0.0, 0.0, 100.0, 40.0);
        $lower = new Rect(150.0, 100.0, 100.0, 40.0);
        $left = new Rect(0.0, 0.0, 100.0, 40.0);
        $right = new Rect(200.0, 100.0, 100.0, 40.0);

        yield 'top to bottom' => [Direction::TopToBottom, $upper, $lower, PortSide::Bottom, PortSide::Top, new Point(0.0, 1.0)];
        yield 'bottom to top' => [Direction::BottomToTop, $lower, $upper, PortSide::Top, PortSide::Bottom, new Point(0.0, -1.0)];
        yield 'left to right' => [Direction::LeftToRight, $left, $right, PortSide::Right, PortSide::Left, new Point(1.0, 0.0)];
        yield 'right to left' => [Direction::RightToLeft, $right, $left, PortSide::Left, PortSide::Right, new Point(-1.0, 0.0)];
    }

    #[DataProvider('flows')]
    public function testAnEdgeLeavesAndEntersAlongTheFlowAndBendsInTheGap(Direction $direction, Rect $from, Rect $to, PortSide $out, PortSide $in, Point $tangent): void
    {
        $horizontal = $direction->isHorizontal();
        $first = $direction->isReversed() ? $to : $from;
        $second = $direction->isReversed() ? $from : $to;
        $spans = $horizontal
            ? [[$first->x, $first->x + $first->width], [$second->x, $second->x + $second->width]]
            : [[$first->y, $first->y + $first->height], [$second->y, $second->y + $second->height]];
        $rankOf = $direction->isReversed() ? ['a' => 1, 'b' => 0] : ['a' => 0, 'b' => 1];

        $routed = (new GraphRouter())->route([['a', 'b']], ['a' => $from, 'b' => $to], $rankOf, $spans, $direction, self::SU);
        $connection = $routed['connections'][0];

        $this->assertSame($out, $connection->start->side);
        $this->assertSame($in, $connection->end->side);
        $this->assertCount(4, $connection->points);
        $last = $connection->tipTangent;
        $this->assertSame([$tangent->x <=> 0.0, $tangent->y <=> 0.0], [$last->x <=> 0.0, $last->y <=> 0.0]);

        // The bend sits halfway across the gap between the two ranks.
        $bend = $connection->points[1];
        $gap = [$spans[0][1], $spans[1][0]];
        $this->assertEqualsWithDelta(($gap[0] + $gap[1]) / 2.0, $horizontal ? $bend->x : $bend->y, 1e-9);
        $this->assertSame([0 => 2.0 * 1.25 * self::SU], $routed['gaps']);
    }

    public function testAnEdgeBackAgainstTheFlowLeavesTheNearSideOfItsSource(): void
    {
        $frames = ['a' => new Rect(0.0, 0.0, 100.0, 40.0), 'b' => new Rect(0.0, 100.0, 100.0, 40.0)];
        $routed = (new GraphRouter())->route([['a', 'b'], ['b', 'a']], $frames, ['a' => 0, 'b' => 1], [[0.0, 40.0], [100.0, 140.0]], Direction::TopToBottom, self::SU);
        [$forward, $back] = $routed['connections'];

        $this->assertSame(PortSide::Top, $back->start->side);
        $this->assertSame(PortSide::Bottom, $back->end->side);
        $this->assertSame(40.0, $back->endPoint()->y);
        // Two straight edges side by side, each with its own port on each side.
        $this->assertTrue($forward->isStraight());
        $this->assertTrue($back->isStraight());
        $this->assertSame(12.0, $back->startPoint()->x - $forward->startPoint()->x);
    }

    public function testBendsInOneGapTakeLevelsThatDoNotCross(): void
    {
        // Root fans out to four children, two on each side.
        $frames = [
            'r' => new Rect(200.0, 0.0, 100.0, 40.0),
            'a' => new Rect(0.0, 100.0, 60.0, 40.0),
            'b' => new Rect(80.0, 100.0, 60.0, 40.0),
            'c' => new Rect(360.0, 100.0, 60.0, 40.0),
            'd' => new Rect(440.0, 100.0, 60.0, 40.0),
        ];
        $edges = [['r', 'a'], ['r', 'b'], ['r', 'c'], ['r', 'd']];
        $routed = (new GraphRouter())->route($edges, $frames, ['r' => 0, 'a' => 1, 'b' => 1, 'c' => 1, 'd' => 1], [[0.0, 40.0], [100.0, 140.0]], Direction::TopToBottom, self::SU);
        $levels = array_map(static fn (OrthogonalConnection $connection): float => $connection->points[1]->y, $routed['connections']);

        // Outer bends first on each side; a left and a right bend share a level.
        $this->assertLessThan($levels[1], $levels[0]);
        $this->assertLessThan($levels[2], $levels[3]);
        $this->assertSame($levels[0], $levels[3]);
        $this->assertSame($levels[1], $levels[2]);
        $this->assertSame([0 => 3.0 * 1.25 * self::SU], $routed['gaps']);
        $this->assertNoCrossings($routed['connections']);
    }

    public function testBendsGoingBothWaysOverTheSameSpanTakeTheirOwnLevels(): void
    {
        // a heads right past b, which heads left past a.
        $frames = [
            'a' => new Rect(0.0, 0.0, 60.0, 40.0),
            'b' => new Rect(200.0, 0.0, 60.0, 40.0),
            'c' => new Rect(300.0, 100.0, 60.0, 40.0),
            'd' => new Rect(-100.0, 100.0, 60.0, 40.0),
        ];
        $routed = (new GraphRouter())->route([['a', 'c'], ['b', 'd']], $frames, ['a' => 0, 'b' => 0, 'c' => 1, 'd' => 1], [[0.0, 40.0], [100.0, 140.0]], Direction::TopToBottom, self::SU);

        $this->assertNotSame($routed['connections'][0]->points[1]->y, $routed['connections'][1]->points[1]->y);
        $this->assertSame([0 => 3.0 * 1.25 * self::SU], $routed['gaps']);
    }

    public function testAnEdgeThatSkipsARankRunsAlongAChannelBesideTheNodesItSkips(): void
    {
        $frames = [
            'a' => new Rect(0.0, 0.0, 100.0, 40.0),
            'b' => new Rect(-50.0, 100.0, 200.0, 40.0),
            'c' => new Rect(0.0, 200.0, 100.0, 40.0),
        ];
        $edges = [['a', 'b'], ['b', 'c'], ['a', 'c'], ['c', 'a']];
        $routed = (new GraphRouter())->route($edges, $frames, ['a' => 0, 'b' => 1, 'c' => 2], [[0.0, 40.0], [100.0, 140.0], [200.0, 240.0]], Direction::TopToBottom, self::SU);
        [, , $skip, $back] = $routed['connections'];

        $this->assertNoCrossings($routed['connections'], $frames);
        $this->assertCount(6, $skip->points);
        // The skip takes the free channel nearest the straight line, to the
        // right on a tie; the edge back takes the next one, on the left.
        $this->assertSame(150.0 + 1.5 * self::SU, $skip->points[2]->x);
        $this->assertSame(-50.0 - 1.5 * self::SU, $back->points[2]->x);
        $this->assertSame(PortSide::Top, $back->start->side);
        $this->assertSame(PortSide::Bottom, $back->end->side);
    }

    public function testChannelsThroughTheSameRanksStayApart(): void
    {
        $frames = [
            'a' => new Rect(0.0, 0.0, 100.0, 40.0),
            'b' => new Rect(0.0, 100.0, 100.0, 40.0),
            'c' => new Rect(0.0, 200.0, 100.0, 40.0),
        ];
        $routed = (new GraphRouter())->route([['a', 'c'], ['a', 'c'], ['a', 'c']], $frames, ['a' => 0, 'b' => 1, 'c' => 2], [[0.0, 40.0], [100.0, 140.0], [200.0, 240.0]], Direction::TopToBottom, self::SU);
        $channels = array_map(static fn (OrthogonalConnection $connection): float => $connection->points[2]->x, $routed['connections']);

        $this->assertSame([112.0, -12.0, 124.0], $channels);
    }

    public function testAPortAloneOnItsSideLinesUpWithTheOtherEnd(): void
    {
        // a has two edges out; b's lone port lines up with a's, so a -> b
        // runs straight. c is too far off for that.
        $frames = [
            'a' => new Rect(0.0, 0.0, 100.0, 40.0),
            'b' => new Rect(0.0, 100.0, 100.0, 40.0),
            'c' => new Rect(300.0, 100.0, 100.0, 40.0),
        ];
        $routed = (new GraphRouter())->route([['a', 'b'], ['a', 'c']], $frames, ['a' => 0, 'b' => 1, 'c' => 1], [[0.0, 40.0], [100.0, 140.0]], Direction::TopToBottom, self::SU);
        [$straight, $bent] = $routed['connections'];

        $this->assertTrue($straight->isStraight());
        $this->assertSame(44.0, $straight->startPoint()->x);
        $this->assertSame(350.0, $bent->endPoint()->x);
    }

    public function testTwoLonePortsMeetHalfwayWhenBothSidesReachIt(): void
    {
        $frames = [
            'a' => new Rect(0.0, 0.0, 100.0, 40.0),
            'b' => new Rect(10.0, 100.0, 100.0, 40.0),
            'c' => new Rect(0.0, 200.0, 100.0, 40.0),
            'd' => new Rect(200.0, 300.0, 100.0, 40.0),
        ];
        $routed = (new GraphRouter())->route([['a', 'b'], ['c', 'd']], $frames, ['a' => 0, 'b' => 1, 'c' => 2, 'd' => 3], [[0.0, 40.0], [100.0, 140.0], [200.0, 240.0], [300.0, 340.0]], Direction::TopToBottom, self::SU);
        [$near, $far] = $routed['connections'];

        $this->assertTrue($near->isStraight());
        $this->assertSame(55.0, $near->startPoint()->x);
        $this->assertSame([50.0, 250.0], [$far->startPoint()->x, $far->endPoint()->x]);
    }

    public function testLabelsGetLevelsOfTheirOwnAndWidenTheGap(): void
    {
        // a -> b runs straight, a -> c bends; both are labelled.
        $frames = [
            'a' => new Rect(0.0, 0.0, 100.0, 40.0),
            'b' => new Rect(0.0, 100.0, 100.0, 40.0),
            'c' => new Rect(300.0, 100.0, 100.0, 40.0),
        ];
        $routed = (new GraphRouter())->route([['a', 'b'], ['a', 'c']], $frames, ['a' => 0, 'b' => 1, 'c' => 1], [[0.0, 40.0], [100.0, 140.0]], Direction::TopToBottom, self::SU, [0 => [30.0, 20.0], 1 => [20.0, 20.0]]);
        [$straight, $bent] = $routed['connections'];

        $this->assertSame([0 => 30.0 + 20.0 + 3.0 * 1.25 * self::SU], $routed['gaps']);
        // The bend's label level comes first, then the straight edge's.
        $this->assertCount(4, $straight->points);
        $this->assertSame($straight->points[1]->x, $straight->points[2]->x);
        $this->assertEqualsWithDelta(30.0, $straight->points[2]->y - $straight->points[1]->y, 1e-9);
        $this->assertLessThan($straight->points[1]->y, $bent->points[1]->y);
        $this->assertGreaterThan($bent->points[1]->y + 10.0, $straight->points[1]->y);
    }

    public function testAStraightLabelledEdgeAgainstTheFlowCarriesItsLabelTheSameWay(): void
    {
        $frames = ['a' => new Rect(0.0, 0.0, 100.0, 40.0), 'b' => new Rect(0.0, 100.0, 100.0, 40.0)];
        $routed = (new GraphRouter())->route([['b', 'a']], $frames, ['a' => 0, 'b' => 1], [[0.0, 40.0], [100.0, 140.0]], Direction::TopToBottom, self::SU, [0 => [30.0, 20.0]]);
        $points = $routed['connections'][0]->points;

        $this->assertSame([100.0, 85.0, 55.0, 40.0], array_map(static fn (Point $point): float => $point->y, $points));
    }

    public function testEdgesWithinOneRankAndSelfLoopsAreLeftToTheRankRouter(): void
    {
        $frames = [
            'a' => new Rect(0.0, 0.0, 100.0, 40.0),
            'b' => new Rect(150.0, 0.0, 100.0, 40.0),
        ];
        $routed = (new GraphRouter())->route([['a', 'b'], ['a', 'a']], $frames, ['a' => 0, 'b' => 0], [[0.0, 40.0]], Direction::TopToBottom, self::SU);
        $lanes = 0;
        $rankRouter = new RankRouter();

        $this->assertEquals($rankRouter->connect('a', 'b', $frames, self::SU, Direction::TopToBottom, $lanes), $routed['connections'][0]);
        $this->assertEquals($rankRouter->connect('a', 'a', $frames, self::SU, Direction::TopToBottom, $lanes), $routed['connections'][1]);
        $this->assertSame([], $routed['gaps']);
    }

    /**
     * @param list<OrthogonalConnection> $connections
     * @param array<string, Rect>        $frames
     */
    private function assertNoCrossings(array $connections, array $frames = []): void
    {
        $segments = [];
        foreach ($connections as $index => $connection) {
            foreach ($connection->segments as $segment) {
                $segments[] = [$index, $segment->start, $segment->end];
            }
        }

        foreach ($segments as [$i, $a, $b]) {
            foreach ($segments as [$j, $c, $d]) {
                if ($i < $j && $a->x === $b->x && $c->y === $d->y) {
                    $this->assertFalse(
                        $a->x > min($c->x, $d->x) && $a->x < max($c->x, $d->x) && $c->y > min($a->y, $b->y) && $c->y < max($a->y, $b->y),
                        \sprintf('edges %d and %d cross', $i, $j),
                    );
                }
            }
            foreach ($frames as $frame) {
                $inside = min($a->x, $b->x) < $frame->x + $frame->width && max($a->x, $b->x) > $frame->x
                    && min($a->y, $b->y) < $frame->y + $frame->height && max($a->y, $b->y) > $frame->y;
                $this->assertFalse($inside, \sprintf('edge %d runs through a node', $i));
            }
        }
    }

    public function testPortsKeepAMinimumPitchAndBundleWhenASideRunsOut(): void
    {
        $frames = ['r' => new Rect(0.0, 0.0, 80.0, 40.0)];
        $edges = [];
        $rankOf = ['r' => 0];
        foreach (range(0, 39) as $child) {
            $frames['c'.$child] = new Rect($child * 100.0 - 1950.0, 200.0, 80.0, 40.0);
            $edges[] = ['r', 'c'.$child];
            $rankOf['c'.$child] = 1;
        }

        $routed = (new GraphRouter())->route($edges, $frames, $rankOf, [[0.0, 40.0], [200.0, 240.0]], Direction::TopToBottom, self::SU);

        $ports = array_values(array_unique(array_map(static fn (OrthogonalConnection $connection): float => round($connection->startPoint()->x, 3), $routed['connections'])));
        sort($ports);
        $this->assertGreaterThan(1, \count($ports));
        $this->assertLessThan(40, \count($ports));
        foreach ($ports as $at => $port) {
            $this->assertGreaterThanOrEqual(16.0 - 1e-6, $port);
            $this->assertLessThanOrEqual(64.0 + 1e-6, $port);
            if ($at > 0) {
                $this->assertGreaterThanOrEqual(0.5 * self::SU - 1e-6, $port - $ports[$at - 1]);
            }
        }
    }
}
