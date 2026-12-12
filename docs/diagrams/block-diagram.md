---
order: 130
title: Block
---
# Block Diagrams

A block diagram is a set of rectangular blocks, optional one-level groups that frame related blocks, and directed connectors between them.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/block-diagram-dark.svg">
<img src="../images/block-diagram.svg" alt="A block diagram on a three-column grid: LayoutSolver points to Grid and, labelled measures, to TextBlock; Grid points into a Primitives group holding Rect and Insets">
</picture>
<figcaption>The example below: a grid of three columns, a group three columns wide, and labelled links.</figcaption>
</figure>

- [Overview](#overview)
- [Format](#format)
- [Builder API](#builder-api)
- [Options](#options)
- [Themes](#themes)
- [Parse](#parse)
- [Debug](#debug)

## Overview

The model lives in `Atelier\Diagram\Block\`: `BlockDiagram`, `BlockNode` (`id`, `label` defaulting to the id, optional `groupId`), `BlockGroup` (`id`, `label`, member node ids), and `BlockRelationship` (`from`, `to`, optional label). All model classes are immutable.

Reach for it for generic composition sketches: architecture notes, package maps, or layout-kernel diagrams where plain blocks, clusters, and directed connectors are enough. It is not a graph solver: blocks fill the grid you describe in source order, as Mermaid's do, and relationships run straight between blocks, bending through the gaps when another block is in the way. Use a [flowchart](flowchart.md) when you need process steps and decisions, or an [architecture diagram](architecture-diagram.md) for typed service topology.

## Format

`toMermaid()` writes Mermaid's own `block-beta` grammar, so the output renders in Mermaid and anything written for Mermaid within this subset renders here:

<!-- example: ../examples/block-diagram.mmd -->
```mermaid
---
title: Layout kernel
---
block-beta
    columns 3
    Grid["Grid"]
    Solver["LayoutSolver"]
    Text["TextBlock"]
    block:Primitives["Primitives"]:3
        Rect["Rect"]
        Insets["Insets"]
    end
    Solver --> Grid
    Solver -- "measures" --> Text
    Grid --> Rect
```

Ids match `[A-Za-z_][A-Za-z0-9_]*`. A block is `id`, `id["Label"]` or `id[Label]`, and several may share a line. `block:id ... end` frames a group, one level deep: nested groups are rejected, never skipped. `columns 3` sets the columns of the diagram, or of the group it stands in; without it, every block sits on one row, as in Mermaid. `space` and `space:2` leave cells empty, and `:2` after a block (`id["Label"]:2`) or a group (`block:id["Label"]:2`, the span after the label) makes it span two columns. A relationship may end at a group. All of them are kept and written back. The title travels in the frontmatter. Relationship endpoints are declared on first use.

The same grammar is read under the bare `block` header. With `block Solver [Solver]` and `group Core [Core]` lines, that header is the Atelier dialect of earlier releases, which still parses:

<!-- mermaid-check: skip -->
```mermaid
block
    title Layout kernel
    block Solver [LayoutSolver]
    group Primitives [Primitives]
        block Rect [Rect]
    end
    Solver -> Rect : places
```

Full grammar: [Mermaid support](../mermaid.md#block-diagram-subset).

## Builder API

`BlockDiagramBuilder` (or `Diagram::block()`, which returns it) is the one way to build the model:

<!-- example: ../examples/block-diagram.php -->
```php
use Atelier\Diagram\Diagram;

$diagram = Diagram::block()
    ->title('Layout kernel')
    ->columns(3)
    ->block('Grid', 'Grid')
    ->block('Solver', 'LayoutSolver')
    ->block('Text', 'TextBlock')
    ->beginGroup('Primitives', 'Primitives', 3)
        ->block('Rect', 'Rect')
        ->block('Insets', 'Insets')
    ->endGroup()
    ->relationship('Solver', 'Grid')
    ->relationship('Solver', 'Text', 'measures')
    ->relationship('Grid', 'Rect')
    ->diagram();
```

`$diagram->toSvg()` returns the SVG of the figure above, `$diagram->toMermaid()` its Mermaid source.

`title()`
: Sets a title, written to Mermaid as a frontmatter block.

  | Argument | Type | Description |
  |---|---|---|
  | `$text` | `string` | Non-empty title. |

`block()`
: Declares a block. Blocks declared between `beginGroup()` and `endGroup()` join that group.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Unique block identifier. |
  | `$label` | `?string` | Display label; defaults to `$id`. |
  | `$width` | `int` | Columns it spans, 1 by default (`id:2`). |

`space()`
: Leaves cells empty (`space`, `space:2`).

  | Argument | Type | Description |
  |---|---|---|
  | `$width` | `int` | Cells left empty, 1 by default. |

`columns()`
: Sets the columns of the grid, or of the open group's (`columns 3`). Without it, the blocks sit on one row.

  | Argument | Type | Description |
  |---|---|---|
  | `$columns` | `int` | At least 1. |

`beginGroup()`
: Opens a one-level group. Nested groups and duplicate ids throw.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Unique group identifier. |
  | `$label` | `?string` | Display label; defaults to `$id`, and shown only when it differs from it. |
  | `$width` | `int` | Columns it spans, 1 by default (`block:id:2`). |

`endGroup()`
: Closes the current group. Throws if none is open.

`relationship()`
: Adds a directed connector between blocks or groups, and auto-declares an unknown endpoint as a block with its id as label.

  | Argument | Type | Description |
  |---|---|---|
  | `$from` | `string` | Source block identifier. |
  | `$to` | `string` | Target block identifier. |
  | `$label` | `?string` | Optional connector label. |

`classDef()` / `addClass()` / `style()`
: Style blocks as Mermaid's `classDef`, `class` and `style` do, on top of the theme. `classDef default` and a style of a group throw when the diagram is built.

  | Argument | Type | Description |
  |---|---|---|
  | `$name` / `$class` | `string` | Class name, a word. |
  | `$style` | `Style\|string` | Properties such as `'fill:#fee2e2,stroke:#b91c1c'`. |
  | `...$ids` / `$id` | `string` | Blocks to style; an id that names none declares one. |

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Assembles the immutable `BlockDiagram`. An open group, an empty diagram, or a group without members throws.

## Options

| Setting | Default | Effect |
|---|---|---|
| `title(string)` | none | heading above the grid; it reserves vertical space |
| `columns(int)` | one row | columns of the grid, or of the open group's |
| `beginGroup()` / `endGroup()` | none | dashed frame holding a grid of its own |

- **Determinism**: layout is source-order based and deterministic; the same model always yields the same SVG.

`Layout\Block\BlockLayoutEngine` follows Mermaid's grid: the blocks, groups and spaces fill `columns` cells row by row in source order, each spanning its width. A cell is as wide as the widest block per column and as tall as the tallest, so the blocks of a grid share one size, two spacing units apart, more where a relationship label stands between them; a group is a block with a grid of its own, under a header band for its label. A relationship is a straight line between the centres of its blocks (or of a group's frame), cut at their borders, or the shortest bent path through the gaps when another block stands in the way. Blocks render as rounded rectangles with their label in bold (Mermaid never shows the id); group frames are dashed and light; relationship labels sit over a background halo and are placed to avoid overlapping blocks and group labels.

## Themes

Block diagrams use `nodeFillColor` for block boxes, `mutedTextColor` for block and group borders and the group label, `edgeColor` for connectors and arrowheads, and `textColor` for labels.

A block can override the theme with `classDef`, `class` and `style`, read from a source or set on the builder: fill, stroke, stroke width, dashes, text colour and bold. See [Mermaid support](../mermaid.md#block-diagram-subset).

All presets apply (`Theme::default()`, `dark()`, `blueprint()`, `mono()`, `neutral()`). See [Theming](../theming.md).

<img src="../images/block-diagram-theme.svg" alt="The same block diagram in the mono preset">

`Theme::mono()` on the same blocks. Groups are drawn as outlines, which is why they read without a fill colour.

## Parse

Header keyword: `block-beta` (Mermaid grammar) or `block` (Mermaid grammar, or the earlier Atelier dialect).

```php
$diagram = Diagram::fromMermaid($source);        // throws ParseException
$result  = Diagram::tryFromMermaid($source);      // non-throwing ParseResult
```

`toMermaid()` / `toMarkdown()` serialize a built model back as `block-beta`, with the title in the frontmatter; labels are written in double quotes, so a label holding a double quote is rejected; a line break is written as `<br/>`. Full grammar and round-trip rules: [Mermaid support](../mermaid.md#block-diagram-subset).

## Debug

On a rejected source, inspect `ParseResult::getDiagnostic()` (a `ParserDiagnostic` with a message, a stable `code`, and a source span) or catch `ParseException` (`getLineNumber()`, `getSourceLine()`). Render a code frame with `ParserDiagnosticFormatter`:

```php
$result = Diagram::tryFromMermaid($source);
if ($result->isFailure()) {
    echo \Atelier\Diagram\Parser\Support\ParserDiagnosticFormatter::format($result->getDiagnostic());
}
```

See [parser diagnostics](../mermaid.md#debugging).
