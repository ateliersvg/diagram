<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Architecture;

/**
 * The cells of an architecture diagram's services, kept so that every
 * group frames a block of cells that holds none of another group's or
 * of no group's services, and no two frames overlap.
 *
 * @internal
 */
final class ArchitectureGrid
{
    /**
     * @var array<string, array{int, int}>
     */
    private array $cells = [];

    /**
     * @var array<string, string> the service in each taken cell, keyed "x,y"
     */
    private array $taken = [];

    /**
     * @var array<string, array{int, int, int, int}> left, top, right and bottom cell of each group
     */
    private array $boxes = [];

    /**
     * @param array<string, string|null> $groupOf the group of each service
     */
    public function __construct(
        private readonly array $groupOf,
    ) {
    }

    /**
     * How many services are placed.
     */
    public function count(): int
    {
        return \count($this->cells);
    }

    public function has(string $id): bool
    {
        return isset($this->cells[$id]);
    }

    /**
     * @return array{int, int}
     */
    public function cell(string $id): array
    {
        return $this->cells[$id];
    }

    /**
     * The middle of what is placed, the origin before anything is.
     *
     * @return array{int, int}
     */
    public function middle(): array
    {
        if ([] === $this->cells) {
            return [0, 0];
        }
        [$left, $top, $right, $bottom] = $this->extent();

        return [intdiv($left + $right, 2), intdiv($top + $bottom, 2)];
    }

    /**
     * Puts $id in the free cell nearest $x $y that keeps the frames apart:
     * the cells at one distance are tried closest first, those on the
     * same row or column before the corners. When a group is hemmed in, a
     * column opens right of its frame for it.
     */
    public function take(string $id, int $x, int $y): void
    {
        $group = $this->groupOf[$id];
        $hemmed = null !== $group && isset($this->boxes[$group]);
        [$left, $top, $right, $bottom] = [] === $this->cells ? [$x, $y, $x, $y] : $this->extent();
        $reach = max($right - $left, $bottom - $top, abs($x - $left), abs($x - $right), abs($y - $top), abs($y - $bottom)) + 2;
        for ($radius = 0; $radius <= ($hemmed ? 2 : $reach); ++$radius) {
            $candidates = [];
            for ($i = -$radius; $i <= $radius; ++$i) {
                for ($j = -$radius; $j <= $radius; ++$j) {
                    if (max(abs($i), abs($j)) === $radius) {
                        $candidates[] = [abs($i) + abs($j), $j, $i];
                    }
                }
            }
            sort($candidates);
            foreach ($candidates as [, $j, $i]) {
                if ($this->fits($id, $x + $i, $y + $j)) {
                    $this->put($id, $x + $i, $y + $j);

                    return;
                }
            }
        }

        // Hemmed in: every cell right of the frame moves over by one.
        [, $top, $right] = $this->boxes[(string) $group];
        foreach ($this->cells as $other => [$column, $row]) {
            if ($column > $right) {
                $this->cells[$other] = [$column + 1, $row];
            }
        }
        foreach ($this->boxes as $key => $box) {
            $this->boxes[$key] = [$box[0] > $right ? $box[0] + 1 : $box[0], $box[1], $box[2] > $right ? $box[2] + 1 : $box[2], $box[3]];
        }
        $this->taken = [];
        foreach ($this->cells as $other => [$column, $row]) {
            $this->taken[$column.','.$row] = $other;
        }
        $this->put($id, $right + 1, $top);
    }

    /**
     * Every cell, the grid moved to start at 0, 0.
     *
     * @return array<string, array{int, int}>
     */
    public function cells(): array
    {
        if ([] === $this->cells) {
            return [];
        }
        [$left, $top] = $this->extent();

        return array_map(static fn (array $cell): array => [$cell[0] - $left, $cell[1] - $top], $this->cells);
    }

    private function fits(string $id, int $x, int $y): bool
    {
        if (isset($this->taken[$x.','.$y])) {
            return false;
        }
        $group = $this->groupOf[$id];
        foreach ($this->boxes as $other => $box) {
            if ($other !== $group && $x >= $box[0] && $x <= $box[2] && $y >= $box[1] && $y <= $box[3]) {
                return false;
            }
        }
        if (null === $group || !isset($this->boxes[$group])) {
            return true;
        }
        $box = $this->boxes[$group];
        $grown = [min($box[0], $x), min($box[1], $y), max($box[2], $x), max($box[3], $y)];
        foreach ($this->boxes as $other => $box) {
            if ($other !== $group && $grown[0] <= $box[2] && $box[0] <= $grown[2] && $grown[1] <= $box[3] && $box[1] <= $grown[3]) {
                return false;
            }
        }
        for ($column = $grown[0]; $column <= $grown[2]; ++$column) {
            for ($row = $grown[1]; $row <= $grown[3]; ++$row) {
                $other = $this->taken[$column.','.$row] ?? null;
                if (null !== $other && $this->groupOf[$other] !== $group) {
                    return false;
                }
            }
        }

        return true;
    }

    private function put(string $id, int $x, int $y): void
    {
        $this->cells[$id] = [$x, $y];
        $this->taken[$x.','.$y] = $id;
        $group = $this->groupOf[$id];
        if (null !== $group) {
            $box = $this->boxes[$group] ?? [$x, $y, $x, $y];
            $this->boxes[$group] = [min($box[0], $x), min($box[1], $y), max($box[2], $x), max($box[3], $y)];
        }
    }

    /**
     * @return array{int, int, int, int}
     */
    private function extent(): array
    {
        $extent = [\PHP_INT_MAX, \PHP_INT_MAX, \PHP_INT_MIN, \PHP_INT_MIN];
        foreach ($this->cells as [$x, $y]) {
            $extent = [min($extent[0], $x), min($extent[1], $y), max($extent[2], $x), max($extent[3], $y)];
        }

        return $extent;
    }
}
