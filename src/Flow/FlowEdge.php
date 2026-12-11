<?php

declare(strict_types=1);

namespace Atelier\Diagram\Flow;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Model\ArrowHead;
use Atelier\Diagram\Model\Label;

/**
 * Edge between two flowchart nodes, with its stroke and arrowhead.
 */
final readonly class FlowEdge
{
    public function __construct(
        public string $from,
        public string $to,
        public ?Label $label = null,
        public FlowLine $line = FlowLine::Solid,
        public ArrowHead $head = ArrowHead::Arrow,
    ) {
        if ('' === trim($from) || '' === trim($to)) {
            throw new InvalidArgumentException('Flow edge endpoints must be non-empty.');
        }
    }
}
