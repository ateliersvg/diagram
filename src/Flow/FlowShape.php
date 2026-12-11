<?php

declare(strict_types=1);

namespace Atelier\Diagram\Flow;

/**
 * Outline of a flowchart node, one case per Mermaid bracket pair.
 */
enum FlowShape
{
    case Rectangle;
    case Rounded;
    case Stadium;
    case Subroutine;
    case Cylinder;
    case Circle;
    case Diamond;
    case Hexagon;

    /**
     * Opening and closing Mermaid delimiters, e.g. `([` and `])` for a stadium.
     *
     * @return array{0: string, 1: string}
     */
    public function delimiters(): array
    {
        return match ($this) {
            self::Rectangle => ['[', ']'],
            self::Rounded => ['(', ')'],
            self::Stadium => ['([', '])'],
            self::Subroutine => ['[[', ']]'],
            self::Cylinder => ['[(', ')]'],
            self::Circle => ['((', '))'],
            self::Diamond => ['{', '}'],
            self::Hexagon => ['{{', '}}'],
        };
    }
}
