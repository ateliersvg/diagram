<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Support;

use Atelier\Diagram\Layout\Support\RankRouter;
use Atelier\Diagram\Model\Direction;
use Atelier\Layout\Connection\OrthogonalConnection;
use Atelier\Layout\Geometry\Rect;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RankRouter::class)]
final class RankRouterTest extends TestCase
{
    public function testConnectsNeighbouringRanksDirectly(): void
    {
        $lanes = 0;
        $connection = (new RankRouter())->connect('a', 'b', [
            'a' => new Rect(0.0, 0.0, 100.0, 40.0),
            'b' => new Rect(0.0, 100.0, 100.0, 40.0),
        ], 8.0, Direction::TopToBottom, $lanes);

        $this->assertTrue($connection->isStraight());
        $this->assertSame(0, $lanes);
    }

    public function testAnElbowThatWouldCrossANodeTakesASideLane(): void
    {
        // b sits below and to the right of a; c lies on the elbow between them.
        $frames = [
            'a' => new Rect(0.0, 0.0, 100.0, 40.0),
            'c' => new Rect(0.0, 100.0, 300.0, 40.0),
            'b' => new Rect(200.0, 200.0, 100.0, 40.0),
        ];
        $lanes = 0;
        $connection = (new RankRouter())->connect('a', 'b', $frames, 8.0, Direction::TopToBottom, $lanes);

        $this->assertSame(1, $lanes);
        $this->assertFalse($this->crosses($connection, $frames['c']));
        $this->assertGreaterThan(300.0, max(array_map(static fn ($point): float => $point->x, $connection->points)));
        // Leaves through the bottom of a, arrives on the top of b.
        $this->assertSame(40.0, $connection->startPoint()->y);
        $this->assertSame(200.0, $connection->endPoint()->y);
    }

    public function testEachDetourTakesItsOwnLane(): void
    {
        $frames = [
            'a' => new Rect(0.0, 0.0, 100.0, 40.0),
            'c' => new Rect(0.0, 100.0, 300.0, 40.0),
            'b' => new Rect(200.0, 200.0, 100.0, 40.0),
        ];
        $router = new RankRouter();
        $lanes = 0;
        $first = $router->connect('a', 'b', $frames, 8.0, Direction::TopToBottom, $lanes);
        $second = $router->connect('a', 'b', $frames, 8.0, Direction::TopToBottom, $lanes);

        $lane = static fn (OrthogonalConnection $connection): float => max(array_map(static fn ($point): float => $point->x, $connection->points));
        $this->assertSame(12.0, $lane($second) - $lane($first));
    }

    public function testTwoNodesOfOneRankSeparatedByAThirdDipIntoTheGapAfterTheRank(): void
    {
        $frames = [
            'a' => new Rect(0.0, 0.0, 100.0, 40.0),
            'c' => new Rect(150.0, 0.0, 100.0, 60.0),
            'b' => new Rect(300.0, 0.0, 100.0, 40.0),
        ];
        $lanes = 0;
        $connection = (new RankRouter())->connect('a', 'b', $frames, 8.0, Direction::TopToBottom, $lanes);

        $this->assertFalse($this->crosses($connection, $frames['c']));
        $this->assertGreaterThan(60.0, max(array_map(static fn ($point): float => $point->y, $connection->points)));
    }

    private function crosses(OrthogonalConnection $connection, Rect $rect): bool
    {
        foreach ($connection->segments as $segment) {
            if (min($segment->start->x, $segment->end->x) < $rect->x + $rect->width
                && max($segment->start->x, $segment->end->x) > $rect->x
                && min($segment->start->y, $segment->end->y) < $rect->y + $rect->height
                && max($segment->start->y, $segment->end->y) > $rect->y
            ) {
                return true;
            }
        }

        return false;
    }

    public function testAStraightLineThroughANodeOfAnotherRankGoesAroundIt(): void
    {
        // a and b share a column, c sits between them: the straight line would cross c.
        $frames = [
            'a' => new Rect(0.0, 0.0, 100.0, 40.0),
            'c' => new Rect(0.0, 100.0, 100.0, 40.0),
            'b' => new Rect(0.0, 200.0, 100.0, 40.0),
        ];
        $lanes = 0;
        $connection = (new RankRouter())->connect('a', 'b', $frames, 8.0, Direction::TopToBottom, $lanes);

        $this->assertFalse($this->crosses($connection, $frames['c']));
        // Out of a's bottom into the gap, down a lane beside c, into b's top.
        $this->assertEquals([[50.0, 40.0], [50.0, 52.0], [116.0, 52.0], [116.0, 188.0], [50.0, 188.0], [50.0, 200.0]], array_map(static fn ($point): array => [$point->x, $point->y], $connection->points));
        $this->assertSame([0.0, 1.0], [$connection->tipTangent->x, $connection->tipTangent->y]);
        $this->assertSame(0, $lanes);
    }

