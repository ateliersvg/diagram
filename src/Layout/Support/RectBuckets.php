<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Support;

use Atelier\Layout\Geometry\Point;
use Atelier\Layout\Geometry\Rect;

/**
 * Rectangles sorted into square buckets, so that a question about a
 * segment reads only the rectangles of the buckets its box touches, not
 * every rectangle of the diagram.
 *
 * @internal
 */
final readonly class RectBuckets
{
    /**
     * @param array<int|string, Rect>         $rects
     * @param array<int|string, int>          $ranks   the order each key was given in
     * @param array<string, list<int|string>> $buckets the keys of the rectangles reaching each bucket
     */
    private function __construct(
        private array $rects,
        private array $ranks,
        private array $buckets,
        private float $size,
    ) {
    }

    /**
     * @param array<int|string, Rect> $rects
     * @param float                   $size  the side of a bucket
     */
    public static function of(array $rects, float $size): self
    {
        $buckets = [];
        $ranks = [];
        foreach ($rects as $key => $rect) {
            $ranks[$key] = \count($ranks);
            foreach (self::keys($rect->x, $rect->y, $rect->x + $rect->width, $rect->y + $rect->height, $size) as $bucket) {
                $buckets[$bucket][] = $key;
            }
        }

        return new self($rects, $ranks, $buckets, $size);
    }

    /**
     * The keys of the rectangles that may meet the segment $a $b grown by
     * $margin, in the order they were given; the caller tells which do.
     *
     * @return list<int|string>
     */
    public function near(Point $a, Point $b, float $margin = 0.0): array
    {
        $found = [];
        foreach ($this->along($a, $b, $margin) as $bucket) {
            foreach ($this->buckets[$bucket] ?? [] as $key) {
                $found[$key] = $this->ranks[$key];
            }
        }
        asort($found);

        return array_keys($found);
    }

    /**
     * The buckets the segment $a $b grown by $margin passes: column by
     * column, those of the rows it spans there, so a slanted segment takes
     * a band of buckets and not its whole bounding box.
     *
     * @return list<string>
     */
    private function along(Point $a, Point $b, float $margin): array
    {
        [$left, $right] = $a->x <= $b->x ? [$a, $b] : [$b, $a];
        $keys = [];
        for ($column = (int) floor(($left->x - $margin) / $this->size); $column <= (int) floor(($right->x + $margin) / $this->size); ++$column) {
            // The part of the segment within $margin of this column.
            $from = max($left->x, $column * $this->size - $margin);
            $to = min($right->x, ($column + 1) * $this->size + $margin);
            $span = $right->x - $left->x;
            $y0 = $span > 0.0 ? $left->y + ($right->y - $left->y) * ($from - $left->x) / $span : $left->y;
            $y1 = $span > 0.0 ? $left->y + ($right->y - $left->y) * ($to - $left->x) / $span : $right->y;
            for ($row = (int) floor((min($y0, $y1) - $margin) / $this->size); $row <= (int) floor((max($y0, $y1) + $margin) / $this->size); ++$row) {
                $keys[] = $column.','.$row;
            }
        }

        return $keys;
    }

    public function rect(int|string $key): Rect
    {
        return $this->rects[$key];
    }

    /**
     * @return list<string>
     */
    private static function keys(float $left, float $top, float $right, float $bottom, float $size): array
    {
        $keys = [];
        for ($column = (int) floor($left / $size); $column <= (int) floor($right / $size); ++$column) {
            for ($row = (int) floor($top / $size); $row <= (int) floor($bottom / $size); ++$row) {
                $keys[] = $column.','.$row;
            }
        }

        return $keys;
    }
}
