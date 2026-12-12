<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Graph;

use Atelier\Diagram\Layout\Graph\RankPlacement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RankPlacement::class)]
final class RankPlacementTest extends TestCase
{
    public function testChildrenSitUnderTheirParentEachWithItsOwnSize(): void
    {
        $centres = RankPlacement::centres([['P'], ['A', 'B']], ['P' => 100.0, 'A' => 40.0, 'B' => 60.0], [['P', 'A'], ['P', 'B']], 10.0);

        $this->assertEqualsWithDelta($centres['P'], ($centres['A'] + $centres['B']) / 2.0, 1e-9);
        $this->assertEqualsWithDelta(20.0 + 10.0 + 30.0, $centres['B'] - $centres['A'], 1e-9);
    }

    public function testTheNearestEdgeOfAnyNodeIsAtZero(): void
    {
        $sizes = ['P' => 100.0, 'A' => 40.0, 'B' => 60.0, 'C' => 300.0];
        $centres = RankPlacement::centres([['P'], ['A', 'B'], ['C']], $sizes, [['P', 'A'], ['P', 'B'], ['B', 'C']], 10.0);

        $this->assertEqualsWithDelta(0.0, min(array_map(static fn (string $id): float => $centres[$id] - $sizes[$id] / 2.0, ['P', 'A', 'B', 'C'])), 1e-9);
    }

    public function testARankKeepsItsOrderAndGapsWhenItsNodesWantToSwap(): void
    {
        // A is drawn first but its parent is on the right: the rank stays
        // A, B, as close to the parents as the gap allows.
        $centres = RankPlacement::centres([['X', 'Y'], ['A', 'B']], ['X' => 50.0, 'Y' => 50.0, 'A' => 50.0, 'B' => 50.0], [['Y', 'A'], ['X', 'B']], 10.0);

        $this->assertEqualsWithDelta(60.0, $centres['B'] - $centres['A'], 1e-9);
        $this->assertEqualsWithDelta(($centres['X'] + $centres['Y']) / 2.0, ($centres['A'] + $centres['B']) / 2.0, 1e-9);
    }

    public function testANodeWithSeveralParentsSitsAtTheirMedian(): void
    {
        $sizes = ['P1' => 40.0, 'P2' => 40.0, 'P3' => 40.0, 'C' => 40.0, 'D' => 40.0];
        $three = RankPlacement::centres([['P1', 'P2', 'P3'], ['C']], $sizes, [['P1', 'C'], ['P2', 'C'], ['P3', 'C']], 10.0);
        $two = RankPlacement::centres([['P1', 'P2', 'P3'], ['D']], $sizes, [['P1', 'D'], ['P3', 'D']], 10.0);

        $this->assertEqualsWithDelta($three['P2'], $three['C'], 1e-9);
        $this->assertEqualsWithDelta(($two['P1'] + $two['P3']) / 2.0, $two['D'], 1e-9);
    }

    public function testAFollowerKeepsToItsLeaderWithoutPullingItAndMakesWay(): void
    {
        // N is a note before S, in the rank of S's parent P: S stays under
        // P, and N, competing with P for the same place, is the one moved.
        $sizes = ['P' => 40.0, 'N' => 40.0, 'S' => 40.0, 'M' => 40.0];
        $centres = RankPlacement::centres([['P', 'N'], ['S']], $sizes, [['P', 'S'], ['N', 'S']], 10.0, leaders: ['N' => 'S']);

        $this->assertEqualsWithDelta($centres['P'], $centres['S'], 0.5);
        $this->assertEqualsWithDelta(50.0, $centres['N'] - $centres['P'], 1e-9);

        // Where both want one place, the follower is the one that moves.
        $alone = RankPlacement::centres([['M', 'P'], ['S', 'N']], $sizes, [['P', 'S'], ['M', 'S'], ['S', 'N']], 10.0, leaders: ['N' => 'S']);
        $this->assertEqualsWithDelta($alone['S'] + 50.0, $alone['N'], 1e-9);
    }

    public function testAParentMovesOverItsOnlyChild(): void
    {
        // R's only child is the last of three; the sweep back up brings R
        // over it.
        $centres = RankPlacement::centres([['R'], ['A', 'B', 'C']], ['R' => 40.0, 'A' => 40.0, 'B' => 40.0, 'C' => 40.0], [['R', 'C'], ['A', 'B']], 10.0);

        $this->assertEqualsWithDelta($centres['C'], $centres['R'], 1e-9);
        $this->assertLessThan($centres['B'], $centres['A']);
    }
}
