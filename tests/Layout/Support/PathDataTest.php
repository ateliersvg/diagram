<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Support;

use Atelier\Diagram\Layout\Support\PathData;
use Atelier\Layout\Connection\OrthogonalConnection;
use Atelier\Layout\Connection\Port;
use Atelier\Layout\Connection\PortSide;
use Atelier\Layout\Geometry\Point;
use Atelier\Layout\Geometry\Rect;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PathData::class)]
final class PathDataTest extends TestCase
{
    public function testConstructorIsPrivateStaticOnlyHelper(): void
    {
        $class = new \ReflectionClass(PathData::class);
        $constructor = $class->getConstructor();

        $this->assertNotNull($constructor);
        $this->assertTrue($constructor->isPrivate());

        // Invoke the guarded constructor body to confirm it is inert.
        $instance = $class->newInstanceWithoutConstructor();
        $constructor->invoke($instance);
        $this->assertInstanceOf(PathData::class, $instance);
    }

    public function testNumberDropsTrailingZeros(): void
    {
        $this->assertSame('2', PathData::number(2.0));
        $this->assertSame('0', PathData::number(0.0));
        $this->assertSame('2.5', PathData::number(2.5));
        $this->assertSame('-0.5', PathData::number(-0.5));
    }

    public function testNumberRoundsToTwoDecimals(): void
    {
        $this->assertSame('1.23', PathData::number(1.234));
        $this->assertSame('1.24', PathData::number(1.236));
        $this->assertSame('-3.14', PathData::number(-3.14159));
    }

    public function testCubicBuildsMoveAndCurveCommands(): void
    {
        $this->assertSame(
            'M 0 0 C 1 2 3 4 5 6',
            PathData::cubic(0.0, 0.0, 1.0, 2.0, 3.0, 4.0, 5.0, 6.0),
        );
    }

    public function testConnectionBuildsMoveThenLineCommands(): void
    {
        $points = [new Point(0.0, 0.0), new Point(10.0, 0.0), new Point(10.0, 20.0)];
        $connection = new OrthogonalConnection(
            new Port($points[0], PortSide::Right),
            new Port($points[2], PortSide::Bottom),
            $points,
            OrthogonalConnection::segmentsForPoints($points),
            new Point(10.0, 0.0),
            new Point(0.0, 1.0),
        );

        $this->assertSame('M 0 0 L 10 0 L 10 20', PathData::connection($connection));
    }

    /**
     * The pieces a label's halo leaves of a line each start at the halo, so
     * that their dashes start there whole.
     */
    public function testAroundLeavesPiecesDrawnFromTheEndsTowardsTheHalo(): void
    {
        $connection = self::connection([new Point(0.0, 0.0), new Point(100.0, 0.0), new Point(100.0, 50.0)]);

        $this->assertSame(['M 0 0 L 40 0', 'M 100 50 L 100 0 L 60 0'], PathData::around($connection, new Rect(40.0, -5.0, 20.0, 10.0)));
        // Over a corner: the halo takes the ends of both segments.
        $this->assertSame(['M 0 0 L 90 0', 'M 100 50 L 100 10'], PathData::around($connection, new Rect(90.0, -10.0, 20.0, 20.0)));
        // Beside the line, or none: the whole line.
        $this->assertSame(['M 0 0 L 100 0 L 100 50'], PathData::around($connection, new Rect(40.0, 5.0, 20.0, 10.0)));
        $this->assertSame(['M 0 0 L 100 0 L 100 50'], PathData::around($connection, null));
        // Over all of it: the whole line, which the halo then hides.
        $this->assertSame(['M 0 0 L 100 0 L 100 50'], PathData::around($connection, new Rect(-10.0, -10.0, 120.0, 70.0)));
        // Over its start, and crossing it twice.
        $this->assertSame(['M 100 50 L 100 0 L 10 0'], PathData::around($connection, new Rect(-5.0, -5.0, 15.0, 10.0)));
        $bent = self::connection([new Point(0.0, 0.0), new Point(30.0, 0.0), new Point(30.0, 10.0), new Point(0.0, 10.0), new Point(0.0, 40.0)]);
        $this->assertSame(['M 0 0 L 20 0', 'M 25 0 L 30 0 L 30 10 L 25 10', 'M 0 40 L 0 10 L 20 10'], PathData::around($bent, new Rect(20.0, -2.0, 5.0, 14.0)));
    }

