---
order: 10
title: Flowchart
---
# Flowchart Diagrams

A flowchart is a set of shaped nodes connected by edges, optionally labeled, with subgraph clusters grouping related nodes.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/flowchart-dark.svg">
<img src="../images/flowchart.svg" alt="An order flow from top to bottom: a stadium, a decision, a payment subgraph holding a subroutine and a hexagon, a cylinder, a circle and a rounded node, joined by solid, dotted, thick and cross-ended links">
</picture>
<figcaption>The example below: six node shapes, four kinds of link, labels and a subgraph.</figcaption>
</figure>

- [Overview](#overview)
- [Format](#format)
- [Builder API](#builder-api)
- [Options](#options)
- [Themes](#themes)
- [Parse](#parse)
- [Debug](#debug)

## Overview

The model lives in `Atelier\Diagram\Flow\`: `Flowchart`, `FlowNode` (`id`, `label` defaulting to the id, `shape`), `FlowEdge` (`from`, `to`, optional label, `line`, `head`), and `FlowSubgraph` (`id`, `label`, member node ids, optional parent, depth). `FlowShape` and `FlowLine` are the enums behind node outlines and edge strokes. All model classes are immutable.

Reach for it to model process steps and decisions: a checkout flow, a build pipeline, a request lifecycle. Use a [state diagram](state-diagram.md) instead when you are modeling the discrete states of a single subject rather than a sequence of steps.

## Format

Flowcharts round-trip through the Mermaid `flowchart` grammar:

<!-- example: ../examples/flowchart.mmd -->
```mermaid
---
title: Order flow
---
flowchart TD
    A([Order placed]) --> B{In stock?}
    B -->|yes| C[[Charge card]]
    B -. no .-> D[(Backlog)]
    subgraph pay [Payment]
        C --> E{{Fraud check}}
    end
    E ==>|passed| F((Shipped))
    E --x|failed| G(Refund)
```

| Shape | Syntax | `FlowShape` |
|---|---|---|
| Rectangle | `A[Label]` | `Rectangle` |
| Rounded | `A(Label)` | `Rounded` |
| Stadium | `A([Label])` | `Stadium` |
| Subroutine | `A[[Label]]` | `Subroutine` |
| Cylinder | `A[(Label)]` | `Cylinder` |
| Circle | `A((Label))` | `Circle` |
| Diamond | `A{Label}` | `Diamond` |
| Hexagon | `A{{Label}}` | `Hexagon` |

Links come in three strokes, each with an arrow, a cross, or a plain end: `-->`, `---`, `--x`, `-.->`, `-.-`, `-.-x`, `==>`, `===`, `==x`. A label goes between pipes (`A -->|yes| B`) or inside the link (`A -- yes --> B`). One line can chain hops (`A --> B --> C`) and fan out with `&` (`A & B --> C`). Clusters are `subgraph id [Label]` ... `end`, and they nest. Full grammar: [Mermaid support](../mermaid.md#flowchart-subset).

## Builder API

`FlowchartBuilder` (or `Diagram::flowchart()`, which returns it) is the one way to build the model:

<!-- example: ../examples/flowchart.php -->
```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Flow\FlowchartBuilder;
use Atelier\Diagram\Flow\FlowLine;
use Atelier\Diagram\Flow\FlowShape;
use Atelier\Diagram\Model\ArrowHead;

$diagram = Diagram::flowchart()
    ->title('Order flow')
    ->node('A', 'Order placed', FlowShape::Stadium)
    ->node('B', 'In stock?', FlowShape::Diamond)
    ->node('D', 'Backlog', FlowShape::Cylinder)
    ->node('F', 'Shipped', FlowShape::Circle)
    ->node('G', 'Refund', FlowShape::Rounded)
    ->subgraph('pay', 'Payment', fn (FlowchartBuilder $pay) => $pay
        ->node('C', 'Charge card', FlowShape::Subroutine)
        ->node('E', 'Fraud check', FlowShape::Hexagon))
    ->edge('A', 'B')
    ->edge('B', 'C', 'yes')
    ->edge('B', 'D', 'no', FlowLine::Dotted)
    ->edge('C', 'E')
    ->edge('E', 'F', 'passed', FlowLine::Thick)
    ->edge('E', 'G', 'failed', head: ArrowHead::Cross)
    ->diagram();
```

`$diagram->toSvg()` returns the SVG of the figure above, `$diagram->toMermaid()` its Mermaid source.

`node()`
: Declares a node. Re-declaring an id replaces its label and shape.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Node identifier. |
  | `$label` | `?string` | Display label; defaults to `$id`. |
  | `$shape` | `FlowShape` | Outline; `Rectangle` by default. |

`edge()`
: Adds an edge. An endpoint that was never declared becomes a rectangle labelled with its id.

  | Argument | Type | Description |
  |---|---|---|
  | `$from` | `string` | Source node identifier, or a subgraph id: the edge then meets the cluster's frame. |
  | `$to` | `string` | Target node identifier, or a subgraph id. |
  | `$label` | `?string` | Optional edge label. |
  | `$line` | `FlowLine` | `Solid` by default, `Dotted` or `Thick`. |
  | `$head` | `ArrowHead` | `Arrow` by default, `None` or `Cross`. |

`subgraph()`
: Groups nodes into a cluster. Pass a closure to declare the content in place: every node and edge endpoint it touches joins the cluster, and a `subgraph()` call inside it nests.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Subgraph identifier. |
  | `$label` | `string` | Display label. |
  | `$nodes` | `\Closure` or `non-empty-list<string>` | A closure receiving the builder, or the ids of nodes that already exist. |
  | `$parentId` | `?string` | List form only: parent subgraph identifier. |
  | `$depth` | `int` | List form only: nesting depth; defaults to `0`. |

`direction()`
: Sets the flow direction.

  | Argument | Type | Description |
  |---|---|---|
  | `$direction` | `Direction` | `TopToBottom` by default, `LeftToRight`, `BottomToTop` or `RightToLeft`. |

`title()`
: Sets a title, serialized as a frontmatter block in Mermaid output.

  | Argument | Type | Description |
  |---|---|---|
  | `$title` | `string` | Non-empty title. |

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Assembles the immutable `Flowchart`. An empty diagram throws.

## Options

| Setting | Default | Effect |
|---|---|---|
| `direction(Direction)` | `TopToBottom` | serialized `TD`, `LR`, `BT` or `RL` |
| `title(string)` | none | heading, serialized as frontmatter |
| `Theme::minNodeWidth` / `minNodeHeight` | `null` | floor for node boxes |

- **Subgraph nesting**: subgraphs render as cluster boxes around their members and nest, through nested closures or `$parentId` / `$depth`. A node listed in two subgraphs goes to the first to close, as in Mermaid; a subgraph left with no node is drawn as a plain box with its title. An edge to a subgraph id ends on the cluster's frame.
- **Node labels break and wrap**: `<br>` or `"\n"` breaks a label, and a long label wraps at `25 * spacingUnit` (200px on the default theme, Mermaid's width). A diamond wraps at `16 * spacingUnit` and grows taller rather than flatter than 2.4:1. See [line breaks](../mermaid.md#line-breaks).

`Layout\Flow\FlowchartLayoutEngine` lays the chart out with `Layout\Graph\GraphLayout`, shared with the other graph diagrams: nodes are ranked with `Layout\Support\LayeredGraph`, each rank is ordered to keep edges from crossing and placed under its parents, and subgraphs are laid out with their members. `Layout\Graph\GraphRouter` routes edges as orthogonal paths along the flow, bending between ranks; an edge that skips ranks, a loop back to an earlier step for instance, runs in a free channel beside the nodes it passes. Edge labels sit over a background halo.

<img src="../images/flowchart-direction.svg" alt="The same workflow laid out from left to right">

Use `flowchart LR` instead of `flowchart TD` to render the same nodes, edges, and labels from left to right. `BT` and `RL` reverse the rank order.

## Themes

Flowcharts use `nodeFillColor` and `nodeStrokeColor` for node boxes, `edgeColor` for edges and arrowheads, `textColor` for node labels (`inkOn()` of the fill when a style sets a fill but no `color`), and `mutedTextColor` for cluster borders and cluster labels.

A node or an edge can override the theme with the Mermaid style statements, read from a source or set on the builder:

```php
Diagram::flowchart()
    ->edge('build', 'deploy')
    ->edge('deploy', 'rollback', 'fails')
    ->classDef('danger', 'fill:#fee2e2,stroke:#b91c1c,color:#7f1d1d')
    ->addClass('danger', 'rollback')
    ->style('deploy', 'stroke-width:3px,font-weight:bold')
    ->edgeStyle(1, 'stroke:#b91c1c,stroke-dasharray:5 5')
    ->diagram()
    ->toSvg();
```

`classDef()`, `addClass()`, `style()`, `edgeStyle()` and `defaultEdgeStyle()` match `classDef`, `class`, `style`, `linkStyle N` and `linkStyle default`; `edgeStyle()` counts edges from 0 in the order they were added. A style takes `fill`, `stroke`, `stroke-width`, `stroke-dasharray`, `color` and `font-weight`, as `Model\Style` lists them; it round-trips through `toMermaid()`.

All presets apply (`Theme::default()`, `dark()`, `blueprint()`, `mono()`, `neutral()`). See [Theming](../theming.md).

## Parse

Header keyword: `flowchart` or `graph`, followed by `TD`, `TB`, `LR`, `BT` or `RL` (top to bottom when left out).

```php
$diagram = Diagram::fromMermaid($source);        // throws ParseException
$result  = Diagram::tryFromMermaid($source);      // non-throwing ParseResult
$lenient = Diagram::fromMermaid($source, strict: false); // drops the presentation statements it cannot draw
```

`strict: false` drops the presentation statements a strict parse rejects, such as `click` or a `classDef`, `style` or `linkStyle` with a property outside the supported set, and `Diagram::tryFromMermaid()` lists each one in `ParseResult::getWarnings()`; supported `classDef`, `class`, `style` and `linkStyle` statements are drawn in both modes.

`toMermaid()` / `toMarkdown()` serialize a built model back, including the title and nested subgraphs. Full grammar and round-trip rules: [Mermaid support](../mermaid.md#flowchart-subset).

## Debug

On a rejected source, inspect `ParseResult::getDiagnostic()` (a `ParserDiagnostic` with a message, a stable `code`, and a source span) or catch `ParseException` (`getLineNumber()`, `getSourceLine()`). Render a code frame with `ParserDiagnosticFormatter`:

```php
$result = Diagram::tryFromMermaid($source);
if ($result->isFailure()) {
    echo \Atelier\Diagram\Parser\Support\ParserDiagnosticFormatter::format($result->getDiagnostic());
}
```

See [parser diagnostics](../mermaid.md#debugging).
