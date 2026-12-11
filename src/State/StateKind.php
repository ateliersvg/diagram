<?php

declare(strict_types=1);

namespace Atelier\Diagram\State;

/**
 * What a state vertex is: a plain state or one of the routing pseudo-states,
 * backed by the Mermaid annotation.
 */
enum StateKind: string
{
    case State = 'state';
    case Choice = 'choice';
    case Fork = 'fork';
    case Join = 'join';
}
