<?php

declare(strict_types=1);

namespace Atelier\Diagram\Git;

/**
 * How a commit is drawn: a plain dot, a crossed dot for a revert, or a
 * square for a commit worth pointing at.
 */
enum CommitType: string
{
    case Normal = 'NORMAL';
    case Reverse = 'REVERSE';
    case Highlight = 'HIGHLIGHT';
}
