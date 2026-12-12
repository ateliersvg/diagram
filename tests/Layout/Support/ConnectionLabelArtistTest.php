<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Support;

use Atelier\Diagram\Layout\Support\ConnectionLabelArtist;
use Atelier\Diagram\Layout\Support\LabelSpace;
use Atelier\Diagram\Scene\Style\TextAnchor;
use Atelier\Diagram\Scene\Style\TextStyle;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Connection\ConnectionLabelPlacement;
use Atelier\Layout\Connection\OrthogonalConnector;
use Atelier\Layout\Connection\Port;
use Atelier\Layout\Connection\PortSide;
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

    public function testAPlacedLabelMovesBesideItsSegmentWhenTheMiddleIsTaken(): void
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

        // The middle is taken: the label goes left of the line, then right.
        $taken = LabelSpace::of([new Rect(48.0, 115.0, 4.0, 10.0)]);
        $left = $artist->place('label', $connection, $taken, $theme, $style)['frame'];
        $this->assertLessThanOrEqual(50.0, $left->x + $left->width);
        $right = $artist->place('label', $connection, $taken, $theme, $style, ConnectionLabelPlacement::Below)['frame'];
        $this->assertGreaterThanOrEqual(50.0, $right->x);
        $this->assertEquals($left, $artist->place('label', $connection, $taken, $theme, $style, ConnectionLabelPlacement::Above)['frame']);

        // Nowhere free: the preferred spot.
        $full = LabelSpace::of([new Rect(-500.0, -500.0, 1000.0, 1000.0)]);
        $this->assertEquals($free['frame'], $artist->place('label', $connection, $full, $theme, $style)['frame']);
    }
}
