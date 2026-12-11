<?php

declare(strict_types=1);

namespace Atelier\Diagram\Model;

/**
 * Main flow axis of a directed diagram.
 *
 * The reversed cases keep the axis of their counterpart and flip the order
 * of the ranks along it.
 */
enum Direction
{
    case TopToBottom;
    case LeftToRight;
    case BottomToTop;
    case RightToLeft;

    public function isHorizontal(): bool
    {
        return self::LeftToRight === $this || self::RightToLeft === $this;
    }

    public function isReversed(): bool
    {
        return self::BottomToTop === $this || self::RightToLeft === $this;
    }

    /**
     * Mermaid direction keyword.
     */
    public function keyword(): string
    {
        return match ($this) {
            self::TopToBottom => 'TB',
            self::LeftToRight => 'LR',
            self::BottomToTop => 'BT',
            self::RightToLeft => 'RL',
        };
    }

    public static function fromKeyword(string $keyword): ?self
    {
        return match ($keyword) {
            'TB', 'TD' => self::TopToBottom,
            'LR' => self::LeftToRight,
            'BT' => self::BottomToTop,
            'RL' => self::RightToLeft,
            default => null,
        };
    }
}
