<?php

declare(strict_types=1);

namespace Atelier\Diagram\Sequence;

/**
 * Fragment drawn around a run of messages, backed by its Mermaid keyword.
 *
 * Rect is the background highlight: its label is the colour.
 */
enum SequenceBlockKind: string
{
    case Loop = 'loop';
    case Alt = 'alt';
    case Opt = 'opt';
    case Par = 'par';
    case Critical = 'critical';
    case Break = 'break';
    case Rect = 'rect';

    /**
     * Keyword that opens a further branch, null when the kind has one branch only.
     */
    public function branchKeyword(): ?string
    {
        return match ($this) {
            self::Alt => 'else',
            self::Par => 'and',
            self::Critical => 'option',
            self::Loop, self::Opt, self::Break, self::Rect => null,
        };
    }
}
