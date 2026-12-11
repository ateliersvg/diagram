<?php

declare(strict_types=1);

namespace Atelier\Diagram\Sequence;

use Atelier\Diagram\Exception\InvalidArgumentException;

/**
 * Vertical block spanning one or more messages in a sequence diagram.
 */
final readonly class SequenceBlock
{
    /**
     * The colours a `rect` block takes: `rgb()`, `rgba()`, `#hex` or a name.
     */
    public const string COLOR_PATTERN = '/^(?:rgba?\([\d\s.,%]+\)|#[0-9A-Fa-f]{3,8}|[A-Za-z]+)$/';

    /**
     * @param list<SequenceBlockBranch> $branches
     */
    public function __construct(
        public SequenceBlockKind $kind,
        public string $label,
        public int $firstMessageIndex,
        public int $lastMessageIndex,
        public array $branches = [],
    ) {
        if ('' === trim($label)) {
            throw new InvalidArgumentException('Sequence block label must be non-empty.');
        }
        if (SequenceBlockKind::Rect === $kind && 1 !== preg_match(self::COLOR_PATTERN, $label)) {
            throw new InvalidArgumentException(\sprintf('Sequence rect expects a colour such as rgb(191, 223, 255), "%s" given.', $label));
        }
        if ($firstMessageIndex < 0 || $lastMessageIndex < 0 || $firstMessageIndex > $lastMessageIndex) {
            throw new InvalidArgumentException('Sequence block message range is invalid.');
        }
        foreach ($branches as $branch) {
            if ($branch->firstMessageIndex < $firstMessageIndex || $branch->lastMessageIndex > $lastMessageIndex) {
                throw new InvalidArgumentException('Sequence block branch must be inside its block range.');
            }
        }
    }
}
