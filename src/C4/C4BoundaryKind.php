<?php

declare(strict_types=1);

namespace Atelier\Diagram\C4;

/**
 * The macro a boundary was written with, which Mermaid prints under its
 * label.
 */
enum C4BoundaryKind: string
{
    case System = 'system';
    case Container = 'container';
    case Generic = 'generic';

    public static function fromMacro(string $macro): self
    {
        return match ($macro) {
            'Container_Boundary' => self::Container,
            'Boundary' => self::Generic,
            default => self::System,
        };
    }

    public function macro(): string
    {
        return match ($this) {
            self::System => 'System_Boundary',
            self::Container => 'Container_Boundary',
            self::Generic => 'Boundary',
        };
    }

    /**
     * The type line under the label: `[SYSTEM]` and `[CONTAINER]`, and
     * `[system]` for a plain `Boundary`, Mermaid's default type.
     */
    public function typeLine(): string
    {
        return match ($this) {
            self::System => '[SYSTEM]',
            self::Container => '[CONTAINER]',
            self::Generic => '[system]',
        };
    }
}
