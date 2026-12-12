<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Support;

use Atelier\Diagram\Layout\Support\ThemeTextMeasurer;
use Atelier\Diagram\Scene\GroupNode;
use Atelier\Diagram\Scene\NodeInterface;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\Style\TextAnchor;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Layout\Geometry\Rect;

/**
 * Reads boxes and orthogonal paths back from a scene, to check that edges
 * and labels keep clear of the boxes.
 */
trait SceneGeometry
{
    /**
     * Points of an orthogonal path drawn as `M x y L x y …`, a corner
     * rounded with `Q` read as the corner itself.
     *
     * @return list<array{0: float, 1: float}>
     */
    private static function pathPoints(PathNode $path): array
    {
        preg_match_all('/[MLQ] (-?[\d.]+) (-?[\d.]+)/', $path->data, $matches, \PREG_SET_ORDER);

        return array_map(static fn (array $match): array => [(float) $match[1], (float) $match[2]], $matches);
    }

    /**
     * The smallest box drawn around the anchor of the first text reading
     * $text, with the body under it when that is a header band.
     */
    private static function boxOf(Scene $scene, string $text): Rect
    {
        $anchor = null;
        foreach ($scene->nodes as $node) {
            if ($node instanceof TextNode && $text === $node->text) {
                $anchor = $node;
                break;
            }
        }
        self::assertNotNull($anchor, \sprintf('No text "%s".', $text));
        $best = null;
        foreach ($scene->nodes as $node) {
            if ($node instanceof RectNode && $node->x <= $anchor->x && $anchor->x <= $node->x + $node->width && $node->y <= $anchor->y && $anchor->y <= $node->y + $node->height
                && (null === $best || $node->width * $node->height < $best->width * $best->height)) {
                $best = new Rect($node->x, $node->y, $node->width, $node->height);
            }
        }
        self::assertNotNull($best, \sprintf('No box around "%s".', $text));
        // A header band: the box is the tallest drawn from the same top
        // corner, as wide.
        foreach ($scene->nodes as $node) {
            if ($node instanceof RectNode && abs($node->x - $best->x) < 0.01 && abs($node->y - $best->y) < 0.01 && abs($node->width - $best->width) < 0.01 && $node->height > $best->height) {
                $best = new Rect($node->x, $node->y, $node->width, $node->height);
            }
        }

        return $best;
    }

    /**
     * The box the first text reading $text takes, measured as it is drawn.
     */
    private static function textFrame(Scene $scene, string $text): Rect
    {
        foreach ($scene->nodes as $node) {
            if ($node instanceof TextNode && $text === $node->text) {
                $metrics = (new ThemeTextMeasurer())->measureLine($text, $node->style->fontSize, $node->style->fontWeight);
                $left = match ($node->style->anchor) {
                    TextAnchor::Start => $node->x,
                    TextAnchor::Middle => $node->x - $metrics->width / 2.0,
                    TextAnchor::End => $node->x - $metrics->width,
                };

                return new Rect($left, $node->y - $metrics->ascent, $metrics->width, $metrics->height);
            }
        }
        self::fail(\sprintf('No text "%s".', $text));
    }

    /**
     * The rects and paths of a scene with those in groups moved by their
     * group's translation, as drawn.
     *
     * @param list<NodeInterface> $nodes
     *
     * @return list<NodeInterface>
     */
    private static function flattened(array $nodes, float $dx = 0.0, float $dy = 0.0): array
    {
        $flat = [];
        foreach ($nodes as $node) {
            if ($node instanceof GroupNode) {
                $flat = [...$flat, ...self::flattened($node->children, $dx + $node->translateX, $dy + $node->translateY)];
            } elseif ($node instanceof RectNode) {
                $flat[] = new RectNode($node->x + $dx, $node->y + $dy, $node->width, $node->height, $node->style, $node->cornerRadius);
            } elseif ($node instanceof PathNode) {
                $flat[] = new PathNode((string) preg_replace_callback('/(-?[\d.]+) (-?[\d.]+)/', static fn (array $pair): string => ((float) $pair[1] + $dx).' '.((float) $pair[2] + $dy), $node->data), $node->style);
            } else {
                $flat[] = $node;
            }
        }

        return $flat;
    }

