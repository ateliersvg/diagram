<?php

declare(strict_types=1);

namespace Atelier\Diagram\C4;

use Atelier\Diagram\Exception\InvalidArgumentException;

/**
 * The `$sprite`, `$tags` and `$link` of a C4 element, relationship or
 * boundary. They are kept and written back; this package draws none of
 * them. Mermaid draws a sprite or tag naming a shape (`database`, `queue`…)
 * in that shape, and nothing for the others.
 */
final readonly class C4Attributes
{
    /**
     * The words Mermaid's C4 renderer reads as a shape, and the shape.
     */
    private const array SHAPES = [
        'person' => 'person',
        'box' => 'rounded',
        'rounded' => 'rounded',
        'cylinder' => 'cylinder',
        'database' => 'cylinder',
        'db' => 'cylinder',
        'queue' => 'horizontal cylinder',
        'pipe' => 'horizontal cylinder',
        'component' => 'framed rectangle',
    ];

    public function __construct(
        public ?string $sprite = null,
        public ?string $tags = null,
        public ?string $link = null,
    ) {
        foreach (['sprite' => $sprite, 'tags' => $tags, 'link' => $link] as $name => $value) {
            // Mermaid reads a value up to its next double quote, on one line.
            if (null !== $value && ('' === trim($value) || 1 === preg_match('/["\r\n]/', $value))) {
                throw new InvalidArgumentException(\sprintf('C4 $%s must be non-empty and contain no double quote or line break.', $name));
            }
        }
    }

    /**
     * The shape Mermaid draws an element in for a $sprite or $tags naming
     * one, as its renderer reads them; null when neither names a shape.
     */
    public static function mermaidShape(?string $sprite, ?string $tags): ?string
    {
        foreach ([$sprite, ...explode(',', $tags ?? '')] as $word) {
            $shape = self::SHAPES[strtolower(trim($word ?? ''))] ?? null;
            if (null !== $shape) {
                return $shape;
            }
        }

        return null;
    }

    /**
     * The attributes that are set, by name, in Mermaid's order.
     *
     * @return array<'sprite'|'tags'|'link', string>
     */
    public function toArray(): array
    {
        return array_filter(['sprite' => $this->sprite, 'tags' => $this->tags, 'link' => $this->link], static fn (?string $value): bool => null !== $value);
    }
}
