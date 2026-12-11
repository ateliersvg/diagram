<?php

declare(strict_types=1);

namespace Atelier\Diagram\Flow;

/**
 * Stroke of a flowchart edge: Mermaid `--`, `-.-` and `==` links.
 */
enum FlowLine
{
    case Solid;
    case Dotted;
    case Thick;
}
