<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Graph;

use Atelier\Diagram\Layout\Graph\RankChannels;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RankChannels::class)]
final class RankChannelsTest extends TestCase
{
    public function testAFreeIdealPointIsKept(): void
    {
        $channels = new RankChannels(3, [1 => [[0.0, 10.0]]], [], 4.0);

        $this->assertSame(30.0, $channels->nearest(30.0, 1, 1, 2.0, 0.0, 'a', 'b'));
    }

    public function testABlockedPointMovesToTheNearestFreeOne(): void
    {
        $channels = new RankChannels(3, [1 => [[0.0, 10.0], [40.0, 60.0]], 2 => [[5.0, 20.0]]], [], 4.0);

        // Blocked by the nodes widened by the margin: [-2, 22] across both ranks.
        $this->assertSame(-2.0, $channels->nearest(4.0, 1, 2, 2.0, 0.0, 'a', 'b'));
        $this->assertSame(22.0, $channels->nearest(15.0, 1, 2, 2.0, 0.0, 'a', 'b'));
        // Only rank 1 counts for an edge skipping rank 1 alone.
        $this->assertSame(12.0, $channels->nearest(12.0, 1, 1, 2.0, 0.0, 'a', 'b'));
    }

    public function testOfTwoFreePointsWithinAPixelTheOneFurtherAlongWins(): void
    {
        $channels = new RankChannels(3, [1 => [[0.0, 10.0]]], [], 4.0);

        $this->assertSame(10.0, $channels->nearest(5.4, 1, 1, 0.0, 0.0, 'a', 'b'));
        $this->assertSame(0.0, $channels->nearest(3.0, 1, 1, 0.0, 0.0, 'a', 'b'));
    }

    public function testSpansThatOnlyTouchLeaveThePointTheyShareFree(): void
    {
        $channels = new RankChannels(3, [1 => [[0.0, 10.0], [10.0, 20.0]]], [], 4.0);

        $this->assertSame(10.0, $channels->nearest(9.0, 1, 1, 0.0, 0.0, 'a', 'b'));
    }

    public function testChannelsKeepThePitchAndTheirLabelsApart(): void
    {
        $channels = new RankChannels(6, [], [], 4.0);
        $channels->claim(50.0, 0, 3, 0.0);
        $channels->claim(54.0, 2, 5, 0.0);

        // The two channels pile up into [46, 58] on ranks 2 and 3.
        $this->assertSame(58.0, $channels->nearest(52.0, 2, 2, 0.0, 0.0, 'a', 'b'));
        $this->assertSame(54.0, $channels->nearest(52.0, 0, 0, 0.0, 0.0, 'a', 'b'));
        // A channel holds the rank before its first as well: its leg runs
        // into the gap there.
        $this->assertSame(58.0, $channels->nearest(52.0, 0, 1, 0.0, 0.0, 'a', 'b'));
        // A label of half width 3 keeps 3 more from both.
        $this->assertSame(61.0, $channels->nearest(52.0, 2, 2, 0.0, 3.0, 'a', 'b'));
    }

    public function testAChannelKeepsTheMarginFromTheSpansBesideIt(): void
    {
        $channels = new RankChannels(3, [], [], 4.0);

        $this->assertSame(73.0, $channels->nearest(60.0, 1, 1, 3.0, 0.0, 'a', 'b', [[50.0, 70.0], [10.0, 20.0]]));
        $this->assertSame(60.0, $channels->nearest(60.0, 1, 1, 3.0, 0.0, 'a', 'b'));
    }

    public function testAClusterBlocksTheEdgesThatDoNotJoinTwoOfItsNodes(): void
    {
        $channels = new RankChannels(5, [], [[0.0, 100.0, 1, 2, ['in' => true, 'also' => true]]], 4.0);

        $this->assertSame(102.0, $channels->nearest(60.0, 1, 1, 2.0, 0.0, 'in', 'out'));
        $this->assertSame(60.0, $channels->nearest(60.0, 1, 1, 2.0, 0.0, 'in', 'also'));
        $this->assertSame(60.0, $channels->nearest(60.0, 3, 4, 2.0, 0.0, 'in', 'out'));
    }

    /**
     * The work stays near searches x log(ranks), with edges skipping up to
     * 200 ranks: a search that looked at every rank it skips, or at every
     * span, would take several times more on this chart.
     */
    public function testTheSearchStaysLogarithmicInTheRanks(): void
    {
        $ranks = 256;
        $nodes = [];
        for ($rank = 0; $rank < $ranks; ++$rank) {
            for ($node = 0; $node < 8; ++$node) {
                $nodes[$rank][] = [$node * 100.0 + ($rank % 7) * 3.0, $node * 100.0 + ($rank % 7) * 3.0 + 60.0];
            }
        }
        $channels = new RankChannels($ranks, $nodes, [], 12.0);

        $searches = 0;
        for ($edge = 0; $edge < 1000; ++$edge) {
            $low = ($edge * 37) % ($ranks - 202);
            $high = $low + 1 + ($edge * 11) % 200;
            $at = $channels->nearest(400.0 + ($edge % 9) * 10.0, $low, $high, 12.0, 0.0, 'a', 'b');
            $channels->claim($at, $low, $high, 0.0);
            ++$searches;
        }

        // About 168 000 here; looking at each rank skipped, even once per
        // search, would take more than 400 000.
        $this->assertLessThan(40 * $searches * (int) log($ranks, 2), $channels->probes);
    }
}
