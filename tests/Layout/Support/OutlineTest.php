<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Support;

use Atelier\Diagram\Layout\Support\Outline;
use Atelier\Layout\Connection\OrthogonalConnection;
use Atelier\Layout\Connection\Port;
use Atelier\Layout\Connection\PortSide;
use Atelier\Layout\Geometry\Point;
use Atelier\Layout\Geometry\Rect;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Outline::class)]
final class OutlineTest extends TestCase
{
    public function testADiamondLiesFurtherInTheFurtherAPortIsOffTheMiddle(): void
    {
        $frame = new Rect(0.0, 0.0, 40.0, 20.0);

        $this->assertEqualsWithDelta(0.0, Outline::diamond(new Port(new Point(20.0, 0.0), PortSide::Top), $frame), 1e-9);
        $this->assertEqualsWithDelta(5.0, Outline::diamond(new Port(new Point(30.0, 20.0), PortSide::Bottom), $frame), 1e-9);
        $this->assertEqualsWithDelta(10.0, Outline::diamond(new Port(new Point(0.0, 15.0), PortSide::Left), $frame), 1e-9);
    }

    public function testACircleSitsInTheMiddleOfAWideFrame(): void
    {
        $frame = new Rect(0.0, 0.0, 40.0, 20.0);

        // A radius of 10: the sides 10 in, the top and bottom touching.
        $this->assertEqualsWithDelta(10.0, Outline::circle(new Port(new Point(40.0, 10.0), PortSide::Right), $frame), 1e-9);
        $this->assertEqualsWithDelta(10.0 - sqrt(75.0), Outline::circle(new Port(new Point(25.0, 0.0), PortSide::Top), $frame), 1e-9);
        // Beyond the circle, at its widest.
        $this->assertEqualsWithDelta(10.0, Outline::circle(new Port(new Point(35.0, 20.0), PortSide::Bottom), $frame), 1e-9);
    }

    public function testAnEllipseLiesInAsAnArcDoesWhenItsRadiiMatch(): void
    {
        $this->assertEqualsWithDelta(Outline::arc(10.0, 6.0), Outline::ellipse(10.0, 10.0, 6.0), 1e-9);
        $this->assertEqualsWithDelta(2.0, Outline::ellipse(10.0, 5.0, 8.0), 1e-9);
    }

    public function testAClippedConnectionMovesOnlyTheEndsItIsGiven(): void
    {
        $points = [new Point(10.0, 0.0), new Point(10.0, 30.0), new Point(50.0, 30.0)];
        $connection = new OrthogonalConnection(new Port($points[0], PortSide::Bottom), new Port($points[2], PortSide::Left), $points, OrthogonalConnection::segmentsForPoints($points), new Point(10.0, 15.0), new Point(1.0, 0.0));

        $clipped = Outline::clipped($connection, static fn (Port $port): float => 4.0, null);
        $this->assertEquals([new Point(10.0, -4.0), new Point(10.0, 30.0), new Point(50.0, 30.0)], $clipped->points);
        $this->assertSame(PortSide::Bottom, $clipped->start->side);
        $this->assertEquals(new Point(1.0, 0.0), $clipped->tipTangent);

        $clipped = Outline::clipped($connection, null, static fn (Port $port): float => 3.0);
        $this->assertEquals(new Point(53.0, 30.0), $clipped->endPoint());

        $up = [new Point(0.0, 30.0), new Point(0.0, 0.0), new Point(-20.0, 0.0)];
        $clipped = Outline::clipped(new OrthogonalConnection(new Port($up[0], PortSide::Top), new Port($up[2], PortSide::Right), $up, OrthogonalConnection::segmentsForPoints($up), new Point(0.0, 15.0), new Point(-1.0, 0.0)), static fn (Port $port): float => 2.0, static fn (Port $port): float => 5.0);
        $this->assertEquals([new Point(0.0, 32.0), new Point(0.0, 0.0), new Point(-25.0, 0.0)], $clipped->points);
    }
}
