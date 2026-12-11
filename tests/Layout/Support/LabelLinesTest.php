<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Support;

use Atelier\Diagram\Layout\Support\LabelLines;
use Atelier\Diagram\Layout\Support\ThemeTextMeasurer;
use Atelier\Diagram\Scene\Style\TextAnchor;
use Atelier\Diagram\Scene\Style\TextStyle;
use Atelier\Layout\Text\FontWeight;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LabelLines::class)]
final class LabelLinesTest extends TestCase
{
    public function testOneLineTakesTheRoomMeasureLineGivesIt(): void
    {
        $measurer = new ThemeTextMeasurer();
        $style = new TextStyle('Helvetica', 14.0, FontWeight::Bold);
        $label = LabelLines::of($measurer, 'Checkout', $style);
        $metrics = $measurer->measureLine('Checkout', 14.0, FontWeight::Bold);

        $this->assertSame(['Checkout'], $label->lines);
        $this->assertSame($metrics->width, $label->width);
        $this->assertEqualsWithDelta($metrics->height, $label->height, 1e-9);

        $nodes = $label->nodes(50.0, 10.0, $style);
        $this->assertCount(1, $nodes);
        $this->assertEqualsWithDelta(10.0 + $metrics->ascent, $nodes[0]->y, 1e-9);
        $this->assertEqualsWithDelta($nodes[0]->y, $label->lastBaseline(10.0), 1e-9);
    }

    public function testBreaksAtNewlinesThenWrapsToTheWidth(): void
    {
        $style = new TextStyle('Helvetica', 10.0, anchor: TextAnchor::Middle);
        $label = LabelLines::of(new ThemeTextMeasurer(), "Front\nEnd of the long road", $style, 60.0);

        $this->assertSame(['Front', 'End of the', 'long road'], $label->lines);
        $this->assertEqualsWithDelta(3 * 1.4 * 10.0, $label->height, 1e-9);

        $nodes = $label->nodes(100.0, 0.0, $style);
        $this->assertSame(['Front', 'End of the', 'long road'], array_map(static fn ($node): string => $node->text, $nodes));
        $this->assertSame([100.0, 100.0, 100.0], array_map(static fn ($node): float => $node->x, $nodes));
        $this->assertEqualsWithDelta(14.0, $nodes[1]->y - $nodes[0]->y, 1e-9);
        $this->assertEqualsWithDelta($nodes[2]->y, $label->lastBaseline(0.0), 1e-9);
    }
}
