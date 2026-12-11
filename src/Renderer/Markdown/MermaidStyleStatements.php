<?php

declare(strict_types=1);

namespace Atelier\Diagram\Renderer\Markdown;

use Atelier\Diagram\Model\StyleSheet;

/**
 * The `classDef`, `class` and `style` lines of a diagram, written after its
 * structure.
 *
 * @internal
 */
final class MermaidStyleStatements
{
    /**
     * @return list<string>
     */
    public static function classDefs(StyleSheet $styles): array
    {
        $lines = [];
        foreach ($styles->classDefs as $name => $style) {
            $lines[] = 'classDef '.$name.' '.$style->toMermaid();
        }

        return $lines;
    }

    /**
     * `class a,b name` lines. The class given last wins, so the lines give
     * each element its classes in its own order: first every first class,
     * grouped by class, then every second one, and so on.
     *
     * @return list<string>
     */
    public static function classesByRank(StyleSheet $styles): array
    {
        $lines = [];
        for ($rank = 0; [] !== $byClass = self::classesOfRank($styles, $rank); ++$rank) {
            foreach ($byClass as $name => $ids) {
                $lines[] = 'class '.implode(',', $ids).' '.$name;
            }
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    public static function styles(StyleSheet $styles): array
    {
        $lines = [];
        foreach ($styles->styles as $id => $style) {
            $lines[] = 'style '.$id.' '.$style->toMermaid();
        }

        return $lines;
    }

    /**
     * Ids by class, for the class each element was given in position $rank.
     *
     * @return array<string, non-empty-list<string>>
     */
    private static function classesOfRank(StyleSheet $styles, int $rank): array
    {
        $byClass = [];
        foreach ($styles->classes as $id => $names) {
            if (isset($names[$rank])) {
                $byClass[$names[$rank]][] = (string) $id;
            }
        }

        return $byClass;
    }
}
