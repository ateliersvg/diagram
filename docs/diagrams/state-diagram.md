---
metaTitle: 'SVG State diagram in PHP'
order: 20
title: State
description: States, transitions, composite states, choices, forks, joins and notes. Mermaid stateDiagram-v2 syntax, PHP builder, styles, layout, themes and errors.
---
# State diagrams

A state diagram is a set of named states and the labelled transitions between them, with an initial and a final pseudo-state.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/state-diagram-dark.svg">
<img src="../images/state-diagram.svg" alt="An order lifecycle from left to right: Idle, a Checking out composite state holding Cart and Paid, a choice, and Shipped, with a note right of Idle, level with it">
</picture>
<figcaption>The example below: a composite state, a choice, a note, and the start and end pseudo-states.</figcaption>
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

Use a state diagram when one subject moves between states: an order from cart to shipped, a document through review, a connection through its handshake.

Use a [flowchart](flowchart.md) instead for the steps and decisions of a process, and a [sequence diagram](sequence-diagram.md) when the order of messages between parties matters.

## Example

Building in PHP? Skip to [Builder API](#builder-api).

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

The same diagram, built in PHP:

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

Render either one with `$diagram->toSvg()`, or `Diagram::fromMermaid($source)->toSvg()` for the Mermaid text. Both give the figure above.

## Mermaid syntax

Header: `stateDiagram-v2` or `stateDiagram`. Without a `direction` line, the diagram runs top to bottom.

| Statement | Meaning |
|---|---|
| `direction TB` / `LR` / `BT` / `RL` | direction; also valid inside a composite state |
| `A --> B` / `A --> B : label` | transition, optionally labelled; endpoints are declared on first use |
| `[*] --> A` / `A --> [*]` | transition from the initial pseudo-state, or to the final one |
| `state A` / `state "Label" as A` | declares a state, optionally with a label |
| `A : description` | sets the label of `A` |
| `state A {` ... `}` / `state "Label" as A {` ... `}` | composite state holding a diagram of its own; composites nest |
| `state A <<choice>>` / `<<fork>>` / `<<join>>` | choice diamond, or a bar that splits or merges transitions |
| `note right of A : text` / `note left of A : text` | note beside a state |
| `note right of A` ... `end note` | note over several lines |
| `classDef`, `class`, `A --> B:::name`, `style` | styles, see [Styling](#styling) |

- State ids match `[A-Za-z_][A-Za-z0-9_]*`.
- A state id belongs to one scope. A transition that names a state declared inside another composite is an error: transitions stay inside a composite, or join composites as a whole.
- A state already used in a transition may be declared a choice, fork or join afterwards. A choice, fork or join never becomes a composite.
- `%%` starts a comment only on a line of its own, and `;` does not end a statement.
- `<br>` breaks a state description, a composite label, a transition label or a note. See [line breaks](../reference/mermaid.md#line-breaks).

**Not supported.** Mermaid's documentation has 22 state diagram examples: 16 read as written, 3 read in lenient mode, 3 are rejected.

| Mermaid feature | Here | Write instead |
|---|---|---|
| `--` (concurrency regions inside a composite) | rejected | separate composites, or a `<<fork>>` and a `<<join>>` |
| a bare state id on a line, such as `stateId` | rejected | `state stateId` |
| `A --> B %% comment` (comment after a statement) | rejected | the comment on a line of its own |
| a style with another property, such as `font-style:italic` | dropped when lenient | the properties listed under [Styling](#styling) |
| `class end badBadEvent` (a style of a state that does not exist) | dropped when lenient | name a declared state |
| `classDef`, `class`, `style` or `:::` inside a composite | dropped when lenient | the statement at the top level |
| `classDef default`, a class on `[*]`, a style of a composite state | dropped when lenient | leave it out: Mermaid rejects or ignores it |
| `A:::name` on a state written alone | rejected | `class A name` |
| `look`, `layout` in the frontmatter `config:` | ignored, with a warning | nothing: this package lays the diagram out |

## Builder API

`Diagram::state()` returns a `StateDiagramBuilder`. Its methods return the builder, except `diagram()` and `build()`.

`state()`
: Declares a state. Declared again, a state takes the new label when one is given; without one, the call does nothing.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | State id. |
  | `$label` | `?string` | Label; the id by default. |

`transition()`
: Adds a transition. An endpoint never declared becomes a state labelled with its id. The pseudo-states are `StateDiagram::INITIAL` and `StateDiagram::FINAL`, not the string `'[*]'`.

  | Argument | Type | Description |
  |---|---|---|
  | `$from` | `string` | Source state id, or `StateDiagram::INITIAL`, or `[*]` as in Mermaid. |
  | `$to` | `string` | Target state id, or `StateDiagram::FINAL`, or `[*]` as in Mermaid. |
  | `$label` | `?string` | Transition label. |

`initial()`
: Adds a transition from the initial pseudo-state, as `[*] --> A`.

  | Argument | Type | Description |
  |---|---|---|
  | `$to` | `string` | Target state id. |

`final()`
: Adds a transition to the final pseudo-state, as `A --> [*]`.

  | Argument | Type | Description |
  |---|---|---|
  | `$from` | `string` | Source state id. |

`noteRightOf()` / `noteLeftOf()`
: Adds a note beside a state. A state never declared becomes one. `"\n"` breaks the text.

  | Argument | Type | Description |
  |---|---|---|
  | `$state` | `string` | State id. |
  | `$text` | `string` | Note text. |

`composite()`
: Declares a composite state that holds a diagram of its own. A state already declared becomes the composite and keeps its label unless one is given. A choice, fork or join cannot become one.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | State id. |
  | `$content` | `\Closure` or `StateDiagram` | A closure that receives a new builder, or a built diagram. |
  | `$label` | `?string` | Label; the id by default. |

`choice()` / `fork()` / `join()`
: Declares a choice diamond, or a bar that splits or merges transitions. A state declared with a label cannot become one.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | State id. |

`direction()`
: Sets the direction.

  | Argument | Type | Description |
  |---|---|---|
  | `$direction` | `Direction` | `TopToBottom` by default, `LeftToRight`, `BottomToTop` or `RightToLeft`. |

`classDef()`
: Defines a style class, as `classDef`. Defined again, a class keeps its properties and takes the new ones on top. The name `default` throws at `build()`.

  | Argument | Type | Description |
  |---|---|---|
  | `$name` | `string` | Class name, a word: no hyphen. |
  | `$style` | `Style` or `string` | A `Model\Style`, or Mermaid's form: `'fill:#fee2e2,stroke:#b91c1c'`. |

`addClass()`
: Gives a class to states, as `class`. An id may name a state inside a composite; an id that names no state declares one. The class given last wins, and a class given again moves to the end.

  | Argument | Type | Description |
  |---|---|---|
  | `$class` | `string` | Class name. |
  | `...$ids` | `string` | State ids. |

`style()`
: Styles one state on top of its classes, as `style`. Styled again, a state takes the new style in place of the old one, as Mermaid's `style` does. A style of a composite state throws at `build()`.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | State id. |
  | `$style` | `Style` or `string` | The style. |

`title()`
: Sets the title, drawn above the diagram and written as frontmatter.

  | Argument | Type | Description |
  |---|---|---|
  | `$title` | `string` | Title; a blank one throws. |

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Returns the immutable `StateDiagram`. A diagram without a state throws, and so does a state id declared in two scopes.

## Styling

A state diagram reads `classDef`, `class`, `:::` and `style`, at the top level only:

```mermaid
stateDiagram-v2
    [*] --> Pending
    Pending --> Done:::ok
    Pending --> Failed : timeout
    classDef ok fill:#dcfce7,stroke:#15803d
    classDef danger fill:#fee2e2,stroke:#b91c1c,color:#7f1d1d
    class Failed danger
    style Pending stroke-width:3px,font-weight:bold
```

The builder has the same statements: `classDef()`, `addClass()` and `style()`.

```php
use Atelier\Diagram\Diagram;

$diagram = Diagram::state()
    ->initial('Pending')
    ->transition('Pending', 'Done')
    ->transition('Pending', 'Failed', 'timeout')
    ->classDef('ok', 'fill:#dcfce7,stroke:#15803d')
    ->classDef('danger', 'fill:#fee2e2,stroke:#b91c1c,color:#7f1d1d')
    ->addClass('ok', 'Done')
    ->addClass('danger', 'Failed')
    ->style('Pending', 'stroke-width:3px,font-weight:bold')
    ->diagram();
```

- A style takes `fill`, `stroke`, `stroke-width`, `stroke-dasharray`, `color` (the text) and `font-weight`. A colour is a `#hex` or a name.
- `:::name` works at the end of a transition, on either state: `A:::hot --> B`.
- A state takes its classes in the order it was given them, then its own `style`. There is no `default` class.
- A second `style` of the same state replaces the first, in a source as in the builder, as in Mermaid.
- A style draws on plain states, choices, forks and joins; a composite state and the pseudo-states take none.
- A fill with no `color` gets text in `Theme::inkOn()` of the fill: the text or background colour that reads best on it.

[Styling](../guides/styling.md) compares the style statements of every type.

## Layout and options

| Setting | Default | Effect |
|---|---|---|
| `direction()` / `direction LR` | top to bottom | `TB`, `LR`, `BT` or `RL` |
| `title()` / frontmatter `title:` | none | title above the diagram |
| `Theme::$minNodeWidth`, `$minNodeHeight` | none | the smallest state box |

The example without its `direction LR` line:

<img src="../images/state-diagram-direction.svg" alt="The same state machine laid out from top to bottom">

How it is drawn (`Layout\State\StateLayoutEngine`):

- States are ranked along the transitions from the initial state, back edges ignored, and each rank is ordered to avoid crossings. A composite state is laid out on its own, then placed as one box with its label in a header band.
- Transitions are routed as in a flowchart: rounded orthogonal paths that leave and enter along the flow and take free channels past the ranks they skip. Labels sit on a free stretch of their path, over a halo of the background.
- A note sits on its side of its state, joined by a dashed line. Top to bottom, it joins the rank of its state, after it for `right of` and before it for `left of`. Left to right (or right to left), it goes after or before its state, as in Mermaid, which ranks a note after or before its state: the notes on one side of a rank get a rank of their own there, each level with its state and close to it, joined by a short straight line, and the edges between the ranks go round them, as in the figure at the top.

## Themes

| Theme field | Used for |
|---|---|
| `nodeFillColor`, `nodeStrokeColor` | state boxes, choice diamonds; `nodeFillColor` also fills notes |
| `nodeStrokeColor`, `backgroundColor` | composite frames and their header line |
| `edgeColor` | transitions, arrowheads, the pseudo-states, fork and join bars (follows `nodeStrokeColor` when null) |
| `textColor` | state labels, composite headers, note text |
| `mutedTextColor` | transition labels, note outlines and links |
| `backgroundColor` | the halo behind transition labels |
| `fontFamily`, `fontSize`, `spacingUnit`, `strokeWidth` | text, gaps and lines |

`Theme::neutral()` on the example: a warm grey canvas, beige states, brown-grey lines and an Optima-style font. The boxes keep their size.

<img src="../images/gallery/state-diagram-neutral.svg" alt="The order lifecycle in the neutral preset: beige states and grey lines on a warm grey canvas">

See [Theming](../guides/theming.md).

## Round-trip

`$diagram->toMermaid()` on the example writes:

```mermaid
---
title: Order lifecycle
---
stateDiagram-v2
    direction LR
    [*] --> Idle
    state "Checking out" as Checkout {
        [*] --> Cart
        Cart --> Paid : pay
    }
    Idle --> Checkout : add to cart
    state ready <<choice>>
    Checkout --> ready
    ready --> Shipped : authorized
    ready --> Idle : declined
    Shipped --> [*]
    note right of Idle: Waits for a visitor
```

- A state declaration moves before the first transition that names the state: here the composite moves above `Idle --> Checkout`.
- `A : description` becomes `state "description" as A`; `stateDiagram` becomes `stateDiagram-v2`; `note right of A : text` loses the space before the colon.
- Notes come after the structure, then the styles. `:::name` becomes a `class` line.
- Comments are lost, and so is what lenient mode drops.
- `toMermaid()` rejects a model it cannot write: a state id that holds a space or is not a word, such as `'[*]'` passed as a plain id.

## Errors

| You write | Message | Write instead |
|---|---|---|
| `A -> B` | `Unsupported state diagram syntax: a transition takes two dashes, as in "A --> B"` | `A --> B` |
| `--` inside a composite | `Unsupported state diagram syntax: concurrency regions ("--") are not supported` | separate composites, or `<<fork>>` and `<<join>>` |
| `classDef default fill:#fff` | `A state diagram takes no "default" class: Mermaid rejects "classDef default" there; it only changes the look: parse with strict: false to drop it` | a named class, given with `class` |
| `D --> B`, `B` inside composite `A` | `State "B" is declared in two scopes; transitions cannot cross a composite state boundary` | `D --> A` |
| `classDef hot font-style:italic` | `Unsupported style property "font-style"; supported: fill, stroke, color, stroke-width, stroke-dasharray, font-weight; it only changes the look: parse with strict: false to drop it` | a supported property |


Errors common to every type are in [Troubleshooting](../guides/troubleshooting.md).

## Model

`Atelier\Diagram\State\`, all `final readonly`:

- `StateDiagram`: `direction`, `states` (at least one), `transitions`, `title`, `notes`, `styles` (a `Model\StyleSheet`). The constants `INITIAL` and `FINAL` name the pseudo-states in transitions; they are never in `states`.
- `State`: `id`, `label`, `kind` (`StateKind`: `State`, `Choice`, `Fork` or `Join`), `composite` (the nested `StateDiagram`, or null).
- `Transition`: `from`, `to`, `label` (a `Model\Label`, or null).
- `StateNote`: `state`, `text`, `left` (true for `left of`).
