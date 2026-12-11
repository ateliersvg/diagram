<?php

declare(strict_types=1);

namespace Atelier\Diagram\Sequence;

/**
 * Where a note sits relative to its participants, backed by the Mermaid keyword.
 */
enum NotePlacement: string
{
    case Over = 'over';
    case LeftOf = 'left of';
    case RightOf = 'right of';
}
