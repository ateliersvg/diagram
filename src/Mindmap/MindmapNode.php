<?php

declare(strict_types=1);

namespace Atelier\Diagram\Mindmap;

use Atelier\Diagram\Exception\InvalidArgumentException;

final readonly class MindmapNode
{
    /**
     * @param list<MindmapNode> $children
     * @param string|null       $icon     Mermaid's `::icon(...)`, an icon font class such as "fa fa-book"; kept for the source, not drawn
     * @param list<string>      $classes  Mermaid's `:::a b`, CSS classes of the page; kept for the source, not drawn
     */
    public function __construct(
        public string $id,
        public string $label,
        public array $children = [],
        public MindmapShape $shape = MindmapShape::Default,
        public ?string $icon = null,
        public array $classes = [],
    ) {
        if ('' === trim($id)) {
            throw new InvalidArgumentException('Mindmap node id must be non-empty.');
        }
        if ('' === trim($label)) {
            throw new InvalidArgumentException('Mindmap node label must be non-empty.');
        }
        if (null !== $icon && 1 !== preg_match('/^(?=.*\S)[^()\n]+$/', $icon)) {
            throw new InvalidArgumentException(\sprintf('Mindmap icon "%s" must be non-empty, on one line, without parentheses.', $icon));
        }
        foreach ($classes as $class) {
            if (1 !== preg_match('/^[A-Za-z0-9_-]+$/', $class)) {
                throw new InvalidArgumentException(\sprintf('Mindmap class "%s" must be letters, digits, "_" or "-".', $class));
            }
        }
    }
}
