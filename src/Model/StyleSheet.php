<?php

declare(strict_types=1);

namespace Atelier\Diagram\Model;

use Atelier\Diagram\Exception\InvalidArgumentException;

/**
 * The presentation statements of a diagram: `classDef`, `class`, `style`
 * and `linkStyle`.
 *
 * An element takes the `default` class first, then each of its classes in
 * the order it was given them, then its own style, each on top of the last,
 * as Mermaid compiles them. A class with no definition is
 * kept, for an outside stylesheet, and draws nothing. A link takes the
 * default link style, then its own.
 */
final readonly class StyleSheet
{
    public const string CLASS_NAME = '/^[A-Za-z_][A-Za-z0-9_-]*$/';

    /**
     * @param array<string, Style>        $classDefs        class name => style, in definition order
     * @param array<string, list<string>> $classes          element id => class names, in the order given
     * @param array<string, Style>        $styles           element id => its own style
     * @param array<int, Style>           $linkStyles       link index => style
     * @param Style|null                  $defaultLinkStyle style of every link
     */
    public function __construct(
        public array $classDefs = [],
        public array $classes = [],
        public array $styles = [],
        public array $linkStyles = [],
        public ?Style $defaultLinkStyle = null,
    ) {
        foreach ([...array_keys($classDefs), ...array_merge(...array_values($classes))] as $name) {
            if (1 !== preg_match(self::CLASS_NAME, (string) $name)) {
                throw new InvalidArgumentException(\sprintf('Style class name "%s" is not a supported identifier.', $name));
            }
        }
        foreach (array_keys($linkStyles) as $index) {
            if ($index < 0) {
                throw new InvalidArgumentException(\sprintf('Link style index %d is negative.', $index));
            }
        }
    }

    public function isEmpty(): bool
    {
        return [] === $this->classDefs && [] === $this->classes && [] === $this->styles && [] === $this->linkStyles && null === $this->defaultLinkStyle;
    }

    /**
     * The style an element is drawn with, null when nothing applies.
     */
    public function forElement(string $id): ?Style
    {
        $own = $this->classes[$id] ?? [];
        $style = $this->classDefs['default'] ?? null;
        foreach ($own as $name) {
            $definition = 'default' === $name ? null : ($this->classDefs[$name] ?? null);
            if (null !== $definition) {
                $style = null === $style ? $definition : $style->with($definition);
            }
        }

        return $this->withOwn($style, $id);
    }

    /**
     * The style an element is drawn with when the classes apply in the order
     * they were defined, not the order the element was given them, and the
     * `default` class at its own place among them: the class diagram cascade.
     */
    public function forElementInDefinitionOrder(string $id): ?Style
    {
        $own = $this->classes[$id] ?? [];
        $style = null;
        foreach ($this->classDefs as $name => $definition) {
            if ('default' === $name || \in_array($name, $own, true)) {
                $style = null === $style ? $definition : $style->with($definition);
            }
        }

        return $this->withOwn($style, $id);
    }

    private function withOwn(?Style $style, string $id): ?Style
    {
        if (!isset($this->styles[$id])) {
            return $style;
        }

        return null === $style ? $this->styles[$id] : $style->with($this->styles[$id]);
    }

    /**
     * The style a link is drawn with, null when nothing applies.
     */
    public function forLink(int $index): ?Style
    {
        $own = $this->linkStyles[$index] ?? null;
        if (null === $this->defaultLinkStyle) {
            return $own;
        }

        return null === $own ? $this->defaultLinkStyle : $this->defaultLinkStyle->with($own);
    }
}
