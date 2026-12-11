<?php

declare(strict_types=1);

namespace Atelier\Diagram\Gantt;

use Atelier\Diagram\Exception\InvalidArgumentException;

/**
 * When a task starts: on a date, when the latest of other tasks ends
 * (`after a b`), or when the task written before it ends.
 */
final readonly class GanttStart
{
    /**
     * @param list<string> $after
     */
    private function __construct(
        public ?\DateTimeImmutable $date,
        public array $after,
    ) {
    }

    public static function previous(): self
    {
        return new self(null, []);
    }

    public static function at(\DateTimeInterface $date): self
    {
        return new self(\DateTimeImmutable::createFromInterface($date), []);
    }

    public static function after(string $id, string ...$ids): self
    {
        return new self(null, GanttTask::references([$id, ...array_values($ids)]));
    }

    /**
     * Reads `after a b` or a date in $format; without a format, Mermaid
     * reads `YYYY-MM-DD` as the start of that day in UTC.
     */
    public static function read(string $text, ?GanttDateFormat $format): self
    {
        $format ??= new GanttDateFormat();
        if (1 === preg_match('/^after\s+(.+)$/', $text, $match)) {
            return new self(null, GanttTask::references(preg_split('/ +/', $match[1]) ?: []));
        }

        $date = $format->parse($text);
        if (null === $date) {
            throw new InvalidArgumentException(\sprintf('Gantt task start "%s" is neither "after" a task nor a date in the "%s" format.', $text, $format->format));
        }

        return new self($date, []);
    }

    public function isPrevious(): bool
    {
        return null === $this->date && [] === $this->after;
    }
}
