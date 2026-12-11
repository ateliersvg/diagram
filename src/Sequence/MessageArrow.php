<?php

declare(strict_types=1);

namespace Atelier\Diagram\Sequence;

use Atelier\Diagram\Model\ArrowHead;

/**
 * Message line and arrowhead, backed by the Mermaid arrow token.
 */
enum MessageArrow: string
{
    case Solid = '->>';
    case Dashed = '-->>';
    case SolidLine = '->';
    case DashedLine = '-->';
    case SolidCross = '-x';
    case DashedCross = '--x';
    case SolidAsync = '-)';
    case DashedAsync = '--)';

    public function isDashed(): bool
    {
        return str_starts_with($this->value, '--');
    }

    public function head(): ArrowHead
    {
        return match ($this) {
            self::Solid, self::Dashed => ArrowHead::Arrow,
            self::SolidLine, self::DashedLine => ArrowHead::None,
            self::SolidCross, self::DashedCross => ArrowHead::Cross,
            self::SolidAsync, self::DashedAsync => ArrowHead::Open,
        };
    }
}
