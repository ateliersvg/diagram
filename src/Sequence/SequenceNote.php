<?php

declare(strict_types=1);

namespace Atelier\Diagram\Sequence;

use Atelier\Diagram\Exception\InvalidArgumentException;

/**
 * Note attached to one participant, or spanning two.
 */
final readonly class SequenceNote
{
    /**
     * @param non-empty-list<string> $participants      one id, or two for a note spanning them
     * @param int                    $afterMessageIndex message the note follows, -1 before the first
     * @param int                    $boundaries        fragment boundaries (`end`, a branch keyword, a block
     *                                                  opening) written between that message and the note
     */
    public function __construct(
        public string $text,
        public array $participants,
        public NotePlacement $placement = NotePlacement::Over,
        public int $afterMessageIndex = -1,
        public int $boundaries = 0,
    ) {
        if ('' === trim($text)) {
            throw new InvalidArgumentException('Sequence note text must be non-empty.');
        }
        if ([] === $participants || \count($participants) > 2) {
            throw new InvalidArgumentException('Sequence note must name one or two participants.');
        }
        if (NotePlacement::Over !== $placement && 1 !== \count($participants)) {
            throw new InvalidArgumentException('Sequence note beside a lifeline must name a single participant.');
        }
        if ($afterMessageIndex < -1) {
            throw new InvalidArgumentException('Sequence note message index is invalid.');
        }
        if ($boundaries < 0) {
            throw new InvalidArgumentException('Sequence note boundary count is invalid.');
        }
    }
}
