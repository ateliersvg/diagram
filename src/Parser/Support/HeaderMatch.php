<?php

declare(strict_types=1);

namespace Atelier\Diagram\Parser\Support;

use Atelier\Diagram\Parser\Line;

/**
 * First significant line plus the byte offset immediately after it, the
 * title read from the frontmatter when there is one, and the diagram
 * settings the preamble read for the grammar (see Preamble::$diagramSettings).
 */
final readonly class HeaderMatch
{
    /**
     * @param array<string, array<string, string|int|bool>> $settings
     */
    public function __construct(
        public Line $line,
        public int $nextOffset,
        public ?string $title = null,
        public array $settings = [],
    ) {
    }
}
