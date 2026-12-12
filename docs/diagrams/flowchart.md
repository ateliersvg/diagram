---
order: 10
title: Flowchart
description: Steps and decisions as shaped nodes, links and subgraphs. Mermaid flowchart syntax, PHP builder, styles, layout, themes and errors.
---
# Flowchart diagrams

A flowchart is a set of shaped nodes joined by links, optionally labelled, with subgraphs that group related nodes.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/flowchart-dark.svg">
<img src="../images/flowchart.svg" alt="An order flow from top to bottom: a stadium, a decision, a payment subgraph holding a subroutine and a hexagon, a cylinder, a circle and a rounded node, joined by solid, dotted, thick and cross-ended links">
</picture>
<figcaption>The example below: six node shapes, four kinds of link, labels and a subgraph.</figcaption>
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

Use a flowchart for steps and decisions: a checkout flow, a build pipeline, a request lifecycle.

Use a [state diagram](state-diagram.md) instead when one subject moves between states, and a [sequence diagram](sequence-diagram.md) when the order of messages between parties matters.

## Example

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

The same diagram, built in PHP:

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

Render either one with `$diagram->toSvg()`, or `Diagram::fromMermaid($source)->toSvg()` for the Mermaid text. Both give the figure above.

## Mermaid syntax

Header: `flowchart` or `graph`, then `TD`, `TB`, `LR`, `BT` or `RL`. Without a direction, the chart runs top to bottom.

