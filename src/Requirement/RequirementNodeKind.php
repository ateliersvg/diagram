<?php

declare(strict_types=1);

namespace Atelier\Diagram\Requirement;

use Atelier\Diagram\Exception\InvalidArgumentException;

enum RequirementNodeKind: string
{
    case Requirement = 'requirement';
    case Element = 'element';

    /**
     * The fields Mermaid reads in a node of this kind, each with the values
     * it takes, or null for any text. Mermaid reads their names in any case.
     *
     * @return array<string, list<string>|null>
     */
    public function fields(): array
    {
        return match ($this) {
            self::Requirement => ['id' => null, 'text' => null, 'risk' => ['low', 'medium', 'high'], 'verifyMethod' => ['analysis', 'demonstration', 'inspection', 'test']],
            self::Element => ['type' => null, 'docref' => null],
        };
    }

    public static function fromKeyword(string $keyword): self
    {
        return match ($keyword) {
            self::Requirement->value => self::Requirement,
            self::Element->value => self::Element,
            default => throw new InvalidArgumentException(\sprintf('Unsupported requirement diagram node kind "%s".', $keyword)),
        };
    }
}
