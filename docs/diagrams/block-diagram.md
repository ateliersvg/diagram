---
metaTitle: 'SVG Block diagram in PHP'
order: 130
title: Block
description: Blocks on a grid, groups and the links between them. Mermaid block-beta syntax, PHP builder, styles, layout, themes and errors.
---
# Block diagrams

A block diagram is a grid of labelled blocks, optionally framed in groups, joined by links.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/block-diagram-dark.svg">
<img src="../images/block-diagram.svg" alt="A block diagram on a three-column grid: LayoutSolver points to Grid and, labelled measures, to TextBlock; Grid points into a dashed group holding Rect and Insets">
</picture>
<figcaption>The example below: a grid of three columns, a group three columns wide, and labelled links.</figcaption>
</figure>

- [When to use](#when-to-use)
- [Example](#example)
- [Mermaid syntax](#mermaid-syntax)
- [Builder API](#builder-api)
- [Styling](#styling)
- [Layout and options](#layout-and-options)
- [Themes](#themes)
- [Round-trip](#round-trip)
- [Errors](#errors)
- [Model](#model)

## When to use

Use a block diagram when you place the parts yourself: a package map, the layers of a system, the pieces of a kernel. Blocks fill the grid you describe, in source order, as Mermaid's do; nothing is ranked or reordered.

Use a [flowchart](flowchart.md) instead when the layout should follow the links, and an [architecture diagram](architecture-diagram.md) for typed services in groups.

## Example

Building in PHP? Skip to [Builder API](#builder-api).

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

The same diagram, built in PHP:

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

Render either one with `$diagram->toSvg()`, or `Diagram::fromMermaid($source)->toSvg()` for the Mermaid text. Both give the figure above.

## Mermaid syntax

Header: `block-beta`. The bare `block` header reads the same grammar, unless the source is written in the dialect of earlier releases, below.

| Statement | Meaning |
|---|---|
| `Solver` / `Solver[Solver]` / `Solver["Layout solver"]` | block; several may share a line: `a b c` |
| `Grid:2` / `Grid["Grid"]:2` | block two columns wide |
| `columns 3` | columns of the diagram, or of the group it stands in; without it, one row |
| `space` / `space:2` | one or two empty cells |
| `block:Core` ... `end` | group, one level deep, with a grid of its own |
| `block:Core["Core"]:2` | group with a label, two columns wide; the width comes after the label |
| `Solver --> Grid` / `Solver --- Grid` / `Solver --x Grid` | link ending in an arrowhead, in nothing, or in a cross, as Mermaid draws it; more dashes (`--->`) draw the same link |
| `Solver -- "measures" --> Text` | labelled link |
| `Solver ==> Grid` / `Solver -.-> Grid` / `Solver === Grid` / `Solver -.- Grid` / `Solver == "measures" ==> Text` / `Solver -. "measures" .-> Text` | thick or dotted link, as Mermaid draws it; the link that closes sets the stroke and the head |
| `g --> c` | a link may end at a group: it meets the group's frame |
| `classDef`, `class`, `style` | styles, see [Styling](#styling) |

- Ids match `[A-Za-z_][A-Za-z0-9_]*`. A block and a group may not share an id.
- A link to an id never declared adds a block for it.
- `<br>` breaks a block, group or link label. See [line breaks](../reference/mermaid.md#line-breaks).
- The title comes from the frontmatter.

The dialect of earlier releases, still read under the bare `block` header when a line is `title …`, `block Solver […]`, `group Core […]` or `A -> B`:

| Statement | Meaning |
|---|---|
| `title Layout kernel` | title |
| `block Solver [LayoutSolver]` | block |
| `group Primitives [Primitives]` ... `end` | group, one level deep |
| `Solver -> Rect : places` | link with an optional label |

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

`toMermaid()` writes it back as `block-beta`.

**Not supported.** Mermaid's documentation has 30 block examples: 9 read as written, 3 read in lenient mode, 18 are rejected.

| Mermaid feature | Here | Write instead |
|---|---|---|
| shapes other than the rectangle: `a("x")`, `a(["x"])`, `a[["x"]]`, `a[("x")]`, `a(("x"))`, `a>"x"]`, `a{"x"}`, `a{{"x"}}`, `a[/"x"/]`, `a((("x")))` | rejected | `a["x"]` |
| block arrows: `a<["Label"]>(right)` | rejected | a link |
| an anonymous group: `block` ... `end` | rejected | `block:id` ... `end` |
| a group inside a group | rejected | one level of groups |
| a block declared inside a link: `a["A"] --> b["B"]` | rejected | declare the blocks, then link them |
| a circle end, `a --o b` | rejected | `-->`, `---` or `--x` |
| a head at the start, `a <--> b`, `a x--x b` | rejected | one link each way |
| `block:id:2["Label"]` | rejected | `block:id["Label"]:2`, the one form Mermaid reads |
| `a:::name` | rejected, in lenient mode too | `class a name` |
| `classDef default …` | rejected, or dropped when lenient | a class given to each block |
| a style ending in `;`, or with a property outside the supported set | rejected, or dropped when lenient | `fill:#969,stroke:#333` |

## Builder API

`Diagram::block()` returns a `BlockDiagramBuilder`. Its methods return the builder, except `diagram()` and `build()`.

`block()`
: Declares a block. A block declared between `beginGroup()` and `endGroup()` joins that group. A duplicate id throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Block id. |
  | `$label` | `?string` | Label; the id by default. |
  | `$width` | `int` | Columns it spans, `1` by default. |

`space()`
: Leaves empty cells.

  | Argument | Type | Description |
  |---|---|---|
  | `$width` | `int` | Cells left empty, `1` by default. |

`relationship()`
: Adds a link between blocks or groups. An id that names neither becomes a block labelled with it.

  | Argument | Type | Description |
  |---|---|---|
  | `$from` | `string` | Source block or group id. |
  | `$to` | `string` | Target block or group id. |
  | `$label` | `?string` | Link label. |
  | `$line` | `FlowLine` | Stroke: `Solid` (default), `Dotted` (`-.->`) or `Thick` (`==>`). |
  | `$head` | `ArrowHead` | Head at the target: `Arrow` (default), `None` (`---`) or `Cross` (`--x`); `Open` cannot be written to Mermaid. |

`columns()`
: Sets the columns of the diagram, or of the open group. Below 1 throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$columns` | `int` | Number of columns. |

`beginGroup()`
: Opens a group. Opening one inside another throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Group id. |
  | `$label` | `?string` | Label; the id by default, and drawn only when it differs from the id. |
  | `$width` | `int` | Columns it spans, `1` by default. |

`endGroup()`
: Closes the open group. Without one, it throws.

`classDef()`
: Defines a style class, as `classDef`. The name `default` throws when the diagram is built: Mermaid applies it only to the blocks with no class.

  | Argument | Type | Description |
  |---|---|---|
  | `$name` | `string` | Class name. |
  | `$style` | `Style` or `string` | A `Model\Style`, or Mermaid's form: `'fill:#fee2e2,stroke:#b91c1c'`. |

`addClass()`
: Gives a class to blocks, as `class`. An id that names no block declares one.

  | Argument | Type | Description |
  |---|---|---|
  | `$class` | `string` | Class name. |
  | `...$ids` | `string` | Block ids. |

`style()`
: Styles one block on top of its classes, as `style`. A group takes no style: building throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Block id. |
  | `$style` | `Style` or `string` | The style. |

`title()`
: Sets the title, drawn above the grid and written as frontmatter.

  | Argument | Type | Description |
  |---|---|---|
  | `$text` | `string` | Title; a blank one throws. |

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Returns the immutable `BlockDiagram`. A diagram without a block, a group left open and a group without a block throw.

## Styling

A block diagram reads `classDef`, `class` and `style`, in strict and lenient mode, and draws them where Mermaid draws them the same way:

```mermaid
block-beta
    columns 2
    api["API"] db["Database"]
    api --> db
    classDef store fill:#fef3c7,stroke:#b45309
    class db store
    style api stroke-width:3px
```

The builder has the same statements: `classDef()`, `addClass()` and `style()`.

- A style takes `fill`, `stroke`, `stroke-width`, `stroke-dasharray`, `color` (the text) and `font-weight`. A colour is a `#hex` or a name.
- A block takes its classes, then its own `style`. A later `style` of the same block replaces the earlier one.
- Mermaid styles only a block declared above the statement, so a `class` or `style` before its block is rejected.
- Mermaid draws a group's classes over its style, so a group takes neither. It applies `default` only to the blocks with no class, so `classDef default` is rejected.
- In lenient mode, each statement these rules reject is dropped, and listed by `Diagram::tryFromMermaid()` as a warning.
- `a:::name` is not read, in lenient mode either: write `class a name`.

[Styling](../guides/styling.md) compares the style statements of every type.

## Layout and options

| Setting | Default | Effect |
|---|---|---|
| `columns()` / `columns` | one row | columns of the grid, or of a group's |
| a width (`:2`) | `1` | columns a block, a space or a group spans |
| `beginGroup()` / `block:id` | none | a dashed frame with a grid of its own |
| `title()` / frontmatter `title:` | none | title above the grid |

How it is drawn (`Layout\Block\BlockLayoutEngine`), as Mermaid lays out its grid:

- Blocks, spaces and groups fill the cells row by row in source order, each spanning its width. Every block of a grid has the same size, two spacing units apart, more where a link label stands between two blocks.
- A group is a block with a grid of its own, framed in dashes, its label inside the frame when it differs from its id.
- A link runs straight between the centres of its blocks, cut at their borders, or through the gaps when a block stands in the way. Its label sits half way, above a line across or left of a line down, on a halo; on a slanted line, over it. The line stops at the base of its arrowhead; with no head, or a cross, it reaches the block.

## Themes

| Theme field | Used for |
|---|---|
| `nodeFillColor` | blocks, and group frames at 70% opacity |
| `mutedTextColor` | block outlines, dashed group frames and group labels |
| `edgeColor` | links and arrowheads |
| `textColor` | block labels (bold) and link labels |
| `backgroundColor` | the halo behind link labels |
| `fontFamily`, `fontSize`, `spacingUnit`, `strokeWidth` | text, gaps and lines |

`Theme::mono()` on the example: black and white, and the grid unchanged.

<img src="../images/gallery/block-diagram-mono.svg" alt="The layout kernel in the mono preset: white blocks with dark outlines and a dashed group frame">

See [Theming](../guides/theming.md).

## Round-trip

`$diagram->toMermaid()` on the example writes the example back, byte for byte.

- The canonical form is `block-beta`, under either header; the dialect of earlier releases is written in it too.
- Every block is written `id["Label"]`, one per line; a label equal to the id is written too.
- A link label is written `a -- "label" --> b` (`==` and `==>` for a thick link, `-.` and `.->` for a dotted one); a line break is written `<br/>`.
- The title is written in the frontmatter, the styles after the structure.
- `toMermaid()` rejects what Mermaid cannot read: a label that holds a double quote, a block id that is a Mermaid keyword (`end`, `space`, `class`…).
- Lost: the length of a link (`--->` is written `-->`), and what lenient mode drops.

## Errors

| You write | Message | Write instead |
|---|---|---|
| `db(("DB"))` | `Unsupported block diagram syntax` | `db["DB"]` |
| `a<["Label"]>(right)` | `Unsupported block diagram syntax: block arrows are not supported` | a link |
| `block:g:2["G"]` | `Unsupported block diagram syntax: Mermaid reads the span after the label, as in "block:id[\"Label\"]:2"` | `block:g["G"]:2` |
| `block` ... `end` | `A block group needs an id, written "block:id"` | `block:g` ... `end` |
| `style a fill:#969` above the line declaring `a` | `"a" names no block declared above: Mermaid styles only those; it only changes the look: parse with strict: false to drop it` | the `style` below the block |


Errors common to every type are in [Troubleshooting](../guides/troubleshooting.md).

## Model

`Atelier\Diagram\Block\`, all `final readonly`:

- `BlockDiagram`: `nodes` (at least one), `groups`, `relationships`, `title`, `styles` (a `Model\StyleSheet`), `columns`, `order` (the blocks outside groups, the groups and the spaces, in source order: an id, or the width of a space).
- `BlockNode`: `id`, `label`, `groupId`, `width`.
- `BlockGroup`: `id`, `label`, `nodeIds`, `width`, `columns`, `order`.
- `BlockRelationship`: `from`, `to`, `label`.
