<?php

declare(strict_types=1);

namespace Atelier\Diagram\Architecture;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Model\Label;

final readonly class ArchitectureRelationship
{
    /**
     * @param ArchitectureSide|null $fromSide    the side it leaves $from by, as Mermaid's `from:R`; null stands for `R`, as toMermaid() writes it
     * @param ArchitectureSide|null $toSide      the side it enters $to by, as Mermaid's `L:to`; null stands for `L`
     * @param bool                  $arrowAtFrom an arrowhead at $from, as Mermaid's `<--`
     * @param bool                  $arrowAtTo   an arrowhead at $to, as Mermaid's `-->`; Mermaid's `--` has neither
     */
    public function __construct(
        public string $from,
        public string $to,
        public ?Label $label = null,
        public ?ArchitectureSide $fromSide = null,
        public ?ArchitectureSide $toSide = null,
        public bool $arrowAtFrom = false,
        public bool $arrowAtTo = true,
    ) {
        if ('' === trim($from) || '' === trim($to)) {
            throw new InvalidArgumentException('Architecture relationship endpoints must be non-empty.');
        }
    }
}
