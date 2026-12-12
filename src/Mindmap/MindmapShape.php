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
    case Bang = 'bang';
    case Cloud = 'cloud';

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
            self::Bang => ['))', '(('],
            self::Cloud => [')', '('],
        };
    }

    /**
     * The shape Mermaid reads from a node's delimiters: the opening one
     * decides, and `(` is rounded only when `)` closes it (a cloud
     * otherwise), whatever closes the others.
     */
    public static function fromDelimiters(string $open, string $close): ?self
    {
        return match ($open) {
            '[' => self::Square,
            '(' => ')' === $close ? self::Rounded : self::Cloud,
            '((' => self::Circle,
            ')' => self::Cloud,
            '))' => self::Bang,
            '{{' => self::Hexagon,
            default => null,
        };
    }
}
