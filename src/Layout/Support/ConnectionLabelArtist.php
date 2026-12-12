<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Support;

use Atelier\Diagram\Scene\NodeInterface;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\Style\ShapeStyle;
use Atelier\Diagram\Scene\Style\TextStyle;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Alignment;
use Atelier\Layout\Connection\ConnectionLabel;
use Atelier\Layout\Connection\ConnectionLabelPlacement;
use Atelier\Layout\Connection\ConnectionSegment;
use Atelier\Layout\Connection\OrthogonalConnection;
use Atelier\Layout\Element\TextBlock;
use Atelier\Layout\Geometry\Insets;
use Atelier\Layout\Geometry\Point;
use Atelier\Layout\Geometry\Rect;
use Atelier\Layout\Geometry\RectIndex;
use Atelier\Layout\Geometry\Size;
use Atelier\Layout\LayoutContext;
use Atelier\Layout\Text\TextBlockMetrics;
use Atelier\Layout\Text\TextMeasurerInterface;

/**
 * Places connection labels uniformly across layout engines.
 *
 * Connection labels are rendered as a small background halo plus centered text.
 * Engines provide the connection, avoid index, and text style; this artist owns
 * the shared padding, baseline, and corner-radius policy.
 *
 * @internal
 */
final readonly class ConnectionLabelArtist
{
    private const float HORIZONTAL_PADDING_UNITS = 0.75;

    private const float VERTICAL_PADDING_UNITS = 0.35;

    private const float AVOID_PADDING_UNITS = 0.5;

    private const float CORNER_RADIUS_UNITS = 0.45;

    private const float MAX_WIDTH_UNITS = 12.0;

    /** Where along a segment a label is tried, as a share of its length: the middle first. */
    private const array ALONG = [0.5, 0.3, 0.7, 0.15, 0.85];

    private const float LINE_HEIGHT = 1.5;

    /** Browser system-font metrics are wider than CharWidthTextMeasurer. */
    private const float TEXT_WIDTH_SAFETY_FACTOR = 1.3;

    public function __construct(
        private TextMeasurerInterface $textMeasurer,
    ) {
    }

    /**
     * Room a label takes, its clearance included: what a layout must leave
     * free for it.
     */
    public function room(string $text, Theme $theme, TextStyle $textStyle): Size
    {
        $unit = $theme->spacingUnit;
        $metrics = $this->textMeasurer->wrap($text, self::MAX_WIDTH_UNITS * $unit, $textStyle->fontSize, self::LINE_HEIGHT, true, $textStyle->fontWeight);
        $padding = 2.0 * self::AVOID_PADDING_UNITS * $unit;

        return new Size(
            min(self::MAX_WIDTH_UNITS * $unit, $metrics->width) * self::TEXT_WIDTH_SAFETY_FACTOR + 2.0 * self::HORIZONTAL_PADDING_UNITS * $unit + $padding,
            $metrics->height + 2.0 * self::VERTICAL_PADDING_UNITS * $unit + $padding,
        );
    }

    /**
     * @return list<NodeInterface>
     */
    public function nodes(
        string $text,
        OrthogonalConnection $connection,
        RectIndex $avoidIndex,
        Theme $theme,
        TextStyle $textStyle,
        ConnectionLabelPlacement $placement = ConnectionLabelPlacement::Centered,
    ): array {
        return $this->placed($text, $connection, $avoidIndex, $theme, $textStyle, $placement)['nodes'];
    }

    /**
     * The label's halo and text, and the frame of the halo.
     *
     * @return array{frame: Rect, nodes: list<NodeInterface>}
     */
    public function placed(
        string $text,
        OrthogonalConnection $connection,
        RectIndex $avoidIndex,
        Theme $theme,
        TextStyle $textStyle,
        ConnectionLabelPlacement $placement = ConnectionLabelPlacement::Centered,
    ): array {
        $unit = $theme->spacingUnit;
        [$size, $metrics, $safeTextWidth] = $this->measured($text, $unit, $textStyle);
        $placedLabel = ConnectionLabel::for($connection)
            ->size($size)
            ->padding(Insets::all(self::AVOID_PADDING_UNITS * $unit))
            ->placement($placement)
            ->avoid($avoidIndex)
            ->place();

        return $this->drawn($text, $placedLabel->frame, $metrics, $safeTextWidth, $theme, $textStyle);
    }

    /**
     * The label's halo and text, and the frame of the halo, placed clear of
     * what the space holds but the segments of the label's own edge. The
     * frame does not join the space: the caller adds it once kept. A halo
     * in one of the $grounds, areas filled in another colour than the page
     * such as a cluster, takes the colour of the innermost holding it.
     * With $offBends, a free spot that hides no bend of the edge comes
     * first: a line cut at its label then reads as one on either side.
     *
     * @param list<array{0: Rect, 1: string}> $grounds innermost last
     *
     * @return array{frame: Rect, nodes: list<NodeInterface>}
     */
    public function place(
        string $text,
        OrthogonalConnection $connection,
        LabelSpace $space,
        Theme $theme,
        TextStyle $textStyle,
        ConnectionLabelPlacement $placement = ConnectionLabelPlacement::Centered,
        ?int $owner = null,
        array $grounds = [],
        bool $offBends = false,
    ): array {
        $unit = $theme->spacingUnit;
        [$size, $metrics, $safeTextWidth] = $this->measured($text, $unit, $textStyle);
        $padding = self::AVOID_PADDING_UNITS * $unit;
        $bends = $offBends ? \array_slice($connection->points, 1, -1) : [];
        $order = match ($placement) {
            ConnectionLabelPlacement::Above => [ConnectionLabelPlacement::Above, ConnectionLabelPlacement::Centered, ConnectionLabelPlacement::Below],
            ConnectionLabelPlacement::Below => [ConnectionLabelPlacement::Below, ConnectionLabelPlacement::Centered, ConnectionLabelPlacement::Above],
            default => [ConnectionLabelPlacement::Centered, ConnectionLabelPlacement::Above, ConnectionLabelPlacement::Below],
        };
        // The middle of the middle segment first, then further along it,
        // over the line, then beside it; then the other segments, nearest
        // the middle first. Nowhere free: the spot that covers the fewest boxes,
        // then the fewest segments.
        $middle = intdiv(\count($connection->segments), 2);
        $segments = [$middle];
        for ($step = 1; \count($segments) < \count($connection->segments); ++$step) {
            foreach ([$middle + $step, $middle - $step] as $index) {
                if (isset($connection->segments[$index])) {
                    $segments[] = $index;
                }
            }
        }
        $candidates = [];
        foreach ([] === $bends ? [false] : [true, false] as $clearOfBends) {
            foreach ($segments as $index) {
                foreach ($order as $candidate) {
                    foreach (self::ALONG as $along) {
                        $frame = self::frameOn($connection->segmentAt($index), $candidate, $size, $padding, $along);
                        if ($space->isFree($frame, $owner) && !($clearOfBends && self::hidesAny($frame, $bends, $unit))) {
                            return $this->drawn($text, $frame, $metrics, $safeTextWidth, $theme, $textStyle, $grounds);
                        }
                        $candidates[] = $frame;
                    }
                }
            }
        }
        $best = [[\PHP_INT_MAX, \PHP_INT_MAX, \PHP_INT_MAX], self::frameOn($connection->segmentAt($middle), $order[0], $size, $padding)];
        foreach ($candidates as $frame) {
            $cost = $space->overlaps($frame, $owner);
            if ($cost < $best[0]) {
                $best = [$cost, $frame];
            }
        }

        return $this->drawn($text, $best[1], $metrics, $safeTextWidth, $theme, $textStyle, $grounds);
    }

    /**
     * Whether $frame, grown by a spacing unit, holds one of $points.
     *
     * @param list<Point> $points
     */
    private static function hidesAny(Rect $frame, array $points, float $unit): bool
    {
        foreach ($points as $point) {
            if ($point->x > $frame->x - $unit && $point->x < $frame->right() + $unit && $point->y > $frame->y - $unit && $point->y < $frame->bottom() + $unit) {
                return true;
            }
        }

        return false;
    }

    /**
     * The halo's size, the text's metrics and the width kept for the text.
     *
     * @return array{0: Size, 1: TextBlockMetrics, 2: float}
     */
    private function measured(string $text, float $unit, TextStyle $textStyle): array
    {
        $maxTextWidth = self::MAX_WIDTH_UNITS * $unit;
        $metrics = $this->textMeasurer->wrap($text, $maxTextWidth, $textStyle->fontSize, self::LINE_HEIGHT, true, $textStyle->fontWeight);
        $safeTextWidth = min($maxTextWidth * self::TEXT_WIDTH_SAFETY_FACTOR, $metrics->width * self::TEXT_WIDTH_SAFETY_FACTOR);

        return [
            new Size($safeTextWidth + 2.0 * self::HORIZONTAL_PADDING_UNITS * $unit, $metrics->height + 2.0 * self::VERTICAL_PADDING_UNITS * $unit),
            $metrics,
            $safeTextWidth,
        ];
    }

    /**
     * The halo on a segment, $along the way from its start: over it, or
     * beside it, above or left of it for Above, below or right of it for
     * Below.
     */
    private static function frameOn(ConnectionSegment $segment, ConnectionLabelPlacement $placement, Size $size, float $padding, float $along = 0.5): Rect
    {
        $x = $segment->start->x + $along * ($segment->end->x - $segment->start->x);
        $y = $segment->start->y + $along * ($segment->end->y - $segment->start->y);
        $side = match ($placement) {
            ConnectionLabelPlacement::Above => -1.0,
            ConnectionLabelPlacement::Below => 1.0,
            default => 0.0,
        };
        if ($segment->isHorizontal()) {
            $y += $side * ($padding + $size->height / 2.0);
        } else {
            $x += $side * ($padding + $size->width / 2.0);
        }

        return new Rect($x - $size->width / 2.0, $y - $size->height / 2.0, $size->width, $size->height);
    }

    /**
     * @param list<array{0: Rect, 1: string}> $grounds innermost last
     *
     * @return array{frame: Rect, nodes: list<NodeInterface>}
     */
    private function drawn(string $text, Rect $frame, TextBlockMetrics $metrics, float $safeTextWidth, Theme $theme, TextStyle $textStyle, array $grounds = []): array
    {
        $fill = $theme->backgroundColor;
        [$cx, $cy] = [$frame->x + $frame->width / 2.0, $frame->y + $frame->height / 2.0];
        foreach ($grounds as [$area, $color]) {
            if ($cx >= $area->x && $cx <= $area->right() && $cy >= $area->y && $cy <= $area->bottom()) {
                $fill = $color;
            }
        }
        $unit = $theme->spacingUnit;
        $textFrame = new Rect(
            $frame->x + self::HORIZONTAL_PADDING_UNITS * $unit,
            $frame->y + self::VERTICAL_PADDING_UNITS * $unit,
            $safeTextWidth,
            $metrics->height,
        );
        $layout = TextBlock::of('connection.label', $text, $textStyle->fontSize)
            ->weight($textStyle->fontWeight)
            ->lineHeight(self::LINE_HEIGHT)
            ->breakWords()
            ->align(Alignment::Center, Alignment::Center)
            ->layout(new LayoutContext(textMeasurer: $this->textMeasurer), $textFrame);

        $nodes = [
            new RectNode(
                $frame->x,
                $frame->y,
                $frame->width,
                $frame->height,
                new ShapeStyle(fill: $fill, opacity: 0.96),
                cornerRadius: self::CORNER_RADIUS_UNITS * $unit,
            ),
        ];
        foreach ($layout->lines as $line) {
            $nodes[] = new TextNode(
                $line->frame->x + $line->frame->width / 2.0,
                $line->baseline,
                $line->text,
                $textStyle,
            );
        }

        return ['frame' => $frame, 'nodes' => $nodes];
    }
}
