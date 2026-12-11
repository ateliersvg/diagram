<?php

declare(strict_types=1);

namespace Atelier\Diagram\Flow;

use Atelier\Diagram\Exception\InvalidArgumentException;

/**
 * Node of a flowchart: an id, a label and the shape drawn around it.
 */
final readonly class FlowNode
{
    public function __construct(
        public string $id,
        public string $label,
        public FlowShape $shape = FlowShape::Rectangle,
    ) {
        if ('' === trim($id)) {
            throw new InvalidArgumentException('Flow node id must be non-empty.');
        }
        if ('' === trim($label)) {
            throw new InvalidArgumentException('Flow node label must be non-empty.');
        }
    }
}
