<?php

declare(strict_types=1);

namespace Atelier\Diagram\Renderer\Markdown;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Model\Title;

/**
 * Shared validation for Mermaid serializer output.
 *
 * @internal
 */
final class MermaidSerializable
{
    private function __construct()
    {
    }

    public static function strictId(string $id, string $diagram, string $what): void
    {
        if (1 !== preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $id)) {
            throw new InvalidArgumentException(\sprintf('Cannot render %s to Mermaid: %s "%s" is not a supported identifier.', $diagram, $what, $id));
        }
    }

    public static function fieldName(string $name, string $diagram): void
    {
        if (1 !== preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $name)) {
            throw new InvalidArgumentException(\sprintf('Cannot render %s to Mermaid: field name "%s" is not a supported identifier.', $diagram, $name));
        }
    }

    public static function token(string $token, string $diagram, string $what): void
    {
        if (1 !== preg_match('/^\S+$/', $token)) {
            throw new InvalidArgumentException(\sprintf('Cannot render %s to Mermaid: %s "%s" is not a supported token.', $diagram, $what, $token));
        }
    }

    public static function text(string $text, string $diagram, string $what, string $unsupportedPattern, string $unsupportedMessage): void
    {
        if (1 === preg_match($unsupportedPattern, $text)) {
            throw new InvalidArgumentException(\sprintf('Cannot render %s to Mermaid: %s %s.', $diagram, $what, $unsupportedMessage));
        }

        self::nonEmpty($text, $diagram, $what);
    }

    public static function nonEmpty(string $text, string $diagram, string $what): void
    {
        if ('' === trim($text)) {
            throw new InvalidArgumentException(\sprintf('Cannot render %s to Mermaid: %s must not be empty.', $diagram, $what));
        }
    }

    /**
     * Frontmatter block carrying the title, the one form every Mermaid
     * diagram type reads.
     *
     * @return list<string>
     */
    public static function frontmatter(?Title $title, string $diagram): array
    {
        if (null === $title) {
            return [];
        }

        $text = $title->text;
        if (1 === preg_match('/[\r\n]/', $text)) {
            throw new InvalidArgumentException(\sprintf('Cannot render %s to Mermaid: title contains a line break.', $diagram));
        }

        // YAML reads a bare null, boolean or number as such, not as text.
        $scalar = '/^(?:~|null|true|false|yes|no|on|off|[-+]?(?:\.[0-9]+|[0-9][0-9_]*(?:\.[0-9]*)?)(?:e[-+]?[0-9]+)?|0x[0-9a-f]+|0o[0-7]+)$/i';
        if (1 !== preg_match('/^[A-Za-z0-9][^:#"\'\\\\]*$/', $text) || $text !== trim($text) || 1 === preg_match($scalar, $text)) {
            $text = '"'.addcslashes($text, '"\\').'"';
        }

        return ['---', 'title: '.$text, '---'];
    }

    /**
     * Each line break written as `<br/>`, which Mermaid draws as one.
     */
    public static function lineBreaks(string $text): string
    {
        if (1 !== preg_match('/[\r\n]/', $text)) {
            return $text;
        }

        // Written as it reads back: a break ends and starts a line, so the
        // spaces around it draw nothing. A break at either end is a line.
        return (string) preg_replace('/[ \t]*(?:\r\n?|\n)[ \t]*/', '<br/>', $text);
    }

    /**
     * Wraps a label in double quotes when it holds characters Mermaid reads
     * as syntax. A double quote inside is written as Mermaid's `#quot;`, a
     * line break as `<br/>`.
     */
    public static function label(string $text, string $diagram, string $what): string
    {
        self::nonEmpty($text, $diagram, $what);
        $text = self::lineBreaks($text);

        // A leading slash or backslash would open a slanted shape: `A[/x/]`.
        if (1 !== preg_match('/[\[\](){}|<>;&"]|^[\/\\\\]/', $text)) {
            return $text;
        }

        return '"'.str_replace('"', '#quot;', $text).'"';
    }
}
