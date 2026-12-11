<?php

declare(strict_types=1);

namespace Atelier\Diagram\Parser\Support;

/**
 * What to write instead, for the statements an author most often gets
 * wrong or reaches for outside the supported subset.
 *
 * @internal
 */
final class SyntaxHints
{
    /**
     * Grammar name, as ParseErrors::unsupported() is given it => statement
     * pattern => hint.
     */
    private const array HINTS = [
        'flowchart' => [
            '/(?<![-=.<])->/' => 'a link takes two dashes, as in "A --> B"',
            '/@\{/' => 'the "@{ shape: … }" form is not supported; write the shape in brackets, as in "A[Label]" or "A{Label}"',
            '/<[-=.]{2,}>/' => 'bidirectional links are not supported; write one link each way',
            '/[-=.]{2,}o(?=[\s|]|$)/' => 'circle-ended links are not supported; use "-->", "---", "-.->" or "==>"',
            '/\[[\/\\\\]/' => 'slanted shapes such as "[/Label/]" are not supported',
        ],
        'state diagram' => [
            '/^--$/' => 'concurrency regions ("--") are not supported',
            '/(?<![-<])->/' => 'a transition takes two dashes, as in "A --> B"',
        ],
        'sequence diagram' => [
            '/^(?:create|destroy)\s/' => 'participant creation and destruction are not supported',
            '/^box\b/' => '"box" groups are not supported',
            '/^autonumber\s+(?!off$)\S/' => 'a numbered autonumber is not supported; write "autonumber" alone',
        ],
        'gitGraph' => [
            '/\border\s*:/' => '"order:" on a branch is not supported',
        ],
        'gantt chart' => [
            '/^(?:(?:excludes|includes)\s|inclusiveEndDates\b|weekday\s+(?:monday|tuesday|wednesday|thursday|friday|saturday|sunday)\b|weekend\s+(?:friday|saturday)\b)/i' => 'excludes, includes, weekend, weekday and inclusiveEndDates move task dates and are not supported',
            '/:(?:[^,]*,)*\s*vert\s*(?:,|$)/' => 'the "vert" tag is not supported',
        ],
        'block diagram' => [
            '/<\[/' => 'block arrows are not supported',
        ],
    ];

    private function __construct()
    {
    }

    public static function for(string $grammar, string $statement): ?string
    {
        // Labels can hold anything: the hints read the rest of the statement.
        $structure = (string) preg_replace(['/"[^"]*"/', '/\|[^|]*\|/', '/([\[({])([\/\\\\]?)[^\])}"]*/'], ['""', '||', '$1$2'], trim($statement));
        foreach (self::HINTS[$grammar] ?? [] as $pattern => $hint) {
            if (1 === preg_match($pattern, $structure)) {
                return $hint;
            }
        }

        return null;
    }
}
