---
order: 35
title: Troubleshooting
description: Common parse errors and what to write instead, and fixes for drawings that look wrong: the theme, text overflow, layout differences, toMermaid() failures.
---
# Troubleshooting

Start with the message. Every parse error names a line and a code, and most say what to write instead. Print it with the code frame:

```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Parser\Support\ParserDiagnosticFormatter;

$result = Diagram::tryFromMermaid($source);
if ($result->isFailure()) {
    echo ParserDiagnosticFormatter::format($result->getDiagnostic()), "\n";
}
```

[Diagnostic codes](../reference/diagnostic-codes.md) lists every code. Each type page has an Errors section with the messages of its grammar. Those tables, and the one below, quote the diagnostic's message; `ParseException::getMessage()` adds the place, as in ` at line 2: "namespace Shapes {"`.

- [Parse errors](#parse-errors)
- [A builder throws](#a-builder-throws)
- [The drawing looks wrong](#the-drawing-looks-wrong)
- [toMermaid() fails](#tomermaid-fails)

## Parse errors

| Message | Cause | Fix |
|---|---|---|
| `Unknown diagram header "sequence", did you mean "sequenceDiagram"?` | a misspelt header | write the suggested header |
| `Mermaid "quadrantChart" diagrams are not supported, expected …` | a Mermaid type this package does not read | see the [compatibility matrix](../reference/mermaid.md#compatibility-matrix) |
| `Cannot detect the diagram type of empty input` | nothing but blank lines, comments or frontmatter | add the diagram |
| `Unsupported flowchart syntax; it only changes the look: parse with strict: false to drop it` | a presentation statement this package does not draw, such as `click` | parse with `strict: false`, or remove it |
| `Unsupported flowchart syntax: the "@{ shape: … }" form is not supported; write the shape in brackets, as in "A[Label]" or "A{Label}"` | Mermaid's newer shape syntax | use the bracket shapes listed on the [flowchart page](../diagrams/flowchart.md#mermaid-syntax) |
| `Markdown labels are not supported; write the label without backticks` | a `` "`…`" `` Markdown string | write the label as plain text; `<br>` breaks a line |
| `Unsupported style property "font-style"; supported: fill, stroke, color, stroke-width, stroke-dasharray, font-weight; …` | a style this package cannot draw | remove the property, or parse with `strict: false` to drop the statement; see [Styling](styling.md) |
| `Flow subgraph must contain at least one node` | an empty `subgraph … end` | put a node in it, or remove it |
| `Unclosed class "Animal"` | a `{` with no `}` | close the block |
| `Commit id "a" is already used by another commit` | a git commit id used twice | give each commit its own id |
| `Sequence participant "A" is already declared` | `participant A` after a message that names `A` | declare participants before their first message |
| `Unsupported flowchart syntax`, on a line that ends in `%% …` | a comment after a statement | put the comment on a line of its own |
| `Parser source exceeds maximum size of … bytes` | the [input limits](untrusted-input.md#input-limits) | raise the limit, or shorten the source |

A message that ends in `parse with strict: false to drop it` is about presentation only: a lenient parse drops the statement and lists it in `getWarnings()`. Any other message is about the structure, and fails in both modes.

When a message says only `Unsupported … syntax`, look up the statement on the type page: its "Not supported" table lists what this package does not read, and what to write instead when there is a way.

## A builder throws

`build()` and `diagram()` check the model, and throw an `Exception\InvalidArgumentException` when it cannot be drawn. A builder with nothing in it throws, for every type but the git graph:

```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\InvalidArgumentException;

try {
    Diagram::flowchart()->diagram();
} catch (InvalidArgumentException $e) {
    echo $e->getMessage();   // Flowchart must contain at least one node.
}
```

State, git graph and Venn builders throw `Exception\InvalidDiagramException`, which extends it. Each type page's Builder API section says what each method refuses.

## The drawing looks wrong

**The theme does not apply.** A theme passed to `toSvg()` wins. Without one, the diagram's own theme applies: the one set with `withTheme()`, or by the source's `config: theme:` or init directive. Only `default`, `dark` and `neutral` select a preset; `forest` and `base` leave the default theme and add a warning. `themeVariables` are ignored. See [Theming](theming.md#which-theme-is-used).

**Mermaid's `neutral` looked different.** Mermaid's `neutral` is greyscale. `Theme::neutral()` is warm paper. For greyscale, use `Theme::mono()`.

**Text overflows its box.** Text is measured with Helvetica's character widths, not with the font that draws it. A wider font, such as a web font or a condensed one used by a viewer that lacks Helvetica and Arial, can draw past its box. Name a font close to Helvetica's widths, or one ending in `monospace`, which is measured wider; or raise `spacingUnit`.

**The layout differs from Mermaid's.** Positions are computed by this package, not by dagre or ELK. The structure is the same; the placement is not. `layout: elk` is ignored, with a warning. In a flowchart, changing the direction, the order of the statements or the subgraphs changes the layout.

**A style is missing.** In a class diagram, a `classDef` applies only to the classes given it above it, as in Mermaid, and a `classDef` below a `style` it would override is rejected. In a state diagram, `A:::name` on a line of its own is rejected: Mermaid gives no class there. See [Styling](styling.md#classes-and-the-order-they-apply-in).

**A label breaks where it should not, or does not break.** `<br>` breaks a line in the labels listed under [line breaks](../reference/mermaid.md#line-breaks); elsewhere it is drawn as text. Long flowchart, mindmap, timeline and sequence labels also wrap at a fixed width.

**`rsvg-convert` or another converter draws differently from the browser.** They lack the browser's fonts. Install the font the theme names, or pick one the converter has.

## toMermaid() fails

`toMermaid()` writes canonical Mermaid. A model built in PHP can hold what Mermaid cannot write; `toMermaid()` then throws an `Exception\InvalidArgumentException` naming the element:

```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\InvalidArgumentException;

try {
    Diagram::state()->transition('Draft', 'In review')->diagram()->toMermaid();
} catch (InvalidArgumentException $e) {
    echo $e->getMessage();
}
```

```text
Cannot render state diagram to Mermaid: state id "In review" is not a valid Mermaid identifier.
```

Use an id without spaces and put the text in the label: `->state('InReview', 'In review')`. Venn diagrams have no Mermaid form at all: `toMermaid()` and `toMarkdown()` throw for them.
