<?php

declare(strict_types=1);

namespace Atelier\Diagram\State;

use Atelier\Diagram\Exception\InvalidArgumentException;

/**
 * Note placed beside a state. Line breaks in the text are kept.
 */
final readonly class StateNote
{
    public function __construct(
        public string $state,
        public string $text,
        public bool $left = false,
    ) {
        if ('' === trim($state)) {
            throw new InvalidArgumentException('State note must name a state.');
        }
        if ('' === trim($text)) {
            throw new InvalidArgumentException('State note text must be non-empty.');
        }
    }
}
