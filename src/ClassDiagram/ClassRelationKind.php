<?php

declare(strict_types=1);

namespace Atelier\Diagram\ClassDiagram;

/**
 * UML relation between two classes, backed by the Mermaid token with its
 * marker on the target side.
 */
enum ClassRelationKind: string
{
    case Association = '-->';
    case Inheritance = '--|>';
    case Realization = '..|>';
    case Composition = '--*';
    case Aggregation = '--o';
    case Dependency = '..>';
    case Link = '--';
    case DashedLink = '..';

    public function isDashed(): bool
    {
        return str_starts_with($this->value, '..');
    }

    /**
     * True when the target sits above the source in a class hierarchy: a
     * parent above its children, a whole above its parts.
     */
    public function isHierarchical(): bool
    {
        return match ($this) {
            self::Inheritance, self::Realization, self::Composition, self::Aggregation => true,
            self::Association, self::Dependency, self::Link, self::DashedLink => false,
        };
    }

    /**
     * Reads a Mermaid relation token, marker on either side.
     *
     * @return array{0: self, 1: bool}|null the kind, and whether the marker is on the left
     */
    public static function fromToken(string $token): ?array
    {
        $kind = self::tryFrom($token);
        if (null !== $kind) {
            return [$kind, false];
        }

        $mirrored = match ($token) {
            '<--' => self::Association,
            '<|--' => self::Inheritance,
            '<|..' => self::Realization,
            '*--' => self::Composition,
            'o--' => self::Aggregation,
            '<..' => self::Dependency,
            default => null,
        };

        return null === $mirrored ? null : [$mirrored, true];
    }
}
