<?php

declare(strict_types=1);

namespace Atelier\Diagram\Gantt;

use Atelier\Diagram\Exception\InvalidArgumentException;

/**
 * When a task ends: on a date, after a duration, or when the earliest of
 * other tasks starts (`until a b`).
 */
final readonly class GanttEnd
{
    /**
     * @param list<string> $until
     */
    private function __construct(
        public ?\DateTimeImmutable $date,
        public ?GanttDuration $duration,
        public array $until,
    ) {
    }

    public static function at(\DateTimeInterface $date): self
    {
        return new self(\DateTimeImmutable::createFromInterface($date), null, []);
    }

    public static function lasting(GanttDuration $duration): self
    {
        return new self(null, $duration, []);
    }

    public static function until(string $id, string ...$ids): self
    {
        return new self(null, null, GanttTask::references([$id, ...array_values($ids)]));
    }

    /**
     * Reads `until a b`, a date in $format or a duration, in the order
     * Mermaid tries them; without a format, Mermaid reads no end date.
     */
    public static function read(string $text, ?GanttDateFormat $format): self
    {
        if (1 === preg_match('/^until\s+(.+)$/', $text, $match)) {
            return new self(null, null, GanttTask::references(preg_split('/ +/', $match[1]) ?: []));
        }

        $date = ($format ?? new GanttDateFormat())->parse($text);
        if (null !== $date && null === $format) {
            throw new InvalidArgumentException(\sprintf('Gantt task end "%s" is a date, which Mermaid reads only after a dateFormat line; without one it gives the task no length.', $text));
        }
        if (null !== $date) {
            return new self($date, null, []);
        }

        return new self(null, GanttDuration::tryFromMermaid($text) ?? throw new InvalidArgumentException(\sprintf('Gantt task end "%s" is neither "until" a task, a date in the "%s" format, nor a duration such as "3d".', $text, $format->format ?? GanttDateFormat::DEFAULT)), []);
    }
}
