---
order: 100
title: Mindmap
---
# Mindmap Diagrams

A mindmap is one rooted tree: a central idea, its branches, and the child nodes stacked beneath them.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/mindmap-diagram-dark.svg">
<img src="../images/mindmap-diagram.svg" alt="A mindmap around a circular Atelier root, with Layout, Diagram and SVG branches and their children, in several node shapes">
</picture>
<figcaption>The example below: a circle root, square, rounded, hexagon and cloud nodes.</figcaption>
</figure>

- [Overview](#overview)
- [Format](#format)
- [Builder API](#builder-api)
- [Options](#options)
- [Themes](#themes)
- [Parse](#parse)
- [Debug](#debug)

## Overview

The model lives in `Atelier\Diagram\Mindmap\`: `MindmapDiagram` (wraps a single `root` node) and `MindmapNode` (`id`, `label`, a list of child `MindmapNode`s, a `MindmapShape`, and the `icon` and `classes` Mermaid gives it). Both are immutable value objects. There is exactly one root, and every node reaches the root through its parents.

Reach for it to decompose one idea into a hierarchy: a package surface, a product's capabilities, parser coverage, a roadmap. Use a [flowchart](flowchart.md) instead when you need edges between arbitrary nodes rather than a strict parent-child tree.

## Format

Mindmaps round-trip through a `mindmap` subset:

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

Indentation is semantic and relative, as in Mermaid: a node hangs under the closest node above it that sits further left, whatever the number of spaces (tabs are rejected), and there is exactly one root. A node is a plain label or an id followed by a shape: `id[Square]`, `id(Rounded)`, `id((Circle))`, `id))Bang((`, `id)Cloud(` or `id{{Hexagon}}`, the label in double quotes when it holds brackets (`id["Mermaid (in, out)"]`). A `::icon(fa fa-book)` or `:::urgent large` line gives the node above it an icon or classes: both are kept and written back, but not drawn, as they need the page's icon font and CSS. Full grammar: [Mermaid support](../mermaid.md#mindmap-subset).

## Builder API

`MindmapDiagramBuilder` (or `Diagram::mindmap()`, which returns it) is the one way to build the model:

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

`$diagram->toSvg()` returns the SVG of the figure above, `$diagram->toMermaid()` its Mermaid source.

`root()`
: Sets the single root. A second root or an empty label throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$label` | `string` | Root label. |
  | `$id` | `?string` | Root identifier; generated when omitted. |
  | `$shape` | `MindmapShape` | `Default`, `Square`, `Rounded`, `Circle`, `Hexagon`, `Bang` or `Cloud`. |
  | `$icon` | `?string` | Icon font class, as `::icon(fa fa-book)`; written back, not drawn. |
  | `$classes` | `list<string>` | CSS classes, as `:::urgent large`; written back, not drawn. |

`child()`
: Adds a node under an existing parent. Declaration order is the stacking order; invalid parents, labels, or duplicate ids throw.

  | Argument | Type | Description |
  |---|---|---|
  | `$parentId` | `string` | Existing parent identifier. |
  | `$label` | `string` | Child label. |
  | `$id` | `?string` | Child identifier; generated when omitted. |
  | `$shape` | `MindmapShape` | `Default`, `Square`, `Rounded`, `Circle`, `Hexagon`, `Bang` or `Cloud`. |
  | `$icon` | `?string` | Icon font class; written back, not drawn. |
  | `$classes` | `list<string>` | CSS classes; written back, not drawn. |

`colorByDepth()`
: Colours the nodes by their depth, as Mermaid's `colorBy: depth`, rather than by their top-level branch; `false` goes back to the branches.

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Assembles the immutable `MindmapDiagram`. A missing root throws.

## Options

| Setting | Default | Effect |
|---|---|---|
| `Theme::spacingUnit` | per preset | column gap, row gap, padding, node height, corner radius |
| `Theme::fontSize` | per preset | label size; the root renders at 1.12x |
| `Theme::strokeWidth` | per preset | box and connector stroke |

This type has no direction or title knob: the root sits in the middle, its branches on both sides.

There is no direction or title knob: the root sits in the middle and the layout is deterministic (source order fixes child stacking, so the same model always yields the same SVG). Sizing follows `Theme`: `spacingUnit` drives the column gap, row gap, padding, node height, and corner radius; `fontSize` sizes labels (the root at 1.12x); `strokeWidth` sets box and connector stroke. Node width fits the measured label with a floor of `10 * spacingUnit`; a label breaks at `<br>` or `"\n"` and wraps at `25 * spacingUnit` (200px on the default theme, as Mermaid), and the node grows a line taller for each extra line. The canvas fits the content, with even margins.

`Layout\Mindmap\MindmapLayoutEngine` shares the root's branches between its right and its left side, the first ones going right, split where both sides come closest in height, as Mermaid spreads them. Each child sits one column gap beyond its own parent, children stack within their parent's subtree height, and cubic-curve connectors run from the parent's outer edge to the child's inner edge, the root's fanning out over its height. A node takes the outline of its shape, a rounded rectangle by default; the root renders larger and bold.

## Themes

The root uses `accentColors[0]` for its fill and stroke, with its label in `inkOn()` of it. Each top-level branch takes a colour of its own, as Mermaid colours its eleven sections: the next accents, then lighter and darker versions of them, the twelfth branch starting the round again; with `colorBy: depth` (`MindmapDiagramBuilder::colorByDepth()`) each depth takes one instead, across the branches. A node is outlined in its colour and filled with it at 15% over the background, and the connector to it is drawn in it.

All presets apply (`Theme::default()`, `dark()`, `blueprint()`, `mono()`, `neutral()`). See [Theming](../theming.md).

<img src="../images/mindmap-diagram-theme.svg" alt="The same mindmap in the neutral preset">

`Theme::neutral()` on the same tree. Branch colours follow `accentColors` by top-level branch.

## Parse

Header keyword: `mindmap`.

```php
$diagram = Diagram::fromMermaid($source);        // throws ParseException
$result  = Diagram::tryFromMermaid($source);      // non-throwing ParseResult
```

Indentation is relative and uses spaces only, with one root. A Markdown string on one line is read as its text, its emphasis dropped; one over several lines, and multiple roots, are rejected, never skipped. Full grammar and round-trip rules: [Mermaid support](../mermaid.md#mindmap-subset).

## Debug

On a rejected source, inspect `ParseResult::getDiagnostic()` (a `ParserDiagnostic` with a message, a stable `code`, and a source span) or catch `ParseException` (`getLineNumber()`, `getSourceLine()`). Render a code frame with `ParserDiagnosticFormatter`:

```php
$result = Diagram::tryFromMermaid($source);
if ($result->isFailure()) {
    echo \Atelier\Diagram\Parser\Support\ParserDiagnosticFormatter::format($result->getDiagnostic());
}
```

See [parser diagnostics](../mermaid.md#debugging).
