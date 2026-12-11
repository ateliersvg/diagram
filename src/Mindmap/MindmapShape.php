<?php

declare(strict_types=1);

namespace Atelier\Diagram\Mindmap;

/**
 * The outline of a mindmap node, with the delimiters Mermaid wraps its
 * label in.
 */
enum MindmapShape: string
{
    case Default = 'default';
    case Square = 'square';
    case Rounded = 'rounded';
    case Circle = 'circle';
    case Hexagon = 'hexagon';

    /**
     * @return array{0: string, 1: string} opening and closing delimiter
     */
    public function delimiters(): array
    {
        return match ($this) {
            self::Default => ['', ''],
            self::Square => ['[', ']'],
            self::Rounded => ['(', ')'],
            self::Circle => ['((', '))'],
            self::Hexagon => ['{{', '}}'],
        };
    }

    public static function fromDelimiters(string $open, string $close): ?self
    {
        foreach (self::cases() as $shape) {
            if (self::Default !== $shape && [$open, $close] === $shape->delimiters()) {
                return $shape;
            }
        }

        return null;
    }
}
