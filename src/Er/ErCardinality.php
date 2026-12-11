<?php

declare(strict_types=1);

namespace Atelier\Diagram\Er;

use Atelier\Diagram\Exception\InvalidArgumentException;

/**
 * Crow's-foot cardinality at one end of a relationship.
 *
 * Mermaid writes each end as a mirrored pair: `||--o{` reads "exactly one"
 * on the left and "zero or more" on the right. The case value is the form
 * kept for backward compatibility; left() and right() give the token for
 * each side.
 */
enum ErCardinality: string
{
    case ZeroOrOne = '|o';
    case ExactlyOne = '||';
    case ZeroOrMore = 'o{';
    case OneOrMore = '|{';

    /**
     * Token written on the left of the relationship line.
     */
    public function left(): string
    {
        return match ($this) {
            self::ZeroOrOne => '|o',
            self::ExactlyOne => '||',
            self::ZeroOrMore => '}o',
            self::OneOrMore => '}|',
        };
    }

    /**
     * Token written on the right of the relationship line.
     */
    public function right(): string
    {
        return match ($this) {
            self::ZeroOrOne => 'o|',
            self::ExactlyOne => '||',
            self::ZeroOrMore => 'o{',
            self::OneOrMore => '|{',
        };
    }

    /**
     * Reads a token written on either side.
     */
    public static function fromToken(string $token): self
    {
        return match ($token) {
            '|o', 'o|' => self::ZeroOrOne,
            '||' => self::ExactlyOne,
            '}o', 'o{' => self::ZeroOrMore,
            '}|', '|{' => self::OneOrMore,
            default => throw new InvalidArgumentException(\sprintf('Unsupported ER cardinality "%s".', $token)),
        };
    }
}
