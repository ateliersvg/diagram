---
order: 100
title: Mindmap
---
# Mindmap Diagrams

A mindmap is one rooted tree: a central idea, its branches, and the child nodes stacked beneath them.

<figure class="diagram-intro">
<img src="../images/mindmap-diagram.svg" alt="A mindmap branching from a central root">
<figcaption>A rooted hierarchy branching from one central idea.</figcaption>
</figure>

- [Overview](#overview)
- [Format](#format)
- [Builder API](#builder-api)
- [Options](#options)
- [Themes](#themes)
- [Parse](#parse)
- [Debug](#debug)

## Overview

The model lives in `Atelier\Diagram\Mindmap\`: `MindmapDiagram` (wraps a single `root` node) and `MindmapNode` (`id`, `label`, a list of child `MindmapNode`s, and a `MindmapShape`). Both are immutable value objects. There is exactly one root, and every node reaches the root through its parents.

Reach for it to decompose one idea into a hierarchy: a package surface, a product's capabilities, parser coverage, a roadmap. Use a [flowchart](flowchart.md) instead when you need edges between arbitrary nodes rather than a strict parent-child tree.

## Format

Mindmaps round-trip through a `mindmap` subset:

```mermaid
mindmap
  root((Atelier))
    layout[Layout]
      Grid
      Stack
    diagram(Diagram)
      seq{{Sequence}}
      Timeline
```

Indentation is semantic and relative, as in Mermaid: a node hangs under the closest node above it that sits further left, whatever the number of spaces (tabs are rejected), and there is exactly one root. A node is a plain label or an id followed by a shape: `id[Square]`, `id(Rounded)`, `id((Circle))` or `id{{Hexagon}}`, the label in double quotes when it holds brackets (`id["Mermaid (in, out)"]`). The bang and cloud shapes, icons and classes are rejected in strict mode; [lenient mode](../mermaid.md#lenient-mode) drops icons and classes. Full grammar: [Mermaid support](../mermaid.md#mindmap-subset).

## Builder API

`MindmapDiagramBuilder` (or `Diagram::mindmap()`, which returns it) is the one way to build the model:

```php
use Atelier\Diagram\Diagram;

$diagram = Diagram::mindmap()
    ->root('Atelier', 'root')           // the single root; id optional
    ->child('root', 'Layout', 'layout') // child of an existing parent id
    ->child('layout', 'Grid')
    ->child('layout', 'Stack')
    ->child('root', 'Diagram', 'diagram')
    ->child('diagram', 'Sequence')
    ->child('diagram', 'Timeline')
    ->build();

Diagram::of($diagram)->saveSvg('mindmap.svg');
```

`root()`
: Sets the single root. A second root or an empty label throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$label` | `string` | Root label. |
  | `$id` | `?string` | Root identifier; generated when omitted. |
  | `$shape` | `MindmapShape` | `Default`, `Square`, `Rounded`, `Circle` or `Hexagon`. |

`child()`
: Adds a node under an existing parent. Declaration order is the stacking order; invalid parents, labels, or duplicate ids throw.

  | Argument | Type | Description |
  |---|---|---|
  | `$parentId` | `string` | Existing parent identifier. |
  | `$label` | `string` | Child label. |
  | `$id` | `?string` | Child identifier; generated when omitted. |
  | `$shape` | `MindmapShape` | `Default`, `Square`, `Rounded`, `Circle` or `Hexagon`. |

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

This type has no direction or title knob: the tree always lays out left to right.

There is no direction or title knob: the tree always lays out left-to-right and the layout is deterministic (source order fixes child stacking, so the same model always yields the same SVG). Sizing follows `Theme`: `spacingUnit` drives the column gap, row gap, padding, node height, and corner radius; `fontSize` sizes labels (the root at 1.12x); `strokeWidth` sets box and connector stroke. Node width fits the measured label with a floor of `10 * spacingUnit`; a label breaks at `<br>` or `"\n"` and wraps at `25 * spacingUnit` (200px on the default theme, as Mermaid), and the node grows a line taller for each extra line. The canvas is at least 420 x 260.

`Layout\Mindmap\MindmapLayoutEngine` assigns each depth a column, stacks children within their parent's subtree height, and draws cubic-curve connectors from each parent's right edge to each child's left edge. A node takes the outline of its shape, a rounded rectangle by default; the root renders larger and bold.

## Themes

The root uses `accentColors[0]` for its fill and stroke, with its label in `inkOn()` of it. Deeper nodes use `nodeFillColor` and `nodeStrokeColor`, `textColor` labels, and `edgeColor` connectors.

All presets apply (`Theme::default()`, `dark()`, `blueprint()`, `mono()`, `neutral()`). See [Theming](../theming.md).

<img src="../images/mindmap-diagram-theme.svg" alt="The same mindmap in the blueprint preset">

`Theme::blueprint()` on the same tree. Branch colours cycle through `accentColors` by depth.

## Parse

Header keyword: `mindmap`.

```php
$diagram = Diagram::fromMermaid($source);        // throws ParseException
$result  = Diagram::tryFromMermaid($source);      // non-throwing ParseResult
```

Indentation is relative and uses spaces only, with one root. The bang and cloud shapes, icons, classes, Markdown labels and multiple roots are rejected, never skipped; lenient mode drops icons and classes. Full grammar and round-trip rules: [Mermaid support](../mermaid.md#mindmap-subset).

## Debug

On a rejected source, inspect `ParseResult::getDiagnostic()` (a `ParserDiagnostic` with a message, a stable `code`, and a source span) or catch `ParseException` (`getLineNumber()`, `getSourceLine()`). Render a code frame with `ParserDiagnosticFormatter`:

```php
$result = Diagram::tryFromMermaid($source);
if ($result->isFailure()) {
    echo \Atelier\Diagram\Parser\Support\ParserDiagnosticFormatter::format($result->getDiagnostic());
}
```

See [parser diagnostics](../mermaid.md#debugging).
