<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Support;

use Atelier\Diagram\Layout\Support\ConnectionLabelArtist;
use Atelier\Diagram\Scene\Style\TextAnchor;
use Atelier\Diagram\Scene\Style\TextStyle;
use Atelier\Diagram\Theme\Theme;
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
}
