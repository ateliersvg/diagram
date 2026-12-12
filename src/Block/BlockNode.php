<?php

declare(strict_types=1);

namespace Atelier\Diagram\Block;

use Atelier\Diagram\Exception\InvalidArgumentException;

final readonly class BlockNode
{
    /**
     * @param int $width the columns the block spans, as Mermaid's `id:2`
     */
    public function __construct(
        public string $id,
        public string $label,
        public ?string $groupId = null,
        public int $width = 1,
    ) {
        if ($width < 1) {
            throw new InvalidArgumentException(\sprintf('Block "%s" must span at least one column, got %d.', $id, $width));
        }
        if ('' === trim($id)) {
            throw new InvalidArgumentException('Block id must be non-empty.');
        }
        if ('' === trim($label)) {
            throw new InvalidArgumentException('Block label must be non-empty.');
        }
    }
}
