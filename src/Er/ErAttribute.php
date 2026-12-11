<?php

declare(strict_types=1);

namespace Atelier\Diagram\Er;

use Atelier\Diagram\Exception\InvalidArgumentException;

/**
 * One attribute row of an entity.
 */
final readonly class ErAttribute
{
    /**
     * @param list<string> $keys    key markers among PK, FK and UK
     * @param string|null  $comment free text kept with the attribute
     */
    public function __construct(
        public string $type,
        public string $name,
        public array $keys = [],
        public ?string $comment = null,
    ) {
        if ('' === trim($type)) {
            throw new InvalidArgumentException('ER attribute type must be non-empty.');
        }
        if ('' === trim($name)) {
            throw new InvalidArgumentException('ER attribute name must be non-empty.');
        }
        foreach ($keys as $key) {
            if (!\in_array($key, ['PK', 'FK', 'UK'], true)) {
                throw new InvalidArgumentException(\sprintf('ER attribute key "%s" must be PK, FK or UK.', $key));
            }
        }
        if (null !== $comment && '' === trim($comment)) {
            throw new InvalidArgumentException('ER attribute comment must be non-empty when provided.');
        }
    }

    public function text(): string
    {
        return $this->type.' '.$this->name;
    }
}
