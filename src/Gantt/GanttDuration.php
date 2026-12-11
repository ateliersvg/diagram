<?php

declare(strict_types=1);

namespace Atelier\Diagram\Gantt;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Support\Decimal;

/**
 * How long a task lasts, as Mermaid writes it: `3d`, `1.5h`, `2w`. The units
 * are `ms`, `s`, `m`, `h`, `d`, `w`, `M` (months) and `y`.
 */
final readonly class GanttDuration
{
    public const string PATTERN = '/^(\d+(?:\.\d+)?)(ms|[Mdhmswy])$/';

    public function __construct(
        public float $value,
        public string $unit,
    ) {
        if (!\in_array($unit, ['ms', 's', 'm', 'h', 'd', 'w', 'M', 'y'], true)) {
            throw new InvalidArgumentException(\sprintf('Gantt duration unit "%s" is not one of ms, s, m, h, d, w, M and y.', $unit));
        }
        if (!is_finite($value) || $value < 0.0) {
            throw new InvalidArgumentException(\sprintf('Gantt duration must be zero or more, got %s.', $value));
        }
    }

    public static function tryFromMermaid(string $text): ?self
    {
        if (1 !== preg_match(self::PATTERN, $text, $match)) {
            return null;
        }

        return new self((float) $match[1], $match[2]);
    }

    public function toMermaid(): string
    {
        return Decimal::exact($this->value).$this->unit;
    }

    /**
     * Null when the end falls past the dates Mermaid can hold.
     */
    public function addTo(int $milliseconds): ?int
    {
        return GanttTime::add($milliseconds, $this->value, $this->unit);
    }
}
