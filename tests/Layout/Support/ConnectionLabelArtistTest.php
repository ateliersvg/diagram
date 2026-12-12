<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Support;

use Atelier\Diagram\Layout\Support\ConnectionLabelArtist;
use Atelier\Diagram\Layout\Support\LabelSpace;
use Atelier\Diagram\Scene\Style\TextAnchor;
use Atelier\Diagram\Scene\Style\TextStyle;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Connection\ConnectionLabelPlacement;
use Atelier\Layout\Connection\OrthogonalConnection;
use Atelier\Layout\Connection\OrthogonalConnector;
use Atelier\Layout\Connection\Port;
use Atelier\Layout\Connection\PortSide;
use Atelier\Layout\Geometry\Point;
use Atelier\Layout\Geometry\Rect;
use Atelier\Layout\Geometry\RectIndex;
use Atelier\Layout\Text\CharWidthTextMeasurer;
use Atelier\Layout\Text\FontWeight;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConnectionLabelArtist::class)]
final class ConnectionLabelArtistTest extends TestCase
{
    public function testTheRoomALabelTakesIsItsHaloAndItsClearance(): void
    {
        $theme = Theme::default();
        $style = new TextStyle($theme->fontFamily, 12.0, FontWeight::Normal, TextAnchor::Middle, $theme->textColor);
        $artist = new ConnectionLabelArtist(new CharWidthTextMeasurer());
        $connection = (new OrthogonalConnector())->connectPorts(
            Port::on(new Rect(0.0, 0.0, 100.0, 40.0), PortSide::Bottom),
            Port::on(new Rect(0.0, 200.0, 100.0, 40.0), PortSide::Top),
        );

        $placed = $artist->placed('a label on two lines at most', $connection, RectIndex::from([]), $theme, $style);
        $room = $artist->room('a label on two lines at most', $theme, $style);

        $this->assertEquals($placed['nodes'], $artist->nodes('a label on two lines at most', $connection, RectIndex::from([]), $theme, $style));
        $this->assertEqualsWithDelta($placed['frame']->width + $theme->spacingUnit, $room->width, 1e-9);
        $this->assertEqualsWithDelta($placed['frame']->height + $theme->spacingUnit, $room->height, 1e-9);
        $this->assertEqualsWithDelta(120.0, $placed['frame']->y + $placed['frame']->height / 2.0, 1e-9);
    }

    public function testAPlacedLabelSlidesAlongThenBesideItsSegmentWhenTheMiddleIsTaken(): void
    {
        $theme = Theme::default();
        $style = new TextStyle($theme->fontFamily, 12.0, FontWeight::Normal, TextAnchor::Middle, $theme->textColor);
        $artist = new ConnectionLabelArtist(new CharWidthTextMeasurer());
        $connection = (new OrthogonalConnector())->connectPorts(
            Port::on(new Rect(0.0, 0.0, 100.0, 40.0), PortSide::Bottom),
            Port::on(new Rect(0.0, 200.0, 100.0, 40.0), PortSide::Top),
        );

        $free = $artist->place('label', $connection, new LabelSpace(), $theme, $style);
        $this->assertEquals($artist->placed('label', $connection, RectIndex::from([]), $theme, $style), $free);

        // The middle is taken: the label slides along the line first.
        $taken = LabelSpace::of([new Rect(48.0, 115.0, 4.0, 10.0)]);
        $along = $artist->place('label', $connection, $taken, $theme, $style)['frame'];
        $this->assertEqualsWithDelta($free['frame']->x, $along->x, 0.01);
        $this->assertNotEqualsWithDelta($free['frame']->y, $along->y, 1.0);

        // The whole line is taken: left of it, then right.
        $line = LabelSpace::of([new Rect(48.0, 40.0, 4.0, 160.0)]);
        $left = $artist->place('label', $connection, $line, $theme, $style)['frame'];
        $this->assertLessThanOrEqual(48.0, $left->x + $left->width);
        $right = $artist->place('label', $connection, $line, $theme, $style, ConnectionLabelPlacement::Below)['frame'];
        $this->assertGreaterThanOrEqual(52.0, $right->x);
        $this->assertEquals($left, $artist->place('label', $connection, $line, $theme, $style, ConnectionLabelPlacement::Above)['frame']);

        // Past the edge of the drawing counts as taken.
        $bounded = (new LabelSpace())->within(new Rect(30.0, 0.0, 100.0, 240.0));
        $this->assertGreaterThanOrEqual(30.0, $artist->place('label', $connection, $bounded, $theme, $style)['frame']->x);

        // Nowhere free: the preferred spot.
        $full = LabelSpace::of([new Rect(-500.0, -500.0, 1000.0, 1000.0)]);
        $this->assertEquals($free['frame'], $artist->place('label', $connection, $full, $theme, $style)['frame']);
    }

    public function testOffBendsALabelKeepsClearOfTheBendsWhenItCan(): void
    {
        $theme = Theme::default();
        $style = new TextStyle($theme->fontFamily, 12.0, FontWeight::Normal, TextAnchor::Middle, $theme->textColor);
        $artist = new ConnectionLabelArtist(new CharWidthTextMeasurer());
        // Down, a short jog across, down: the middle of the line is on the jog.
        $points = [new Point(50.0, 40.0), new Point(50.0, 120.0), new Point(70.0, 120.0), new Point(70.0, 200.0)];
        $connection = new OrthogonalConnection(Port::on(new Rect(0.0, 0.0, 100.0, 40.0), PortSide::Bottom), Port::on(new Rect(20.0, 200.0, 100.0, 40.0), PortSide::Top), $points, OrthogonalConnection::segmentsForPoints($points), $points[1], new Point(0.0, 1.0));

        $onBend = $artist->place('label', $connection, new LabelSpace(), $theme, $style)['frame'];
        $this->assertTrue(self::holds($onBend, $points[1], 0.0) || self::holds($onBend, $points[2], 0.0));
        $clear = $artist->place('label', $connection, new LabelSpace(), $theme, $style, offBends: true)['frame'];
        foreach ([$points[1], $points[2]] as $bend) {
            $this->assertFalse(self::holds($clear, $bend, $theme->spacingUnit));
        }
        // Nowhere clear of them: as without.
        $this->assertEquals($onBend, $artist->place('label', $connection, (new LabelSpace())->within(new Rect(0.0, 100.0, 200.0, 40.0)), $theme, $style, offBends: true)['frame']);
    }

    private static function holds(Rect $rect, Point $point, float $margin): bool
    {
        return $point->x >= $rect->x - $margin && $point->x <= $rect->right() + $margin && $point->y >= $rect->y - $margin && $point->y <= $rect->bottom() + $margin;
    }
}
