---
order: 100
title: Mindmap
description: Ideas branching from one root. Mermaid mindmap syntax, PHP builder, layout, themes and errors.
---
# Mindmap diagrams

A mindmap is one tree: a central idea, its branches, and the nodes under them.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/mindmap-diagram-dark.svg">
<img src="../images/mindmap-diagram.svg" alt="A mindmap around a circular Atelier root, with Layout, Diagram and SVG branches and their children, in several node shapes">
</picture>
<figcaption>The example below: a circle root, square, rounded, hexagon and cloud nodes.</figcaption>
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

Use a mindmap to break one idea into a hierarchy: a package's features, a product's capabilities, a roadmap.

Use a [flowchart](flowchart.md) instead when nodes link across branches, not only to their parent.

## Example

<!-- example: ../examples/mindmap-diagram.mmd -->
```mermaid
mindmap
  root((Atelier))
    layout[Layout]
      Grid
      Stack
    diagram(Diagram)
      seq{{Sequence}}
      Timeline
    svg)SVG(
      Optimizer
      Sanitizer
```

The same diagram, built in PHP:

<!-- example: ../examples/mindmap-diagram.php -->
```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Mindmap\MindmapShape;

$diagram = Diagram::mindmap()
    ->root('Atelier', 'root', MindmapShape::Circle)
    ->child('root', 'Layout', 'layout', MindmapShape::Square)
    ->child('layout', 'Grid')
    ->child('layout', 'Stack')
    ->child('root', 'Diagram', 'diagram', MindmapShape::Rounded)
    ->child('diagram', 'Sequence', 'seq', MindmapShape::Hexagon)
    ->child('diagram', 'Timeline')
    ->child('root', 'SVG', 'svg', MindmapShape::Cloud)
    ->child('svg', 'Optimizer')
    ->child('svg', 'Sanitizer')
    ->diagram();
```

Render either one with `$diagram->toSvg()`, or `Diagram::fromMermaid($source)->toSvg()` for the Mermaid text. Both give the figure above.

## Mermaid syntax

Header: `mindmap`. Indentation carries the structure.

| Statement | Meaning |
|---|---|
| `Atelier` / `root((Atelier))` | the root: the first node, the least indented |
| `  Layout` | a child of the closest node above it that sits further left |
| `id[Square]` / `id(Rounded)` / `id((Circle))` | square, rounded, circle |
| `id))Bang((` / `id)Cloud(` / `id{{Hexagon}}` | bang, cloud, hexagon |
| `id["Mermaid (in, out)"]` | quoted label, for text that holds brackets |
| `` id["`**Bold** text`"] `` | Markdown string on one line, read as its text: `Bold text` |
| `::icon(fa fa-book)` | icon of the node above; kept and written back, not drawn |
| `:::urgent large` | classes of the node above; kept and written back, not drawn |

