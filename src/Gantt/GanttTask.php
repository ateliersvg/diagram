<?php

declare(strict_types=1);

namespace Atelier\Diagram\Gantt;

use Atelier\Diagram\Exception\InvalidArgumentException;

/**
 * One bar of a gantt chart: its label, when it starts and ends, an optional
 * id other tasks refer to, and its tags.
 */
final readonly class GanttTask
{
    /**
     * Characters of an id Mermaid can refer to in `after` and `until`.
     */
    public const string ID = '/^[A-Za-z0-9_-]+$/';

    /**
     * @param list<GanttTag> $tags
     */
    public function __construct(
        public string $label,
        public GanttStart $start,
        public GanttEnd $end,
        public ?string $id = null,
        public array $tags = [],
    ) {
        if ('' === trim($label) || $label !== trim($label) || 1 === preg_match('/[\r\n]/', $label)) {
            throw new InvalidArgumentException(\sprintf('Gantt task label "%s" must be non-empty, on one line, without surrounding spaces.', $label));
        }
        if (null !== $id) {
            self::references([$id]);
        }
        if (\count($tags) !== \count(array_unique(array_map(static fn (GanttTag $tag): string => $tag->value, $tags)))) {
            throw new InvalidArgumentException(\sprintf('Gantt task "%s" has the same tag twice.', $label));
        }
    }

    public function has(GanttTag $tag): bool
    {
        return \in_array($tag, $this->tags, true);
    }

    /**
     * @param list<string> $ids
     *
     * @return list<string>
     */
    public static function references(array $ids): array
    {
        foreach ($ids as $id) {
            if (1 !== preg_match(self::ID, $id) || null !== GanttTag::tryFrom($id) || 'vert' === $id) {
                throw new InvalidArgumentException(\sprintf('Gantt task id "%s" must match %s and not be a tag.', $id, self::ID));
            }
        }

        return $ids;
    }
}
