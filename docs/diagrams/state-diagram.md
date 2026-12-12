---
order: 20
title: State
---
# State Diagrams

A state diagram is a set of named states and the labeled transitions between them, plus the initial and final pseudo-states.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/state-diagram-dark.svg">
<img src="../images/state-diagram.svg" alt="An order lifecycle from left to right: Idle, a Checking out composite state holding Cart and Paid, a choice, and Shipped, with a note under Idle">
</picture>
<figcaption>The example below: a composite state, a choice, a note, and the start and end pseudo-states.</figcaption>
</figure>

- [Overview](#overview)
- [Format](#format)
- [Builder API](#builder-api)
- [Options](#options)
- [Themes](#themes)
- [Parse](#parse)
- [Debug](#debug)

## Overview

The model lives in `Atelier\Diagram\State\`: `StateDiagram`, `State` (`id`, `label` defaulting to the id, `kind`, and for a composite state the nested `StateDiagram`), `Transition` (`from`, `to`, optional label), and `StateNote`. `StateKind` tells a plain state from a choice, a fork and a join. All model classes are immutable.

Reach for it to show a lifecycle or workflow where a subject moves between discrete states: an order moving from draft to fulfilled, a document through review, a connection through its handshake. Use a [flowchart](flowchart.md) instead when you are modeling process steps and decisions rather than the states of a single subject.

## Format

State diagrams round-trip through the Mermaid `stateDiagram-v2` grammar:

<!-- example: ../examples/state-diagram.mmd -->
```mermaid
---
title: Order lifecycle
---
stateDiagram-v2
    direction LR
    [*] --> Idle
    Idle --> Checkout : add to cart
    state "Checking out" as Checkout {
        [*] --> Cart
        Cart --> Paid : pay
    }
    state ready <<choice>>
    Checkout --> ready
    ready --> Shipped : authorized
    ready --> Idle : declined
    Shipped --> [*]
    note right of Idle : Waits for a visitor
```

State ids match `[A-Za-z_][A-Za-z0-9_]*`. A `state X { }` block is a composite state with a diagram of its own, at any depth, and its own `direction`. `<<choice>>`, `<<fork>>` and `<<join>>` declare the routing pseudo-states; a state already used in a transition may be declared one afterwards, but a pseudo-state keeps its kind and never becomes a composite. A note is one line (`note right of A: text`) or a block closed by `end note`. Transitions stay inside a composite or join composites as a whole: a state id belongs to one scope. Concurrency regions (`--`) are rejected, never skipped. Full grammar: [Mermaid support](../mermaid.md#state-diagram-subset).

## Builder API

`StateDiagramBuilder` (or `Diagram::state()`, which returns it) is the one way to build the model:

<!-- example: ../examples/state-diagram.php -->
```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Model\Direction;
use Atelier\Diagram\State\StateDiagramBuilder;

$diagram = Diagram::state()
    ->title('Order lifecycle')
    ->direction(Direction::LeftToRight)
    ->initial('Idle')
    ->composite('Checkout', fn (StateDiagramBuilder $checkout) => $checkout
        ->initial('Cart')
        ->transition('Cart', 'Paid', 'pay'), 'Checking out')
    ->transition('Idle', 'Checkout', 'add to cart')
    ->choice('ready')
    ->transition('Checkout', 'ready')
    ->transition('ready', 'Shipped', 'authorized')
    ->transition('ready', 'Idle', 'declined')
    ->final('Shipped')
    ->noteRightOf('Idle', 'Waits for a visitor')
    ->diagram();
```

`$diagram->toSvg()` returns the SVG of the figure above, `$diagram->toMermaid()` its Mermaid source.

Composite states take a closure that builds the nested diagram:

```php
use Atelier\Diagram\State\StateDiagramBuilder;

Diagram::state()
    ->initial('Idle')
    ->composite('Checkout', fn (StateDiagramBuilder $checkout) => $checkout
        ->initial('Cart')
        ->transition('Cart', 'Paid', 'pay'), 'Checking out')
    ->transition('Idle', 'Checkout', 'add to cart')
    ->choice('ready')
    ->transition('Checkout', 'ready')
    ->transition('ready', 'Idle', 'declined')
    ->noteRightOf('Idle', 'Waits for a visitor')
    ->diagram()
    ->saveSvg('checkout.svg');
```

`state()`
: Declares a state. Re-declaring it with a label replaces that label; without one it is a no-op.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | State identifier. |
  | `$label` | `?string` | Display label; defaults to `$id`. |

`composite()`
: Declares a composite state. Its content is a diagram of its own: transitions stay inside it, and its state ids are unique across the whole tree.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | State identifier. |
  | `$content` | `\Closure` or `StateDiagram` | A closure receiving a fresh `StateDiagramBuilder`, or a built nested diagram. |
  | `$label` | `?string` | Display label; defaults to `$id`. |

`choice()` / `fork()` / `join()`
: Declares a routing pseudo-state: a decision diamond, or a bar that splits or merges concurrent transitions.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | State identifier. |

`noteRightOf()` / `noteLeftOf()`
: Places a note beside a state. Line breaks in the text are kept.

  | Argument | Type | Description |
  |---|---|---|
  | `$state` | `string` | State identifier; auto-declared when unknown. |
  | `$text` | `string` | Note text. |

`transition()`
: Adds a transition and auto-declares unknown endpoints. Declaration order is the layout tie-breaker.

  | Argument | Type | Description |
  |---|---|---|
  | `$from` | `string` | Source state identifier. |
  | `$to` | `string` | Target state identifier. |
  | `$label` | `?string` | Optional transition label. |

`initial()` / `final()`
: Adds a transition from or to the reserved pseudo-state. Reserved ids cannot be regular states.

  | Argument | Type | Description |
  |---|---|---|
  | `$to` / `$from` | `string` | State connected to the pseudo-state. |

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

`classDef()` / `addClass()` / `style()`
: Style states as Mermaid's `classDef`, `class` and `style` do, on top of the theme. `classDef default` throws when the diagram is built, as Mermaid rejects it; so does a style of a composite state.

  | Argument | Type | Description |
  |---|---|---|
  | `$name` / `$class` | `string` | Class name, a word. |
  | `$style` | `Style\|string` | Properties such as `'fill:#fee2e2,stroke:#b91c1c'`. |
  | `...$ids` / `$id` | `string` | States to style; an id that names none declares one. |

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Assembles the immutable `StateDiagram`. A diagram without states throws, and so does a state id declared in two scopes.

## Options

| Setting | Default | Effect |
|---|---|---|
| `direction(Direction)` | `TopToBottom` | ranks states as rows or as columns |
| `title(string)` | none | heading above the diagram |
| `Theme::minNodeWidth` / `minNodeHeight` | `null` | floor for state boxes, so a row of states reads evenly |

- **Determinism**: layout is source-order based and deterministic; the same model always yields the same SVG.
- **Line breaks**: `<br>` or `"\n"` breaks a state label, a composite label, a transition label or a note; the box grows for the lines.

`Layout\State\StateLayoutEngine` ranks states with `Layout\Support\LayeredGraph`: longest path from the initial/source states (breaking cycles by ignoring back edges), then a few barycenter sweeps to reduce crossings. Ranks are placed as rows or columns, in either order. States render as rounded rectangles, the initial pseudo-state as a small filled circle, the final one as a double circle, a choice as a diamond, a fork or join as a bar. A composite state is laid out on its own, then placed as one box with its label in a header band. A note sits beside its state, joined by a dashed line. Nodes are placed and transitions routed as in a flowchart (`Layout\Graph\GraphLayout`): rounded orthogonal paths that leave and enter along the flow, take free channels past the ranks they skip and never cross a state; a self-loop goes round the state's far side. Labels sit on a free stretch of their path, over a background halo.

<img src="../images/state-diagram-direction.svg" alt="The same state machine laid out from top to bottom">

The example without its `direction LR` line, so top to bottom, the default. Direction is a layout decision, so the graph is unchanged and only its shape moves.

## Themes

State diagrams use `nodeFillColor` and `nodeStrokeColor` for the state boxes, `edgeColor` for edges and the pseudo-states, `textColor` for state labels, `mutedTextColor` for transition labels and for note outlines and links, and `backgroundColor` for the halo behind each transition label.

A state can override the theme with `classDef`, `class` and `style`, read from a source or set on the builder: fill, stroke, stroke width, dashes, text colour and bold. See [Mermaid support](../mermaid.md#state-diagram-subset).

All presets apply (`Theme::default()`, `dark()`, `blueprint()`, `mono()`, `neutral()`), and a `Scene\BackgroundPattern` (as in `blueprint()`) sits behind the states. See [Theming](../theming.md).

## Parse

Header keyword: `stateDiagram-v2` (or `stateDiagram`).

```php
$diagram = Diagram::fromMermaid($source);        // throws ParseException
$result  = Diagram::tryFromMermaid($source);      // non-throwing ParseResult
```

`toMermaid()` / `toMarkdown()` serialize a built model back, composites, pseudo-states and notes included; the title travels in a frontmatter block. Full grammar and round-trip rules: [Mermaid support](../mermaid.md#state-diagram-subset).

## Debug

On a rejected source, inspect `ParseResult::getDiagnostic()` (a `ParserDiagnostic` with a message, a stable `code`, and a source span) or catch `ParseException` (`getLineNumber()`, `getSourceLine()`). Render a code frame with `ParserDiagnosticFormatter`:

```php
$result = Diagram::tryFromMermaid($source);
if ($result->isFailure()) {
    echo \Atelier\Diagram\Parser\Support\ParserDiagnosticFormatter::format($result->getDiagnostic());
}
```

See [parser diagnostics](../mermaid.md#debugging).
