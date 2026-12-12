<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Support;

use Atelier\Diagram\Layout\Support\RectBuckets;
use Atelier\Layout\Geometry\Point;
use Atelier\Layout\Geometry\Rect;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RectBuckets::class)]
final class RectBucketsTest extends TestCase
{
    public function testFindsTheRectanglesNearASegmentInTheOrderGiven(): void
    {
        $buckets = RectBuckets::of(['b' => new Rect(100, 0, 20, 20), 'a' => new Rect(0, 0, 20, 20), 'far' => new Rect(500, 500, 20, 20)], 50.0);

        $this->assertSame(['b', 'a'], $buckets->near(new Point(10, 10), new Point(110, 10)));
        $this->assertSame([], $buckets->near(new Point(300, 300), new Point(310, 300)));
        $this->assertSame(['far'], $buckets->near(new Point(300, 490), new Point(470, 490), 40.0));
        $this->assertEquals(new Rect(500, 500, 20, 20), $buckets->rect('far'));
    }

    public function testAShortSegmentReadsAFewRectanglesOfAThousand(): void
    {
        // A grid of 1000 rectangles: a question about one gap reads its neighbours only.
        $rects = [];
        for ($i = 0; $i < 1000; ++$i) {
            $rects[] = new Rect(($i % 40) * 30.0, intdiv($i, 40) * 30.0, 20.0, 20.0);
        }
        $buckets = RectBuckets::of($rects, 60.0);

        $near = $buckets->near(new Point(305, 305), new Point(325, 305));
        $this->assertContains(40 * 10 + 10, $near);
        $this->assertLessThanOrEqual(16, \count($near));
    }

    public function testASlantedSegmentReadsABandOfRectanglesNotItsWholeBox(): void
    {
        // 40 x 40 rectangles: the diagonal's box holds all 1600, the band along it a few per column.
        $rects = [];
        for ($i = 0; $i < 1600; ++$i) {
            $rects[] = new Rect(($i % 40) * 30.0, intdiv($i, 40) * 30.0, 20.0, 20.0);
        }
        $buckets = RectBuckets::of($rects, 60.0);

        $near = $buckets->near(new Point(10, 10), new Point(1180, 1180), 5.0);
        foreach (range(0, 39) as $n) {
            $this->assertContains(41 * $n, $near);
        }
        $this->assertNotContains(39, $near);
        $this->assertLessThanOrEqual(40 * 12, \count($near));
        // Straight down, a column of buckets.
        $this->assertLessThanOrEqual(80, \count($buckets->near(new Point(605, 0), new Point(605, 1190))));
    }
}
