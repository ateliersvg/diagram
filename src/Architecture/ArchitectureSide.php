<?php

declare(strict_types=1);

namespace Atelier\Diagram\Architecture;

/**
 * The side of a service an edge leaves or enters by, as Mermaid's `L`,
 * `R`, `T` and `B`.
 */
enum ArchitectureSide: string
{
    case Left = 'L';
    case Right = 'R';
    case Top = 'T';
    case Bottom = 'B';

    /**
     * The way out of a service through this side: x then y, -1, 0 or 1.
     *
     * @return array{int, int}
     */
    public function direction(): array
    {
        return match ($this) {
            self::Left => [-1, 0],
            self::Right => [1, 0],
            self::Top => [0, -1],
            self::Bottom => [0, 1],
        };
    }

    public function isHorizontal(): bool
    {
        return self::Left === $this || self::Right === $this;
    }
}