    public function testAroundLeavesNoFleckOfADashBesideTheHalo(): void
    {
        $connection = self::connection([new Point(0.0, 0.0), new Point(100.0, 0.0), new Point(100.0, 50.0)]);

        // From the start, 32 long: two whole dashes of 6 and gaps of 4, then
        // a fleck of 2, cut back to the middle of the gap before it; 110 long,
        // ending where a dash would start, cut back too.
        $this->assertSame(['M 0 0 L 28 0', 'M 100 50 L 100 0 L 42 0'], PathData::around($connection, new Rect(32.0, -5.0, 8.0, 10.0), [6.0, 4.0]));
        // Half a dash and more stays; so does a fleck on a stub shorter than the cut.
        $this->assertSame(['M 0 0 L 33 0', 'M 100 50 L 100 0 L 41 0'], PathData::around($connection, new Rect(33.0, -5.0, 8.0, 10.0), [6.0, 4.0]));
        $this->assertSame(['M 0 0 L 98 0', 'M 100 50 L 100 0 L 99 0'], PathData::around($connection, new Rect(98.0, -5.0, 1.0, 10.0), [6.0, 4.0]));
        // Shorter than a dash, or the whole line: as it is.
        $this->assertSame(['M 0 0 L 3 0', 'M 100 50 L 100 0 L 12 0'], PathData::around($connection, new Rect(3.0, -5.0, 7.0, 10.0), [6.0, 4.0]));
        $this->assertSame(['M 0 0 L 100 0 L 100 50'], PathData::around($connection, new Rect(40.0, 5.0, 20.0, 10.0), [6.0, 4.0]));
    }

    public function testJogBesideMovesAHiddenJogPastTheHalo(): void
    {
        // Down, across under the halo, down: the jog goes below the halo,
        // nearer where it was, and the first leg runs through the label.
        $down = self::connection([new Point(10.0, 0.0), new Point(10.0, 50.0), new Point(60.0, 50.0), new Point(60.0, 100.0)]);
        $this->assertSame('M 10 0 L 10 68 L 60 68 L 60 100', PathData::connection(PathData::jogBeside($down, new Rect(0.0, 40.0, 56.0, 20.0), 20.0, 8.0)));
        // The first leg beside the halo: the jog goes above it, the last leg through it.
        $this->assertSame('M 10 0 L 10 32 L 60 32 L 60 100', PathData::connection(PathData::jogBeside($down, new Rect(16.0, 40.0, 60.0, 20.0), 20.0, 8.0)));
        // Across, the same.
        $across = self::connection([new Point(0.0, 10.0), new Point(50.0, 10.0), new Point(50.0, 60.0), new Point(100.0, 60.0)]);
        $this->assertSame('M 0 10 L 32 10 L 32 60 L 100 60', PathData::connection(PathData::jogBeside($across, new Rect(40.0, 16.0, 20.0, 60.0), 20.0, 8.0)));
        // No room before the markers, a jog in sight, a line in two legs
        // or not in three straight ones: unchanged.
        foreach ([
            [$down, new Rect(0.0, 40.0, 56.0, 20.0), 40.0],
            [$down, new Rect(0.0, 0.0, 20.0, 20.0), 20.0],
            [self::connection([new Point(0.0, 0.0), new Point(0.0, 50.0), new Point(40.0, 50.0)]), new Rect(-10.0, 40.0, 60.0, 20.0), 10.0],
            [self::connection([new Point(0.0, 0.0), new Point(50.0, 0.0), new Point(50.0, 50.0), new Point(50.0, 100.0)]), new Rect(30.0, -10.0, 40.0, 70.0), 5.0],
            [self::connection([new Point(0.0, 0.0), new Point(0.0, 50.0), new Point(50.0, 50.0), new Point(100.0, 50.0)]), new Rect(-10.0, 40.0, 70.0, 20.0), 5.0],
        ] as [$connection, $halo, $keep]) {
            $this->assertSame($connection, PathData::jogBeside($connection, $halo, $keep, 8.0));
        }
    }

    /**
     * @param non-empty-list<Point> $points
     */
    private static function connection(array $points): OrthogonalConnection
    {
        return new OrthogonalConnection(
            new Port($points[0], PortSide::Right),
            new Port($points[\count($points) - 1], PortSide::Bottom),
            $points,
            OrthogonalConnection::segmentsForPoints($points),
            $points[1],
            new Point(0.0, 1.0),
        );
    }
}
