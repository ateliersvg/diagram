<?php

declare(strict_types=1);

namespace Atelier\Diagram\Model;

/**
 * Arrowhead drawn at the end of an edge.
 */
enum ArrowHead
{
    case None;

    /** Filled triangle. */
    case Arrow;

    /** Chevron. */
    case Open;

    /** Two crossed strokes: a lost message, or a link that ends in a cross. */
    case Cross;
}