| Statement | Meaning |
|---|---|
| `A` / `A[Label]` | rectangle; `A` alone is labelled with its id |
| `A(Label)` / `A([Label])` / `A[[Label]]` | rounded, stadium, subroutine |
| `A[(Label)]` / `A((Label))` | cylinder, circle |
| `A{Label}` / `A{{Label}}` | diamond, hexagon |
| `A["Label with (brackets)"]` | quoted label, for text that holds syntax characters; `#quot;` is a double quote |
| `A --> B` / `A --- B` / `A --x B` | solid link: arrow, plain end, cross |
| `A -.-> B` / `A -.- B` / `A -.-x B` | dotted link |
| `A ==> B` / `A === B` / `A ==x B` | thick link |
| `A -->\|yes\| B` / `A -- yes --> B` | labelled link, either spelling |
| `A --> B --> C` | chain: one link per hop |
| `A & B --> C & D` | group: one link per pair |
| `subgraph pay [Payment]` ... `end` | subgraph; subgraphs nest; `subgraph Payment` generates the id |
| `title Order flow` | title, read for compatibility; frontmatter `title:` is the canonical form |
| `classDef`, `class`, `A:::name`, `style`, `linkStyle` | styles, see [Styling](#styling) |

- Node ids match `[A-Za-z_][A-Za-z0-9_]*`. Mermaid's keywords `class`, `classDef`, `end`, `flowchart`, `graph`, `interpolate`, `linkStyle`, `style` and `subgraph` are not ids.
- A shape written inside a link declares the node: `A[Start] --> B{Ready?}`.
- A link may end at a subgraph id: it then meets the subgraph's frame.
- `<br>` breaks a node, link or subgraph label. See [line breaks](../reference/mermaid.md#line-breaks).
- A statement may end with `;`.

**Not supported.** Mermaid's documentation has 116 flowchart examples: 44 read as written, 4 read in lenient mode, 68 are rejected. 50 of the 68 use the `@{ shape: … }` form.

| Mermaid feature | Here | Write instead |
|---|---|---|
| `A@{ shape: rounded }`, `A@{ icon: … }`, `A@{ img: … }` | rejected | a bracket shape: `A(Label)` |
| `` A["`**Markdown**`"] `` | rejected | a plain label; `<br>` for a line break |
| `A[/x/]`, `A[\x\]`, `A[/x\]`, `A[\x/]` (slanted shapes) | rejected | another shape |
| `A>x]` (asymmetric), `A(((x)))` (double circle) | rejected | another shape |
| `A --o B`, `A o--o B` (circle ends) | rejected | `-->`, `---` or `--x` |
| `A <--> B`, `A x--x B` (two-headed links) | rejected | one link each way |
| `A ~~~ B` (invisible link) | rejected | leave the link out |
| `A e1@--> B` (edge ids, animation) | rejected | `A --> B` |
| an empty `subgraph` ... `end` | rejected | at least one node inside |
| `click A …` | dropped when lenient | leave it out |
| `direction` inside a subgraph | dropped when lenient | the chart's direction applies |
| a style with another property or an `rgb()` colour | dropped when lenient | the properties listed under [Styling](#styling) |
| `%%{init: { "flowchart": … }}%%`, `look`, `layout` | ignored, with a warning | nothing: this package lays the chart out |

## Builder API

`Diagram::flowchart()` returns a `FlowchartBuilder`. Its methods return the builder, except `diagram()` and `build()`.

`node()`
: Declares a node. Declared again, a node takes the new label and shape.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Node id. |
  | `$label` | `?string` | Label; the id by default. |
  | `$shape` | `FlowShape` | `Rectangle` by default; `Rounded`, `Stadium`, `Subroutine`, `Cylinder`, `Circle`, `Diamond` or `Hexagon`. |

`edge()`
: Adds a link. An endpoint never declared becomes a rectangle labelled with its id, unless it names a subgraph: the link then meets the subgraph's frame.

  | Argument | Type | Description |
  |---|---|---|
  | `$from` | `string` | Source node or subgraph id. |
  | `$to` | `string` | Target node or subgraph id. |
  | `$label` | `?string` | Link label. |
  | `$line` | `FlowLine` | `Solid` by default, `Dotted` or `Thick`. |
  | `$head` | `ArrowHead` | `Arrow` by default, `None` or `Cross`. `Open` draws, but `toMermaid()` rejects it. |

`subgraph()`
: Groups nodes. With a closure, every node and link endpoint the closure touches joins the subgraph, and a `subgraph()` call inside it nests. With a list, the nodes must exist already.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Subgraph id. |
  | `$label` | `string` | Label. |
  | `$nodes` | `\Closure` or `non-empty-list<string>` | A closure that receives the builder, or node ids. |
  | `$parentId` | `?string` | List form only: the enclosing subgraph. |
  | `$depth` | `int` | List form only: nesting depth, `0` by default. |

`direction()`
: Sets the direction.

  | Argument | Type | Description |
  |---|---|---|
  | `$direction` | `Direction` | `TopToBottom` by default, `LeftToRight`, `BottomToTop` or `RightToLeft`. |

`classDef()`
: Defines a style class, as `classDef`. The class `default` applies to every node. Defined again, a class keeps its properties and takes the new ones on top.

  | Argument | Type | Description |
  |---|---|---|
  | `$name` | `string` | Class name. |
  | `$style` | `Style` or `string` | A `Model\Style`, or Mermaid's form: `'fill:#fee2e2,stroke:#b91c1c'`. |

`addClass()`
: Gives a class to nodes or subgraphs, as `class`. The class given last wins.

  | Argument | Type | Description |
  |---|---|---|
  | `$class` | `string` | Class name. |
  | `...$ids` | `string` | Node or subgraph ids. |

`style()`
: Styles one node or subgraph on top of its classes, as `style`.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Node or subgraph id. |
  | `$style` | `Style` or `string` | The style. |

`edgeStyle()`
: Styles one link, as `linkStyle N`. Links count from 0, in the order they were added; an index past the last link throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$index` | `int` | Link index. |
  | `$style` | `Style` or `string` | The style. |

`defaultEdgeStyle()`
: Styles every link, under its own style, as `linkStyle default`.

  | Argument | Type | Description |
  |---|---|---|
  | `$style` | `Style` or `string` | The style. |

`title()`
: Sets the title, drawn above the chart and written as frontmatter.

  | Argument | Type | Description |
  |---|---|---|
  | `$title` | `string` | Title; a blank one throws. |

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Returns the immutable `Flowchart`. A chart without a node throws.

## Styling

A flowchart reads all of Mermaid's style statements, in strict and lenient mode, and draws them:

```mermaid
flowchart LR
    build --> deploy
    deploy -->|fails| rollback
    classDef danger fill:#fee2e2,stroke:#b91c1c,color:#7f1d1d
    class rollback danger
    style deploy stroke-width:3px,font-weight:bold
    linkStyle 1 stroke:#b91c1c,stroke-dasharray:5 5
```

The builder has the same statements: `classDef()`, `addClass()`, `style()`, `edgeStyle()` and `defaultEdgeStyle()`.

```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Model\Direction;

$diagram = Diagram::flowchart()
    ->direction(Direction::LeftToRight)
    ->edge('build', 'deploy')
    ->edge('deploy', 'rollback', 'fails')
    ->classDef('danger', 'fill:#fee2e2,stroke:#b91c1c,color:#7f1d1d')
    ->addClass('danger', 'rollback')
    ->style('deploy', 'stroke-width:3px,font-weight:bold')
    ->edgeStyle(1, 'stroke:#b91c1c,stroke-dasharray:5 5')
    ->diagram();
```

- A style takes `fill`, `stroke`, `stroke-width`, `stroke-dasharray`, `color` (the text) and `font-weight`. A colour is a `#hex` or a name.
- `classDef a,b …` defines two classes; `class A,B name` and `A:::name` give a class to nodes or subgraphs.
- A node takes the `default` class, then its classes in the order it was given them, then its own `style`. A `classDef` or `style` written twice keeps the properties of both.
- `linkStyle 0,2 …` styles links by index, from 0 in source order; `linkStyle default …` styles every link under its own style.
- A class with no `classDef` is kept and draws nothing.
- A fill with no `color` gets text in `Theme::inkOn()` of the fill: the text or background colour that reads best on it.

[Styling](../guides/styling.md) compares the style statements of every type.

## Layout and options

| Setting | Default | Effect |
|---|---|---|
| `direction()` / `flowchart LR` | top to bottom | `TD` (or `TB`), `LR`, `BT` or `RL` |
| `title()` / frontmatter `title:` | none | title above the chart |
| `Theme::$minNodeWidth`, `$minNodeHeight` | none | the smallest node box |

The example with `flowchart LR`:

<img src="../images/flowchart-direction.svg" alt="The same order flow from left to right">

How it is drawn (`Layout\Flow\FlowchartLayoutEngine`):

- Nodes are ranked along the links and each rank is ordered to avoid crossings. A subgraph is laid out with its members, and a node listed in two subgraphs goes to the first to close, as in Mermaid.
- Links are orthogonal paths that leave and enter a node along the flow and bend between ranks. A link that skips ranks runs in a free channel beside the nodes it passes; a link within one rank, or to its own node, loops round the far side.
- A label wraps at `25 * spacingUnit` (200px on the default theme, Mermaid's width); a diamond's at `16 * spacingUnit`, and a diamond grows taller rather than flatter than 2.4:1. Link labels sit on a halo of the background, or of the fill of the subgraph around them.

## Themes

| Theme field | Used for |
|---|---|
| `nodeFillColor`, `nodeStrokeColor` | node boxes |
| `edgeColor` | links and arrowheads (follows `nodeStrokeColor` when null) |
| `textColor` | node and link labels |
| `mutedTextColor` | subgraph frames and labels |
| `backgroundColor` | the halo behind link labels |
| `fontFamily`, `fontSize`, `spacingUnit`, `strokeWidth` | text, gaps and lines |

`Theme::blueprint()` on the example: a navy grid, cyan outlines and a monospace font, which makes every box wider.

<img src="../images/gallery/flowchart-blueprint.svg" alt="The order flow in the blueprint preset: white outlines and monospace labels on a navy grid">

See [Theming](../guides/theming.md).

## Round-trip

`$diagram->toMermaid()` on the example writes:

```mermaid
---
title: Order flow
---
flowchart TD
    subgraph pay [Payment]
        C[[Charge card]]
        E{{Fraud check}}
    end
    A([Order placed])
    B{In stock?}
    D[(Backlog)]
    F((Shipped))
    G(Refund)
    A --> B
    B -->|yes| C
    B -.->|no| D
    C --> E
    E ==>|passed| F
    E --x|failed| G
```

- Subgraphs come first, then every node with its shape, then the links in order, then the styles.
- `A -- yes --> B` becomes `A -->|yes| B`; chains and `&` groups become one link per line; `graph` becomes `flowchart`; a body `title` line becomes frontmatter.
- `classDef a,b` becomes one `classDef` per class, and `linkStyle 0,2` one `linkStyle` per link.
- A label that holds syntax characters is quoted, a double quote written `#quot;`.
- What lenient mode drops is lost.
- `toMermaid()` rejects a model it cannot write: a node id that is a keyword or holds a space, an `ArrowHead::Open` link.

## Errors

| You write | Message | Write instead |
|---|---|---|
| `A -> B` | `Unsupported flowchart syntax: a link takes two dashes, as in "A --> B"` | `A --> B` |
| `A@{ shape: rounded, label: "Start" }` | `Unsupported flowchart syntax: the "@{ shape: … }" form is not supported; write the shape in brackets, as in "A[Label]" or "A{Label}"` | `A(Start)` |
| ``A["`**bold**`"]`` | `Markdown labels are not supported; write the label without backticks` | `A[bold]` |
| `click A callback` | `Unsupported flowchart syntax; it only changes the look: parse with strict: false to drop it` | leave it out, or parse with `strict: false` |
| `style A font-size:20px` | `Unsupported style property "font-size"; supported: fill, stroke, color, stroke-width, stroke-dasharray, font-weight; it only changes the look: parse with strict: false to drop it` | a supported property |

The table quotes the diagnostic's message; `ParseException::getMessage()` adds the place, as in ` at line 2: "A -> B"`. Every message carries a code, such as `parser.unsupported_syntax`. See [parser diagnostics](../reference/mermaid.md#diagnostics).

[Troubleshooting](../guides/troubleshooting.md) lists the common errors of every type, and their fixes.

## Model

`Atelier\Diagram\Flow\`, all `final readonly`:

- `Flowchart`: `direction`, `nodes` (at least one), `edges`, `title`, `subgraphs`, `styles` (a `Model\StyleSheet`).
- `FlowNode`: `id`, `label`, `shape` (`FlowShape`).
- `FlowEdge`: `from`, `to`, `label`, `line` (`FlowLine`), `head` (`Model\ArrowHead`).
- `FlowSubgraph`: `id`, `label`, its node ids, `parentId`, `depth`.