    /**
     * @param list<NodeInterface> $nodes
     *
     * @return list<PathNode>
     */
    private static function paths(array $nodes, ?string $stroke = null): array
    {
        return array_values(array_filter($nodes, static fn (NodeInterface $node): bool => $node instanceof PathNode && null !== $node->style->stroke && (null === $stroke || $stroke === $node->style->stroke) && null === $node->style->fill));
    }

    /**
     * No segment of any path runs through the inside of any box; touching a
     * border, as an end does, is fine.
     *
     * @param list<PathNode> $paths
     * @param list<Rect>     $boxes
     */
    private static function assertPathsClearOf(array $paths, array $boxes): void
    {
        foreach ($paths as $path) {
            $points = self::pathPoints($path);
            for ($i = 1, $count = \count($points); $i < $count; ++$i) {
                [$x1, $y1] = $points[$i - 1];
                [$x2, $y2] = $points[$i];
                foreach ($boxes as $box) {
                    $inside = min($x1, $x2) < $box->x + $box->width - 0.5 && max($x1, $x2) > $box->x + 0.5
                        && min($y1, $y2) < $box->y + $box->height - 0.5 && max($y1, $y2) > $box->y + 0.5;
                    self::assertFalse($inside, \sprintf('Segment %s,%s to %s,%s runs through the box at %s,%s.', $x1, $y1, $x2, $y2, $box->x, $box->y));
                }
            }
        }
    }

    /**
     * @param list<Rect> $boxes
     */
    private static function assertClearOf(Rect $frame, array $boxes): void
    {
        foreach ($boxes as $box) {
            self::assertFalse($frame->x + $frame->width > $box->x + 0.5 && $box->x + $box->width > $frame->x + 0.5 && $frame->y + $frame->height > $box->y + 0.5 && $box->y + $box->height > $frame->y + 0.5, \sprintf('The frame at %s,%s covers the box at %s,%s.', $frame->x, $frame->y, $box->x, $box->y));
        }
    }

    /**
     * No two paths run along the same stretch: segments of two paths
     * closer than a stroke's width side by side overlap by no more than a
     * point.
     *
     * @param list<PathNode> $paths
     */
    private static function assertNoSharedStretch(array $paths): void
    {
        $segments = [];
        foreach ($paths as $index => $path) {
            $points = self::pathPoints($path);
            for ($i = 1, $count = \count($points); $i < $count; ++$i) {
                $segments[] = [$index, $points[$i - 1], $points[$i]];
            }
        }
        foreach ($segments as $a => [$pathA, [$ax1, $ay1], [$ax2, $ay2]]) {
            foreach ($segments as $b => [$pathB, [$bx1, $by1], [$bx2, $by2]]) {
                if ($b <= $a || $pathA === $pathB) {
                    continue;
                }
                $vertical = abs($ax1 - $ax2) < 0.01 && abs($bx1 - $bx2) < 0.01 && abs($ax1 - $bx1) < 1.5;
                $horizontal = abs($ay1 - $ay2) < 0.01 && abs($by1 - $by2) < 0.01 && abs($ay1 - $by1) < 1.5;
                $shared = $vertical
                    ? min(max($ay1, $ay2), max($by1, $by2)) - max(min($ay1, $ay2), min($by1, $by2))
                    : ($horizontal ? min(max($ax1, $ax2), max($bx1, $bx2)) - max(min($ax1, $ax2), min($bx1, $bx2)) : 0.0);
                self::assertLessThan(1.0, $shared, \sprintf('Two paths share the stretch from %s,%s to %s,%s.', $ax1, $ay1, $ax2, $ay2));
            }
        }
    }
}