    public function testAStraightLineThroughANodeOfAnotherRankGoesAroundItLeftToRight(): void
    {
        $frames = [
            'a' => new Rect(0.0, 0.0, 100.0, 40.0),
            'c' => new Rect(150.0, 0.0, 100.0, 40.0),
            'b' => new Rect(300.0, 0.0, 100.0, 40.0),
        ];
        $lanes = 0;
        $connection = (new RankRouter())->connect('a', 'b', $frames, 8.0, Direction::LeftToRight, $lanes);

        $this->assertFalse($this->crosses($connection, $frames['c']));
        // Out of a's right side into the gap, along a lane under c, into b's left side.
        $this->assertEquals([[100.0, 20.0], [112.0, 20.0], [112.0, 56.0], [288.0, 56.0], [288.0, 20.0], [300.0, 20.0]], array_map(static fn ($point): array => [$point->x, $point->y], $connection->points));
        $this->assertSame([1.0, 0.0], [$connection->tipTangent->x, $connection->tipTangent->y]);
        $this->assertSame([200.0, 56.0], [$connection->labelPoint->x, $connection->labelPoint->y]);
    }

    public function testAStraightLineGoesAroundTowardsAnEarlierRank(): void
    {
        $frames = [
            'b' => new Rect(0.0, 0.0, 100.0, 40.0),
            'c' => new Rect(0.0, 100.0, 100.0, 40.0),
            'a' => new Rect(0.0, 200.0, 100.0, 40.0),
        ];
        $lanes = 0;
        $vertical = (new RankRouter())->connect('a', 'b', $frames, 8.0, Direction::BottomToTop, $lanes);
        $this->assertSame([200.0, 40.0], [$vertical->startPoint()->y, $vertical->endPoint()->y]);

        $frames = [
            'b' => new Rect(0.0, 0.0, 100.0, 40.0),
            'c' => new Rect(150.0, 0.0, 100.0, 40.0),
            'a' => new Rect(300.0, 0.0, 100.0, 40.0),
        ];
        $horizontal = (new RankRouter())->connect('a', 'b', $frames, 8.0, Direction::RightToLeft, $lanes);
        $this->assertSame([300.0, 100.0], [$horizontal->startPoint()->x, $horizontal->endPoint()->x]);
    }

    public function testTwoNodesOfOneRankDipIntoTheGapAfterTheRankLeftToRight(): void
    {
        // One rank is a column when the flow runs left to right.
        $frames = [
            'a' => new Rect(0.0, 0.0, 100.0, 40.0),
            'c' => new Rect(0.0, 60.0, 120.0, 40.0),
            'b' => new Rect(0.0, 120.0, 100.0, 40.0),
        ];
        $lanes = 0;
        $connection = (new RankRouter())->connect('a', 'b', $frames, 8.0, Direction::LeftToRight, $lanes);

        $this->assertFalse($this->crosses($connection, $frames['c']));
        $this->assertSame(136.0, $connection->points[1]->x);
        $this->assertSame(1, $lanes);
        $this->assertSame([-1.0, 0.0], [$connection->tipTangent->x, $connection->tipTangent->y]);
    }

    public function testTwoNodesOfOneRankDipIntoTheGapBeforeAReversedRank(): void
    {
        $lanes = 0;
        $row = [
            'a' => new Rect(0.0, 0.0, 100.0, 40.0),
            'c' => new Rect(150.0, -20.0, 100.0, 60.0),
            'b' => new Rect(300.0, 0.0, 100.0, 40.0),
        ];
        $up = (new RankRouter())->connect('a', 'b', $row, 8.0, Direction::BottomToTop, $lanes);
        $this->assertSame(-36.0, $up->points[1]->y);

        $column = [
            'a' => new Rect(0.0, 0.0, 100.0, 40.0),
            'c' => new Rect(-20.0, 60.0, 120.0, 40.0),
            'b' => new Rect(0.0, 120.0, 100.0, 40.0),
        ];
        $left = (new RankRouter())->connect('a', 'b', $column, 8.0, Direction::RightToLeft, $lanes);
        $this->assertSame(-48.0, $left->points[1]->x);
    }

