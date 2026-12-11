<?php

declare(strict_types=1);

namespace Atelier\Diagram\ClassDiagram;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Model\DiagramModel;
use Atelier\Diagram\Model\Style;
use Atelier\Diagram\Model\StyleSheet;
use Atelier\Diagram\Model\Title;

/**
 * Class diagram model: class boxes and the relations between them.
 *
 * The styles follow the Mermaid class diagram cascade: the classes apply in
 * the order they were defined, the `default` class among them, then the
 * own style of the class (see StyleSheet::forElementInDefinitionOrder()).
 */
final readonly class ClassDiagram implements DiagramModel
{
    /**
     * A class name Mermaid reads in a class diagram: a word.
     */
    public const string CLASS_NAME = '/^[A-Za-z_][A-Za-z0-9_]*$/';

    /**
     * @param list<ClassBox>      $classes
     * @param list<ClassRelation> $relations
     * @param StyleSheet          $styles    style classes and styles of the class boxes, by id
     */
    public function __construct(
        public array $classes,
        public array $relations = [],
        public ?Title $title = null,
        public StyleSheet $styles = new StyleSheet(),
    ) {
        if ([] === $classes) {
            throw new InvalidArgumentException('Class diagram must contain at least one class.');
        }

        $ids = [];
        foreach ($classes as $class) {
            if (isset($ids[$class->id])) {
                throw new InvalidArgumentException(\sprintf('Duplicate class id "%s".', $class->id));
            }
            $ids[$class->id] = true;
        }

        foreach ($relations as $relation) {
            if (!isset($ids[$relation->from])) {
                throw new InvalidArgumentException(\sprintf('Class relation references unknown class "%s".', $relation->from));
            }
            if (!isset($ids[$relation->to])) {
                throw new InvalidArgumentException(\sprintf('Class relation references unknown class "%s".', $relation->to));
            }
        }

        foreach ([...array_keys($styles->classes), ...array_keys($styles->styles)] as $id) {
            if (!isset($ids[$id])) {
                throw new InvalidArgumentException(\sprintf('Class style references unknown class "%s".', $id));
            }
        }
        $given = ['default', ...array_merge(...array_values($styles->classes))];
        foreach ($given as $name) {
            if (1 !== preg_match(self::CLASS_NAME, $name)) {
                throw new InvalidArgumentException(\sprintf('Class style name "%s" is not a word: Mermaid reads no hyphen in it.', $name));
            }
        }
        foreach ($styles->classDefs as $name => $style) {
            $name = (string) $name;
            if (1 !== preg_match(self::CLASS_NAME, $name)) {
                throw new InvalidArgumentException(\sprintf('Class style name "%s" is not a word: Mermaid reads no hyphen in it.', $name));
            }
            foreach ($given as $other) {
                if ($other !== $name && str_contains($other, $name)) {
                    throw new InvalidArgumentException(\sprintf('classDef "%s" would style class "%s" too: Mermaid matches a class name within another.', $name, $other));
                }
            }
            self::assertReadable($style);
        }
        foreach ($styles->styles as $style) {
            self::assertReadable($style);
        }
    }

    /**
     * Mermaid's class diagram lexer reads the first property of a style as
     * a word, so a style needs a `fill`, `stroke` or `color` to start with.
     */
    private static function assertReadable(Style $style): void
    {
        foreach (array_keys($style->properties) as $property) {
            if (!str_contains($property, '-')) {
                return;
            }
        }

        throw new InvalidArgumentException(\sprintf('Class style "%s" needs a fill, stroke or color: Mermaid reads no hyphen in the first property of a class diagram style.', $style->toMermaid()));
    }
}