- Indentation is relative and in spaces: a node hangs under the closest node above it that is indented less, whatever the number of spaces.
- A node without a shape is drawn as a rounded box. As in Mermaid, the opening delimiter decides the shape: `a(b]` is a cloud.
- A shaped node keeps its id; a plain node gets one, `mindmap_node_1`, `mindmap_node_2` and so on.
- `<br>` breaks a node label. See [line breaks](../reference/mermaid.md#line-breaks).
- The frontmatter setting `config: mindmap: colorBy: depth` (or the same in an init directive) colours the nodes by depth rather than by branch.
- A mindmap has no title. A frontmatter `title:` is read and dropped, with no warning.

**Not supported.** Mermaid's documentation has 15 mindmap examples: 14 read as written, 1 is rejected.

| Mermaid feature | Here | Write instead |
|---|---|---|
| a Markdown string over several lines | rejected | one line, with `<br>` for a line break |
| bold and italic in a Markdown string | read as plain text | nothing: the emphasis is not drawn |
| `::icon(…)` | kept, not drawn | nothing: an icon needs the page's icon font |
| `:::class` | kept, not drawn | a [Theme](#themes) |
| a second root (a line as little indented as the root) | rejected | one root |
| `theme: base` and `themeVariables` | ignored, with a warning | a `Theme` passed to `toSvg()` |

## Builder API

`Diagram::mindmap()` returns a `MindmapDiagramBuilder`. Its methods return the builder, except `diagram()` and `build()`.

`root()`
: Sets the root. A second call throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$label` | `string` | Label; a blank one throws. |
  | `$id` | `?string` | Node id; generated when left out. |
  | `$shape` | `MindmapShape` | `Default` (a rounded box), `Square`, `Rounded`, `Circle`, `Hexagon`, `Bang` or `Cloud`. |
  | `$icon` | `?string` | Icon class, as `::icon(fa fa-book)`; written back, not drawn. |
  | `$classes` | `list<string>` | Classes, as `:::urgent large`; written back, not drawn. |

`child()`
: Adds a node under a node already added. Children are drawn in the order they are added. An unknown parent, a blank label or an id already used throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$parentId` | `string` | The parent's id. |
  | `$label` | `string` | Label. |
  | `$id` | `?string` | Node id; generated when left out. |
  | `$shape` | `MindmapShape` | As for `root()`. |
  | `$icon` | `?string` | As for `root()`. |
  | `$classes` | `list<string>` | As for `root()`. |

`colorByDepth()`
: Colours the nodes by depth, as `colorBy: depth`, rather than by top-level branch.

  | Argument | Type | Description |
  |---|---|---|
  | `$byDepth` | `bool` | `true` by default; `false` goes back to colouring by branch. |

A mindmap has no `title()`.

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Returns the immutable `MindmapDiagram`. A mindmap without a root throws.

## Styling

No style statements: use a [Theme](#themes). `:::class` lines are kept on the model and written back, but they draw nothing.

[Styling](../guides/styling.md) compares the style statements of every type.

## Layout and options

| Setting | Default | Effect |
|---|---|---|
| `colorByDepth()` / `colorBy: depth` | by branch | one colour per depth instead of one per top-level branch |
| `Theme::$spacingUnit` | per preset | gaps, padding, node height and corner radius |
| `Theme::$fontSize` | per preset | label size; the root's is 1.12 times larger, and bold |

There is no direction and no title: the root sits in the middle.

How it is drawn (`Layout\Mindmap\MindmapLayoutEngine`):

- The root's branches are shared between its right and its left, the first ones going right, split where both sides come closest in height, as Mermaid spreads them.
- Each child sits 7 spacing units beyond its parent's edge, siblings stacked in the order they were added and centred on their parent; a curve joins the parent's outer edge to the child's inner edge.
- A label wraps at `25 * spacingUnit` (200px on the default theme, as Mermaid); a node is at least `10 * spacingUnit` wide. The canvas fits the content.

## Themes

| Theme field | Used for |
|---|---|
| `accentColors` | the root's fill and outline (the first accent), then one colour per top-level branch (or per depth): each node's outline and connector, and its fill at 15% over the background. Past the accents come lighter and darker versions of them, up to eleven, as Mermaid's sections |
| `inkOn()` of the node's fill | node labels |
| `backgroundColor` | the canvas, and the base of the node tints |
| `fontFamily`, `fontSize`, `spacingUnit`, `strokeWidth` | text, gaps, outlines and connectors |

`Theme::neutral()` on the example: warm paper, a rust root and one muted colour per branch.

<img src="../images/gallery/mindmap-diagram-neutral.svg" alt="The Atelier mindmap in the neutral preset: a rust root, with slate Layout, sage Diagram and plum SVG branches on warm paper">

See [Theming](../guides/theming.md).

## Round-trip

`$diagram->toMermaid()` on the example writes the source back as it is written above. In general:

- Indentation becomes two spaces per level.
- A shaped node is written with its id and shape; a plain node as its label alone.
- A one-line Markdown string is written as plain text: `` id["`**Bold** text`"] `` becomes `id[Bold text]`.
- `<br>` and its spellings become `<br/>`.
- `::icon()` and `:::class` lines are written one level under their node.
- `colorBy: depth` is written to the frontmatter.
- `toMermaid()` rejects a plain label that Mermaid would read as a shaped node, such as `x[y]`: give the node that shape instead.

## Errors

| You write | Message | Write instead |
|---|---|---|
| a second line as little indented as the root | `Mindmap diagram must contain exactly one root` | indent it under the root |
| a tab in the indentation | `Mindmap indentation must use spaces only` | spaces |
| `` id1["`**Root** with `` then a second line | `Mindmap Markdown strings ("`...`") are read on one line only: write the label plainly, with <br> for a line break` | `id1[Root with<br>a second line]` |
| `a[]` | `Mindmap node label must not be empty` | a label |
| `::icon()` | `A mindmap decoration is "::icon(name)" or ":::class other-class"` | `::icon(fa fa-book)` |

The table quotes the diagnostic's message; `ParseException::getMessage()` adds the place, as in ` at line 3: "  Other"`. Every message carries a code, such as `parser.semantic_error` or `parser.indentation_tabs`. See [parser diagnostics](../reference/mermaid.md#diagnostics).

[Troubleshooting](../guides/troubleshooting.md) lists the common errors of every type, and their fixes.

## Model

`Atelier\Diagram\Mindmap\`, all `final readonly` except the enum:

- `MindmapDiagram`: `root` (a `MindmapNode`), `colorByDepth`; `nodesDepthFirst()` lists every node.
- `MindmapNode`: `id`, `label`, `children` (a list of `MindmapNode`), `shape`, `icon`, `classes`.
- `MindmapShape`: `Default`, `Square`, `Rounded`, `Circle`, `Hexagon`, `Bang`, `Cloud`.
