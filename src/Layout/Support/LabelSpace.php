<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Support;

use Atelier\Layout\Geometry\Point;
use Atelier\Layout\Geometry\Rect;

/**
 * What a label must keep clear of: boxes, and the segments of edges, kept
 * in a grid of square cells so that a query only looks at what lies in the
 * cells it touches. A segment across or along the page is kept once, in
 * the row or column of cells it runs through, however long it is. Built
 * once for a diagram; each label placed joins it.
 *
 * Touching is not overlapping: a rect that only shares an edge with a box,
 * or a segment that runs along a rect's side, is free.
 *
 * @internal
 */
final class LabelSpace
{
    /** Tests made against stored items, counted to keep the cost in check. */
    public int $probes = 0;

    private ?Rect $bounds = null;

    /**
     * Boxes, then segments as degenerate boxes, by item.
     *
     * @var list<Rect>
     */
    private array $items = [];

    /**
     * Edge each segment belongs to, by item; null for a box.
     *
     * @var list<int|null>
     */
    private array $owners = [];

    /**
     * Segments of outlines, such as a boundary's frame, by item.
     *
     * @var array<int, true>
     */
    private array $outlines = [];

    /**
     * Items whose box touches each cell.
     *
     * @var array<int, array<int, list<int>>>
     */
    private array $cells = [];

    /**
     * Segments across the page, by the row of cells they run through.
     *
     * @var array<int, list<int>>
     */
    private array $rows = [];

    /**
     * Segments down the page, by the column of cells they run through.
     *
     * @var array<int, list<int>>
     */
    private array $columns = [];

    public function __construct(
        private readonly float $cell = 64.0,
    ) {
    }

    /**
     * @param iterable<Rect> $rects
     */
    public static function of(iterable $rects, float $cell = 64.0): self
    {
        $space = new self($cell);
        foreach ($rects as $rect) {
            $space->add($rect);
        }

        return $space;
    }

    public function add(Rect $rect, ?int $owner = null): void
    {
        $item = \count($this->items);
        $this->items[] = $rect;
        $this->owners[] = $owner;
        [$left, $top, $right, $bottom] = $this->span($rect);
        if (0.0 === $rect->height && $right > $left) {
            $this->rows[$top][] = $item;

            return;
        }
        if (0.0 === $rect->width && $bottom > $top) {
            $this->columns[$left][] = $item;

            return;
        }
        for ($column = $left; $column <= $right; ++$column) {
            for ($row = $top; $row <= $bottom; ++$row) {
                $this->cells[$column][$row][] = $item;
            }
        }
    }

    /**
     * The segments of an edge's path, which the edge's own label may cover;
     * or, as an $outline, of a frame around other things, which a label
     * with nowhere free to go covers after an edge, not before.
     *
     * @param list<Point> $points
     */
    public function addPath(array $points, int $owner, bool $outline = false): void
    {
        for ($index = 1; $index < \count($points); ++$index) {
            [$start, $end] = [$points[$index - 1], $points[$index]];
            if ($outline) {
                $this->outlines[\count($this->items)] = true;
            }
            $this->add(new Rect(min($start->x, $end->x), min($start->y, $end->y), abs($end->x - $start->x), abs($end->y - $start->y)), $owner);
        }
    }

    /**
     * Whether nothing but the segments of $owner's edge overlaps the rect.
     */
    public function isFree(Rect $rect, ?int $owner = null): bool
    {
        return $this->inside($rect) && [] === $this->overlapping($rect, $owner, true);
    }

    /**
     * Keeps what is placed inside $bounds: anything reaching past them
     * counts as covering a box.
     */
    public function within(Rect $bounds): self
    {
        $this->bounds = $bounds;

        return $this;
    }

    private function inside(Rect $rect): bool
    {
        return null === $this->bounds || ($rect->x >= $this->bounds->x && $rect->y >= $this->bounds->y && $rect->x + $rect->width <= $this->bounds->x + $this->bounds->width && $rect->y + $rect->height <= $this->bounds->y + $this->bounds->height);
    }

    /**
     * What overlaps the rect, the segments of $owner's edge aside: how many
     * boxes, how many segments of outlines, and how many other segments.
     *
     * @return array{0: int, 1: int, 2: int}
     */
    public function overlaps(Rect $rect, ?int $owner = null): array
    {
        $boxes = $this->inside($rect) ? 0 : 1;
        $outlines = $segments = 0;
        foreach ($this->overlapping($rect, $owner, false) as $item) {
            if (null === $this->owners[$item]) {
                ++$boxes;
            } elseif (isset($this->outlines[$item])) {
                ++$outlines;
            } else {
                ++$segments;
            }
        }

        return [$boxes, $outlines, $segments];
    }

    /**
     * @return list<int>
     */
    private function overlapping(Rect $rect, ?int $owner, bool $first): array
    {
        [$left, $top, $right, $bottom] = $this->span($rect);
        $lists = [];
        for ($column = $left; $column <= $right; ++$column) {
            for ($row = $top; $row <= $bottom; ++$row) {
                $lists[] = $this->cells[$column][$row] ?? [];
            }
            $lists[] = $this->columns[$column] ?? [];
        }
        for ($row = $top; $row <= $bottom; ++$row) {
            $lists[] = $this->rows[$row] ?? [];
        }
        $seen = [];
        $hits = [];
        foreach ($lists as $items) {
            foreach ($items as $item) {
                if (isset($seen[$item]) || (null !== $owner && $owner === $this->owners[$item])) {
                    continue;
                }
                $seen[$item] = true;
                ++$this->probes;
                if (self::overlap($this->items[$item], $rect)) {
                    $hits[] = $item;
                    if ($first) {
                        return $hits;
                    }
                }
            }
        }

        return $hits;
    }

    /**
     * Whether a box, or a segment kept as a box with no width or no height,
     * reaches into the rect's interior.
     */
    private static function overlap(Rect $item, Rect $rect): bool
    {
        return $item->x < $rect->x + $rect->width
            && $item->x + $item->width > $rect->x
            && $item->y < $rect->y + $rect->height
            && $item->y + $item->height > $rect->y;
    }

    /**
     * @return array{0: int, 1: int, 2: int, 3: int} first and last column, first and last row
     */
    private function span(Rect $rect): array
    {
        return [
            (int) floor($rect->x / $this->cell),
            (int) floor($rect->y / $this->cell),
            (int) floor(($rect->x + $rect->width) / $this->cell),
            (int) floor(($rect->y + $rect->height) / $this->cell),
        ];
    }
}
