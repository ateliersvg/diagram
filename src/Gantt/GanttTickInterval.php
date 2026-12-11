<?php

declare(strict_types=1);

namespace Atelier\Diagram\Gantt;

use Atelier\Diagram\Exception\InvalidArgumentException;

/**
 * The `tickInterval` of a gantt chart: one axis tick every `$every` units,
 * as `1week` or `2day` writes it. Weeks start on Sunday.
 */
final readonly class GanttTickInterval
{
    public const string PATTERN = '/^([1-9]\d*)(millisecond|second|minute|hour|day|week|month)$/';

    public function __construct(
        public int $every,
        public string $unit,
    ) {
        if (1 !== preg_match(self::PATTERN, $every.$unit)) {
            throw new InvalidArgumentException(\sprintf('Gantt tick interval "%d%s" must be a positive count of millisecond, second, minute, hour, day, week or month.', $every, $unit));
        }
    }

    public static function fromMermaid(string $text): self
    {
        if (1 !== preg_match(self::PATTERN, $text, $match)) {
            throw new InvalidArgumentException(\sprintf('Gantt tick interval "%s" must be a positive count of millisecond, second, minute, hour, day, week or month, as in "1week".', $text));
        }

        return new self((int) $match[1], $match[2]);
    }

    public function toMermaid(): string
    {
        return $this->every.$this->unit;
    }
}