    public function testAnElbowThatWouldCrossANodeTakesASideLaneLeftToRight(): void
    {
        $frames = [
            'a' => new Rect(0.0, 0.0, 100.0, 40.0),
            'c' => new Rect(150.0, 0.0, 40.0, 300.0),
            'b' => new Rect(300.0, 200.0, 100.0, 40.0),
        ];
        $lanes = 0;
        $connection = (new RankRouter())->connect('a', 'b', $frames, 8.0, Direction::LeftToRight, $lanes);

        $this->assertSame(1, $lanes);
        $this->assertFalse($this->crosses($connection, $frames['c']));
        $this->assertCount(6, $connection->points);
        $this->assertSame(320.0, $connection->points[2]->y);
        $this->assertSame([100.0, 300.0], [$connection->startPoint()->x, $connection->endPoint()->x]);
    }

    public function testAnElbowTowardsAnEarlierRankLeavesFromTheOtherSide(): void
    {
        $frames = [
            'b' => new Rect(0.0, 0.0, 100.0, 40.0),
            'c' => new Rect(150.0, 0.0, 40.0, 300.0),
            'a' => new Rect(300.0, 200.0, 100.0, 40.0),
        ];
        $lanes = 0;
        $connection = (new RankRouter())->connect('a', 'b', $frames, 8.0, Direction::RightToLeft, $lanes);

        $this->assertSame([300.0, 100.0], [$connection->startPoint()->x, $connection->endPoint()->x]);
        $this->assertSame([-1.0, 0.0], [$connection->tipTangent->x, $connection->tipTangent->y]);
    }

    public function testAnElbowThatCrossesNothingIsKept(): void
    {
        $frames = [
            'a' => new Rect(0.0, 0.0, 100.0, 40.0),
            'b' => new Rect(200.0, 200.0, 100.0, 40.0),
            'far' => new Rect(1000.0, 1000.0, 10.0, 10.0),
        ];
        $lanes = 0;
        $direct = (new \Atelier\Layout\Connection\OrthogonalConnector())->connect($frames['a'], $frames['b']);
        $connection = (new RankRouter())->connect('a', 'b', $frames, 8.0, Direction::TopToBottom, $lanes);

        $this->assertEquals($direct->points, $connection->points);
        $this->assertSame(0, $lanes);
    }

    public function testSideLanesStayClearOfTheNextRank(): void
    {
        $su = 8.0;
        $frames = [];
        foreach (range(0, 6) as $index) {
            $frames['n'.$index] = new Rect(120.0 * $index, 0.0, 100.0, 40.0);
        }
        $frames['below'] = new Rect(0.0, 40.0 + 8.0 * $su, 840.0, 40.0);
        $router = new RankRouter();
        $lanes = 0;

        foreach ([['n0', 'n2'], ['n0', 'n3'], ['n0', 'n4'], ['n0', 'n5'], ['n0', 'n6'], ['n1', 'n6']] as [$from, $to]) {
            $connection = $router->connect($from, $to, $frames, $su, Direction::TopToBottom, $lanes);

            $this->assertFalse($this->crosses($connection, $frames['below']), $from.' to '.$to);
            $this->assertLessThan($frames['below']->y, max(array_map(static fn ($point): float => $point->y, $connection->points)));
        }
        $this->assertSame(6, $lanes);
    }

    public function testAReversedSideLaneStaysClearOfTheRankBeforeIt(): void
    {
        $su = 8.0;
        $frames = [
            'above' => new Rect(0.0, -40.0 - 3.0 * $su, 400.0, 40.0),
            'a' => new Rect(0.0, 0.0, 100.0, 40.0),
            'm' => new Rect(150.0, 0.0, 100.0, 40.0),
            'b' => new Rect(300.0, 0.0, 100.0, 40.0),
        ];
        $lanes = 4;

        $connection = (new RankRouter())->connect('a', 'b', $frames, $su, Direction::BottomToTop, $lanes);

        $this->assertFalse($this->crosses($connection, $frames['above']));
        $this->assertFalse($this->crosses($connection, $frames['m']));
    }
}
