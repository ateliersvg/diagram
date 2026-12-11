<?php

declare(strict_types=1);

namespace Atelier\Diagram\Parser\Support;

use Atelier\Diagram\Model\Style;
use Atelier\Diagram\Parser\Line;

/**
 * Follows the order of the class diagram style statements, and rejects the
 * ones Mermaid would draw otherwise than the model.
 *
 * Mermaid's class diagram applies each statement once, when it reads it: a
 * `classDef` pushes its properties to the classes that have it at that
 * moment, matching the class name within their class list, and a `style`
 * pushes its own. The model applies the classes in the order they were
 * defined, then the style. The two agree when every class is given before
 * the `classDef` that styles it, no `classDef` name sits within another
 * class name, and no `style` sets a property a later `classDef` sets too.
 *
 * @internal used by ClassDiagramParser
 */
final class ClassStyleOrder
{
    /**
     * @var array<string, list<string>> declared class id => style classes given to it
     */
    private array $classes = [];

    /**
     * @var array<string, true> style class names given so far
     */
    private array $given = [];

    /**
     * @var list<string> classDef names, in the order they were last defined
     */
    private array $defined = [];

    /**
     * @var array<string, array<string, true>> class id => properties its style sets
     */
    private array $styled = [];

    private ?Line $default = null;

    public function declare(string $id): void
    {
        if (isset($this->classes[$id])) {
            return;
        }
        if (null !== $this->default) {
            throw ParseErrors::syntax($this->default, \sprintf('Class "%s" is declared below classDef default, which Mermaid gives only to the classes above it', $id), ParserDiagnosticCode::UnsupportedSyntax);
        }
        $this->classes[$id] = [];
    }

    public function give(Line $line, string $id, string $class): void
    {
        $this->known($line, $id);
        foreach ($this->defined as $name) {
            if ($name === $class) {
                throw ParseErrors::syntax($line, \sprintf('Style class "%s" is given below its classDef: Mermaid styles only the classes given it above', $class), ParserDiagnosticCode::UnsupportedSyntax);
            }
            if (str_contains($class, $name)) {
                throw ParseErrors::syntax($line, \sprintf('Style class "%s" holds the name of classDef "%s" above: Mermaid would match it', $class, $name), ParserDiagnosticCode::UnsupportedSyntax);
            }
        }
        $this->classes[$id][] = $class;
        $this->given[$class] = true;
    }

    public function define(Line $line, string $name, Style $style): void
    {
        self::firstIsWord($line, $style);
        if ('default' !== $name && str_contains('default', $name)) {
            throw ParseErrors::syntax($line, \sprintf('classDef "%s" would style every class: Mermaid matches it within "default"', $name), ParserDiagnosticCode::UnsupportedSyntax);
        }
        foreach (array_keys($this->given) as $class) {
            if ($class !== $name && str_contains($class, $name)) {
                throw ParseErrors::syntax($line, \sprintf('classDef "%s" would style class "%s" too: Mermaid matches a name within another', $name, $class), ParserDiagnosticCode::UnsupportedSyntax);
            }
        }
        if (\in_array($name, $this->defined, true) && end($this->defined) !== $name) {
            throw ParseErrors::syntax($line, \sprintf('classDef "%s" is defined again below another classDef: Mermaid applies them in the order written', $name), ParserDiagnosticCode::UnsupportedSyntax);
        }
        foreach ($this->classes as $id => $classes) {
            if (('default' === $name || \in_array($name, $classes, true)) && [] !== array_intersect_key($style->properties, $this->styled[$id] ?? [])) {
                throw ParseErrors::syntax($line, \sprintf('classDef "%s" comes below the style of class "%s": Mermaid would draw the classDef over it', $name, $id), ParserDiagnosticCode::UnsupportedSyntax);
            }
        }

        $this->defined = [...array_values(array_diff($this->defined, [$name])), $name];
        if ('default' === $name) {
            $this->default = $line;
        }
    }

    public function style(Line $line, string $id, Style $style): void
    {
        $this->known($line, $id);
        self::firstIsWord($line, $style);
        $this->styled[$id] = [...$this->styled[$id] ?? [], ...array_fill_keys(array_keys($style->properties), true)];
    }

    private function known(Line $line, string $id): void
    {
        if (!isset($this->classes[$id])) {
            throw ParseErrors::syntax($line, \sprintf('"%s" names no class declared above: Mermaid styles only those', $id), ParserDiagnosticCode::SemanticError);
        }
    }

    /**
     * Mermaid's class diagram lexer reads the first property as a word.
     */
    private static function firstIsWord(Line $line, Style $style): void
    {
        if (str_contains((string) array_key_first($style->properties), '-')) {
            throw ParseErrors::syntax($line, 'Mermaid\'s class diagram grammar reads no hyphen in the first property: write fill, stroke or color first', ParserDiagnosticCode::UnsupportedSyntax);
        }
    }
}
