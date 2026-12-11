<?php

declare(strict_types=1);

namespace Atelier\Diagram\Sequence;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Support\Decimal;

/**
 * An `autonumber` statement: from the message at $beforeMessage on, message
 * numbers are shown or hidden, and may restart at $start or count by $step.
 *
 * As in Mermaid, the count runs on every message, shown or not; a start
 * sets the step too, to 1 unless one is written; a start or a step of zero
 * keeps the current one. Without a start, the count and the step go on.
 */
final readonly class SequenceNumbering
{
    /**
     * @param int        $beforeMessage index of the first message it applies to; the message count when it follows them all
     * @param float|null $start         number of that message, with at most two decimals
     * @param float|null $step          what each message adds, with at most two decimals; 1 when a start is given without one
     */
    public function __construct(
        public int $beforeMessage,
        public bool $visible = true,
        public ?float $start = null,
        public ?float $step = null,
    ) {
        if ($beforeMessage < 0) {
            throw new InvalidArgumentException(\sprintf('Sequence numbering must apply from message 0 or later, got %d.', $beforeMessage));
        }
        if (!$visible && (null !== $start || null !== $step)) {
            throw new InvalidArgumentException('Sequence numbering that hides the numbers takes no start or step.');
        }
        if (null === $start && null !== $step) {
            throw new InvalidArgumentException('Sequence numbering takes a step only after a start.');
        }
        foreach ([$start, $step] as $number) {
            if (null !== $number && ($number < 0 || Decimal::round($number) !== $number)) {
                throw new InvalidArgumentException(\sprintf('Sequence numbering takes a number of zero or more with at most two decimals, got %s.', Decimal::exact($number)));
            }
        }
    }

    /**
     * The `autonumber` statement that writes it.
     */
    public function toMermaid(): string
    {
        if (!$this->visible) {
            return 'autonumber off';
        }
        $numbers = array_map(Decimal::exact(...), array_values(array_filter([$this->start, $this->step], static fn (?float $number): bool => null !== $number)));

        return implode(' ', ['autonumber', ...$numbers]);
    }
}
