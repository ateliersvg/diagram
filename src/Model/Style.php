<?php

declare(strict_types=1);

namespace Atelier\Diagram\Model;

use Atelier\Diagram\Exception\InvalidArgumentException;

/**
 * Presentation properties of one element, as Mermaid writes them in
 * `classDef`, `style` and `linkStyle`: `fill:#f96,stroke:#333,stroke-width:2px`.
 *
 * Only the properties a diagram can draw are accepted: `fill`, `stroke`,
 * `stroke-width`, `stroke-dasharray`, `color` (the text) and `font-weight`.
 * Colours are a `#hex` or a name. The properties keep the order they were
 * written in, so a style reads back the way it was written.
 */
final readonly class Style
{
    private const array VALUES = [
        'fill' => self::COLOR,
        'stroke' => self::COLOR,
        'color' => self::COLOR,
        'stroke-width' => '/^\d+(?:\.\d+)?(?:px)?$/',
        'stroke-dasharray' => '/^(?:none|\d+(?:\.\d+)?(?:px)?(?:[ ]+\d+(?:\.\d+)?(?:px)?)*)$/',
        'font-weight' => '/^(?:normal|bold|[1-9]00)$/',
    ];

    private const string COLOR = '/^(?:#[0-9A-Fa-f]{3,8}|[A-Za-z]+)$/';

    /**
     * @param array<string, string> $properties property name => value
     */
    public function __construct(
        public array $properties,
    ) {
        if ([] === $properties) {
            throw new InvalidArgumentException('Style must set at least one property.');
        }
        foreach ($properties as $name => $value) {
            if (!isset(self::VALUES[$name])) {
                throw new InvalidArgumentException(\sprintf('Unsupported style property "%s"; supported: %s.', $name, implode(', ', array_keys(self::VALUES))));
            }
            if (1 !== preg_match(self::VALUES[$name], $value)) {
                throw new InvalidArgumentException(\sprintf('Style property "%s" cannot take "%s".', $name, $value));
            }
        }
    }

    /**
     * Reads `fill:#f96,stroke:#333`, the form Mermaid writes.
     */
    public static function fromMermaid(string $text): self
    {
        $properties = [];
        foreach (explode(',', $text) as $item) {
            if (1 !== preg_match('/^\s*([a-z-]+)\s*:\s*(.*?)\s*$/', $item, $match) || '' === $match[2]) {
                throw new InvalidArgumentException(\sprintf('Style "%s" is not a list of property:value pairs.', trim($text)));
            }
            $properties[$match[1]] = $match[2];
        }

        return new self($properties);
    }

    public function toMermaid(): string
    {
        $items = [];
        foreach ($this->properties as $name => $value) {
            $items[] = $name.':'.$value;
        }

        return implode(',', $items);
    }

    /**
     * This style with the properties of $over on top.
     */
    public function with(self $over): self
    {
        return new self([...$this->properties, ...$over->properties]);
    }

    public function fill(): ?string
    {
        return $this->properties['fill'] ?? null;
    }

    public function stroke(): ?string
    {
        return $this->properties['stroke'] ?? null;
    }

    public function color(): ?string
    {
        return $this->properties['color'] ?? null;
    }

    public function strokeWidth(): ?float
    {
        return isset($this->properties['stroke-width']) ? (float) $this->properties['stroke-width'] : null;
    }

    /**
     * Whether the stroke is dashed; null when the style does not say.
     */
    public function dashed(): ?bool
    {
        return isset($this->properties['stroke-dasharray']) ? 'none' !== $this->properties['stroke-dasharray'] : null;
    }

    /**
     * Whether the text is bold; null when the style does not say.
     */
    public function bold(): ?bool
    {
        $weight = $this->properties['font-weight'] ?? null;

        return null === $weight ? null : 'bold' === $weight || (ctype_digit($weight) && (int) $weight >= 600);
    }
}
