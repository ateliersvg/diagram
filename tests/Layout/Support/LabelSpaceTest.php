<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Support;

use Atelier\Diagram\Layout\Support\LabelSpace;
use Atelier\Layout\Geometry\Point;
use Atelier\Layout\Geometry\Rect;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LabelSpace::class)]
final class LabelSpaceTest extends TestCase
{
    public function testARectOverlappingABoxIsNotFreeAndOneTouchingItIs(): void
    {
        $space = LabelSpace::of([new Rect(100.0, 100.0, 50.0, 20.0)], 32.0);

        $this->assertFalse($space->isFree(new Rect(140.0, 110.0, 30.0, 30.0)));
        $this->assertTrue($space->isFree(new Rect(150.0, 100.0, 30.0, 20.0)));
        $this->assertTrue($space->isFree(new Rect(0.0, 0.0, 10.0, 10.0)));
    }

    public function testAnythingReachingPastTheBoundsIsTaken(): void
    {
        $space = (new LabelSpace())->within(new Rect(0.0, 0.0, 100.0, 50.0));

        $this->assertTrue($space->isFree(new Rect(0.0, 0.0, 100.0, 50.0)));
        $this->assertFalse($space->isFree(new Rect(-1.0, 10.0, 20.0, 10.0)));
        $this->assertFalse($space->isFree(new Rect(90.0, 45.0, 20.0, 10.0)));
        $this->assertSame([1, 0, 0], $space->overlaps(new Rect(90.0, 10.0, 20.0, 10.0)));
        $this->assertSame([0, 0, 0], (new LabelSpace())->overlaps(new Rect(-90.0, 10.0, 20.0, 10.0)));
    }

    public function testASegmentBlocksEveryLabelButItsEdgesOwn(): void
    {
        $space = new LabelSpace(32.0);
        $space->addPath([new Point(0.0, 50.0), new Point(200.0, 50.0), new Point(200.0, 300.0)], 3);

        $across = new Rect(190.0, 100.0, 20.0, 10.0);
        $this->assertFalse($space->isFree($across));
        $this->assertTrue($space->isFree($across, 3));
        $this->assertFalse($space->isFree($across, 4));
        // Running along a side is not crossing.
        $this->assertTrue($space->isFree(new Rect(200.0, 100.0, 20.0, 10.0)));
        $this->assertSame([0, 0, 1], $space->overlaps(new Rect(100.0, 40.0, 20.0, 20.0)));
        $this->assertSame([0, 0, 0], $space->overlaps(new Rect(100.0, 40.0, 20.0, 20.0), 3));
    }

    public function testOverlapsCountsBoxesOutlinesAndSegmentsApart(): void
    {
        $space = LabelSpace::of([new Rect(0.0, 0.0, 40.0, 40.0), new Rect(50.0, 0.0, 40.0, 40.0)], 16.0);
        $space->addPath([new Point(45.0, -10.0), new Point(45.0, 100.0)], 0);

        $this->assertSame([2, 0, 1], $space->overlaps(new Rect(30.0, 10.0, 30.0, 10.0)));
        // A frame's outline counts apart, after the boxes.
        $space->addPath([new Point(-10.0, 15.0), new Point(100.0, 15.0)], -1, true);
        $this->assertSame([2, 1, 1], $space->overlaps(new Rect(30.0, 10.0, 30.0, 10.0)));
        $this->assertFalse($space->isFree(new Rect(95.0, 10.0, 4.0, 10.0)));
    }

    /**
     * A query looks at what lies in the cells it touches, not at every
     * box: on a chart of 2 000 boxes and 2 000 labels the tests made stay
     * a few per query, where a scan would make millions.
     */
    public function testAQueryOnlyLooksAtWhatIsNearby(): void
    {
        $space = new LabelSpace(64.0);
        for ($box = 0; $box < 2000; ++$box) {
            $space->add(new Rect(($box % 50) * 120.0, intdiv($box, 50) * 90.0, 80.0, 40.0));
        }
        $free = 0;
        for ($label = 0; $label < 2000; ++$label) {
            $rect = new Rect(($label % 50) * 120.0 + 10.0, intdiv($label, 50) * 90.0 + 50.0, 60.0, 30.0);
            if ($space->isFree($rect)) {
                ++$free;
                $space->add($rect);
            }
        }

        $this->assertSame(2000, $free);
        $this->assertLessThan(20 * 2000, $space->probes);
    }

    public function testALongSegmentIsKeptOnceAndStillSeenAllAlong(): void
    {
        memory_reset_peak_usage();
        $before = memory_get_peak_usage();
        $space = new LabelSpace();
        // Two thousand edges each crossing a page 64 000 wide, then going
        // down 6 400: a grid of 64 px cells would file every one in a
        // thousand cells.
        for ($edge = 0; $edge < 2000; ++$edge) {
            $space->addPath([new Point(0.0, 10.0 * $edge), new Point(64000.0, 10.0 * $edge), new Point(64000.0, 10.0 * $edge + 6400.0)], $edge);
        }
        $this->assertLessThan(8_000_000, memory_get_peak_usage() - $before);

        // Across the page, down it, and in a cell of its own.
        $this->assertFalse($space->isFree(new Rect(40000.0, 5.0, 10.0, 10.0)));
        $this->assertFalse($space->isFree(new Rect(63995.0, 20000.0, 10.0, 10.0)));
        $this->assertTrue($space->isFree(new Rect(40000.0, 1.0, 10.0, 8.0)));
        $this->assertTrue($space->isFree(new Rect(40000.0, 1.0, 10.0, 8.0), 0));
        $space->addPath([new Point(5.0, 30000.0), new Point(5.0, 30010.0)], 9999);
        $this->assertFalse($space->isFree(new Rect(0.0, 30000.0, 10.0, 10.0)));
        $this->assertTrue($space->isFree(new Rect(0.0, 30000.0, 10.0, 10.0), 9999));
    }
}
