---
order: 30
title: Sequence
description: Participants and the messages they exchange over time, with activations, notes, numbering and nested blocks. Mermaid sequenceDiagram syntax, PHP builder, layout, themes and errors.
---
# Sequence diagrams

A sequence diagram is a set of participants and the messages they exchange, in time order, with activation bars, notes and blocks that group messages.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/sequence-diagram-dark.svg">
<img src="../images/sequence-diagram.svg" alt="A checkout sequence between a customer, an API and a database: numbered messages, an activation bar, a note over two lifelines, and an alt block inside a loop">
</picture>
<figcaption>The example below: an actor, numbered messages, an activation, a note, and nested loop and alt blocks.</figcaption>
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

Use a sequence diagram when the order of messages between parties matters: a client and a server, a checkout across services, a handshake.

Use a [flowchart](flowchart.md) instead for branching logic without parties, and a [state diagram](state-diagram.md) when one subject moves between states.

## Example

Building in PHP? Skip to [Builder API](#builder-api).

<!-- example: ../examples/sequence-diagram.mmd -->
```mermaid
sequenceDiagram
    title Checkout
    autonumber
    actor User as Customer
    participant Api as API
    participant Db as Database
    User->>+Api: Pay
    Note over Api,Db: Unique index on cart id
    loop Up to 3 times
        Api->>Db: INSERT order
        alt Saved
            Db-->>Api: id
        else Conflict
            Db--xApi: duplicate key
        end
    end
    Api-->>-User: Receipt
```

The same diagram, built in PHP:

<!-- example: ../examples/sequence-diagram.php -->
```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Sequence\MessageArrow;
use Atelier\Diagram\Sequence\SequenceDiagramBuilder;

$diagram = Diagram::sequence()
    ->title('Checkout')
    ->autonumber()
    ->actor('User', 'Customer')
    ->participant('Api', 'API')
    ->participant('Db', 'Database')
    ->message('User', 'Api', 'Pay')
    ->activate('Api')
    ->noteOver('Api', 'Unique index on cart id', 'Db')
    ->loop('Up to 3 times', fn (SequenceDiagramBuilder $retry) => $retry
        ->message('Api', 'Db', 'INSERT order')
        ->alt([
            'Saved' => fn (SequenceDiagramBuilder $saved) => $saved
                ->message('Db', 'Api', 'id', MessageArrow::Dashed),
            'Conflict' => fn (SequenceDiagramBuilder $conflict) => $conflict
                ->message('Db', 'Api', 'duplicate key', MessageArrow::DashedCross),
        ]))
    ->message('Api', 'User', 'Receipt', MessageArrow::Dashed)
    ->deactivate('Api')
    ->diagram();
```

Render either one with `$diagram->toSvg()`, or `Diagram::fromMermaid($source)->toSvg()` for the Mermaid text. Both give the figure above.

## Mermaid syntax

Header: `sequenceDiagram`.

| Statement | Meaning |
|---|---|
| `participant A` / `participant A as Alice` | participant drawn as a box, optionally labelled |
| `actor A` / `actor A as Alice` | participant drawn as a person |
| `A->>B: text` / `A-->>B: text` | message, solid or dashed, with an arrowhead |
| `A->B: text` / `A-->B: text` | line without an arrowhead |
| `A-xB: text` / `A--xB: text` | cross at the end |
| `A-)B: text` / `A--)B: text` | open arrowhead, for an asynchronous message |
| `A->>+B: text` / `B-->>-A: text` | `+` activates the receiver, `-` deactivates the sender |
| `activate A` / `deactivate A` | opens or closes an activation bar |
| `Note over A: text` / `Note over A,B: text` | note over one participant, or across two |
| `Note left of A: text` / `Note right of A: text` | note beside a lifeline |
| `loop`, `opt`, `break` + label ... `end` | block around a run of messages |
| `alt` / `else`, `par` / `and`, `critical` / `option` ... `end` | block with branches |
| `rect rgb(191, 223, 255)` ... `end` | shaded background behind a run of messages |
| `autonumber` / `autonumber off` / `autonumber 10 5` | numbers the messages that follow, stops, or restarts at 10 counting by 5 |
| `title Checkout` | title |

- Participant ids match `[A-Za-z_][A-Za-z0-9_]*`. A message or a note declares the participants it names. A `participant` or `actor` line may come after a message names its id, or come twice, as in Mermaid: the participant keeps its place, takes the label and kind of a line that gives a label (`participant A as Alice`), and stays as it was otherwise.
- Blocks nest to any depth. Every block and every branch holds at least one message.
- An activation does not stack: `+` or `activate` on a participant already active is an error. A bar left open closes at the last message.
- A start alone counts by 1. Every message counts, numbered or not. `autonumber 10;` is an error, as in Mermaid; `autonumber 10 ;` is read.
- `;` may end a statement. `%%` starts a comment only on a line of its own; after a message, it is part of the text.
- `<br>` breaks a message, a note, a participant label, or the title of a block or branch. See [line breaks](../reference/mermaid.md#line-breaks).

**Not supported.** Mermaid's documentation has 38 sequence diagram examples: 22 read as written, 2 read in lenient mode, 14 are rejected. 9 of the 14 use the `@{ "type": … }` form.

| Mermaid feature | Here | Write instead |
|---|---|---|
| `participant A@{ "type": "database" }` (boundary, control, entity, database, collections, queue) | rejected | `participant A` or `actor A` |
| `create participant C`, `destroy C` | rejected | declare the participant at the top |
| `box Purple A & B` ... `end` | rejected | leave the box out |
| `A->>()B` (central connection) | rejected | `A->>B` |
| `A->>+B` while `B` is active (stacked activations) | rejected | one activation: close it before opening another |
| `A<<->>B` (two-headed message) | rejected | one message each way |
| `link`, `links`, `properties` | dropped when lenient | leave it out |
| `look` in the frontmatter `config:` | ignored, with a warning | nothing: this package lays the diagram out |

## Builder API

`Diagram::sequence()` returns a `SequenceDiagramBuilder`. Its methods return the builder, except `messageCount()`, `diagram()` and `build()`.

`participant()` / `actor()`
: Declares a participant drawn as a box, or as a person. Participants are drawn in the order they are declared or first named. Declaring an id again, or after a message named it, keeps its place: with a label, it takes the new label and kind; without one, nothing changes, as in Mermaid.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Participant id. |
  | `$label` | `?string` | Label; the id by default. |

`message()`
: Adds a message. A participant never declared becomes a box labelled with its id.

  | Argument | Type | Description |
  |---|---|---|
  | `$from` | `string` | Sender id. |
  | `$to` | `string` | Receiver id. |
  | `$label` | `string` | Message text; a blank one throws. |
  | `$arrow` | `MessageArrow` | `Solid` (`->>`) by default, `Dashed` (`-->>`), `SolidLine`, `DashedLine`, `SolidCross`, `DashedCross`, `SolidAsync` or `DashedAsync`. |

`noteOver()` / `noteLeftOf()` / `noteRightOf()`
: Adds a note after the last message, or before the first one when none is added yet. A participant never declared becomes one.

  | Argument | Type | Description |
  |---|---|---|
  | `$participant` | `string` | Participant id. |
  | `$text` | `string` | Note text; a blank one throws. |
  | `$through` | `?string` | `noteOver()` only: a second participant the note spans to. |

`activate()` / `deactivate()`
: Opens or closes an activation bar on a participant, from the last message on. Activating before any message, activating a participant already active, or deactivating one that is not, throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$participant` | `string` | Participant id. |

`autonumber()`
: Shows message numbers from the next message on, or hides them. Every message counts, shown or not: called after the first message, it numbers the second one 2.

  | Argument | Type | Description |
  |---|---|---|
  | `$autonumber` | `bool` | `true` by default; `false` hides the numbers (`autonumber off`). |
  | `$start` | `?float` | Number of the next message, at most two decimals; zero keeps the count. |
  | `$step` | `?float` | What each message adds; 1 after a start when not given; zero keeps the step. |

`loop()` / `opt()` / `break()`
: Puts a block around the messages the closure adds. A block method called inside the closure nests.

  | Argument | Type | Description |
  |---|---|---|
  | `$label` | `string` | Block title. |
  | `$content` | `\Closure` | Receives the builder; must add at least one message. |

`alt()` / `par()` / `critical()`
: Puts a block with branches around the messages the closures add. The first entry opens the block; the others become `else`, `and` or `option`.

  | Argument | Type | Description |
  |---|---|---|
  | `$branches` | `array<string, \Closure>` | Branch title => closure; at least one entry, and each closure adds at least one message. |

`highlight()`
: Shades the background behind the messages the closure adds, as `rect`.

  | Argument | Type | Description |
  |---|---|---|
  | `$color` | `string` | `rgb()`, `rgba()`, `#hex` or a colour name; anything else throws. |
  | `$content` | `\Closure` | Receives the builder; must add at least one message. |

`block()`
: Adds a block by message index, the low-level form of the methods above. Messages count from 0.

  | Argument | Type | Description |
  |---|---|---|
  | `$kind` | `SequenceBlockKind` | `Loop`, `Alt`, `Opt`, `Par`, `Critical`, `Break` or `Rect`. |
  | `$label` | `string` | Block title, or a `Rect` colour. |
  | `$firstMessageIndex` | `int` | First message in the block. |
  | `$lastMessageIndex` | `int` | Last message in the block. |
  | `$branches` | `list<SequenceBlockBranch>` | Branches, the first one included; none for a block without branches. |

`boundary()`
: Needed only with `block()`. Call it where a block opens, or a branch starts, between two messages: a note added next is then placed after that point, not before it. `block()` marks the block's `end` itself, and the closure methods (`loop()`, `alt()`…) mark every boundary.

`messageCount()`
: Returns the number of messages so far, for `block()` indexes.

`title()`
: Sets the title, drawn above the diagram and written as a `title` line.

  | Argument | Type | Description |
  |---|---|---|
  | `$text` | `string` | Title; a blank one throws. |

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Returns the immutable `SequenceDiagram`. A diagram without a participant throws.

## Styling

No style statements: use a [theme](../guides/theming.md). To shade a run of messages, put a `rect` block around them; it fills the block's area with its colour at 35% opacity, behind the lifelines.

```mermaid
sequenceDiagram
    Alice->>Bob: Hello
    rect rgb(191, 223, 255)
    Bob->>Alice: Hi
    Alice->>Bob: How are you?
    end
```

```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Sequence\SequenceDiagramBuilder;

$diagram = Diagram::sequence()
    ->message('Alice', 'Bob', 'Hello')
    ->highlight('rgb(191, 223, 255)', fn (SequenceDiagramBuilder $shaded) => $shaded
        ->message('Bob', 'Alice', 'Hi')
        ->message('Alice', 'Bob', 'How are you?'))
    ->diagram();
```

[Styling](../guides/styling.md) compares the style statements of every type.

## Layout and options

| Setting | Default | Effect |
|---|---|---|
| `title()` / `title Checkout` | none | title above the diagram |
| `autonumber()` / `autonumber` | off | a numbered disc at the start of each message |
| `Theme::$spacingUnit` | 8 on the default theme | gaps, and the wrap widths below |

How it is drawn (`Layout\Sequence\SequenceLayoutEngine`):

- Participants are columns of equal width, in the order they are declared or first named, each as wide as the widest header. The diagram is at least 360px wide.
- Each message takes a row, in source order. A message wraps to the distance between the lifelines it joins, at most `24 * spacingUnit`, and its row grows for the lines. A note wraps at `22 * spacingUnit` and lengthens the row of the message it follows.
- A block is an outlined frame with its title in the top left corner, and dashed lines between branches. A nested block opens below the blocks that hold it, closes above them, and is inset on both sides. A message to its own participant loops back to the lifeline.

## Themes

| Theme field | Used for |
|---|---|
| `nodeFillColor`, `nodeStrokeColor` | participant boxes, the actor's figure, activation bars; `nodeFillColor` also fills notes |
| `edgeColor` | messages, arrowheads and number discs (follows `nodeStrokeColor` when null); the digits take `Theme::inkOn()` of it |
| `textColor` | participant labels, messages, notes |
| `mutedTextColor` | lifelines, block frames and titles, branch lines, note outlines |
| `backgroundColor` | the halo behind message labels and block titles |
| `fontFamily`, `fontSize`, `spacingUnit`, `strokeWidth` | text, gaps and lines |

`Theme::mono()` on the example: black ink on white, grey lifelines and frames, and black number discs with white digits.

<img src="../images/gallery/sequence-diagram-mono.svg" alt="The checkout sequence in the mono preset: black outlines and text on white, grey dotted lifelines and block frames">

See [Theming](../guides/theming.md).

## Round-trip

`$diagram->toMermaid()` on the example writes:

```mermaid
sequenceDiagram
    title Checkout
    autonumber
    actor User as Customer
    participant Api as API
    participant Db as Database
    User->>Api: Pay
    activate Api
    Note over Api,Db: Unique index on cart id
    loop Up to 3 times
    Api->>Db: INSERT order
    alt Saved
    Db-->>Api: id
    else Conflict
    Db--xApi: duplicate key
    end
    end
    Api-->>User: Receipt
    deactivate Api
```

- Every participant is declared at the top, in order, including those a message declared.
- `+` and `-` on a message become `activate` and `deactivate` lines; a bar left open gets a `deactivate` after the last message.
- Lines inside blocks are not indented. A `;` at the end of a statement is dropped.
- Comments are lost, and so is what lenient mode drops.
- `toMermaid()` rejects a model it cannot write: a participant id that holds a space or is not a word.

## Errors

| You write | Message | Write instead |
|---|---|---|
| `A->>+B` twice, with no `-` between | `Sequence participant "B" is already active` | `B-->>-A` before the second `+`, or no second `+` |
| `create participant C` | `Unsupported sequence diagram syntax: participant creation and destruction are not supported` | `participant C` at the top |
| `box Purple A & B` | `Unsupported sequence diagram syntax: "box" groups are not supported` | leave the box out |
| `loop Every minute` then `end` | `Sequence block must contain at least one message` | a message inside the block |
| `autonumber 10;` | `Unsupported sequence diagram syntax: Mermaid reads no ";" right after an autonumber number: end the line there, or put a space before the ";"` | `autonumber 10` |


Errors common to every type are in [Troubleshooting](../guides/troubleshooting.md).

## Model

`Atelier\Diagram\Sequence\`, all `final readonly`:

- `SequenceDiagram`: `participants` (at least one), `messages`, `title`, `blocks`, `activations`, `notes`, `autonumber` (number every message from 1), `numbering` (the `autonumber` statements otherwise).
- `Participant`: `id`, `label`, `actor`.
- `Message`: `from`, `to`, `label`, `arrow` (`MessageArrow`).
- `SequenceBlock`: `kind` (`SequenceBlockKind`), `label` (the title, or a `rect` colour), `firstMessageIndex`, `lastMessageIndex`, `branches` (`SequenceBlockBranch`: `label`, `firstMessageIndex`, `lastMessageIndex`).
- `SequenceActivation`: `participant`, `firstMessageIndex`, `lastMessageIndex`.
- `SequenceNote`: `text`, `participants`, `placement` (`NotePlacement`: `Over`, `LeftOf` or `RightOf`), `afterMessageIndex`, `boundaries`.
- `SequenceNumbering`: `beforeMessage`, `visible`, `start`, `step`.
