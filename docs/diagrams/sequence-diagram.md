---
order: 30
title: Sequence
---
# Sequence Diagrams

A sequence diagram is a set of participants and the ordered messages exchanged between them over time, with optional activation bars and grouping blocks.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/sequence-diagram-dark.svg">
<img src="../images/sequence-diagram.svg" alt="A checkout sequence between a customer, an API and a database: numbered messages, an activation bar, a note over two lifelines, and an alt block inside a loop">
</picture>
<figcaption>The example below: an actor, numbered messages, an activation, a note, and nested loop and alt blocks.</figcaption>
</figure>

- [Overview](#overview)
- [Format](#format)
- [Builder API](#builder-api)
- [Options](#options)
- [Themes](#themes)
- [Parse](#parse)
- [Debug](#debug)

## Overview

The model lives in `Atelier\Diagram\Sequence\`: `SequenceDiagram`, `Participant` (`id`, `label` defaulting to the id, `actor`), `Message` (`from`, `to`, `label`, `arrow`), `SequenceBlock` (a `SequenceBlockKind` grouping a range of messages, with optional `SequenceBlockBranch` branches), `SequenceActivation` (an activation bar spanning a message range), and `SequenceNote` (text beside or across lifelines). Arrows are the `MessageArrow` enum, block kinds the `SequenceBlockKind` enum, note positions the `NotePlacement` enum. All model classes are immutable.

Reach for it to show a conversation ordered in time: a client and a server exchanging requests and replies, a checkout flow across services, a handshake. Use a [flowchart](flowchart.md) instead when the order is branching logic rather than messages, or a [state diagram](state-diagram.md) when you track one subject through its states.

## Format

Sequence diagrams round-trip through the Mermaid `sequenceDiagram` grammar:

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

| Arrow | Meaning | `MessageArrow` |
|---|---|---|
| `->>` / `-->>` | message / dashed reply, arrowhead | `Solid` / `Dashed` |
| `->` / `-->` | line without arrowhead | `SolidLine` / `DashedLine` |
| `-x` / `--x` | lost message, cross at the end | `SolidCross` / `DashedCross` |
| `-)` / `--)` | asynchronous message, open arrowhead | `SolidAsync` / `DashedAsync` |

`participant` draws a box, `actor` a person. `loop`, `alt`, `opt`, `par`, `critical` and `break` blocks close with `end` and nest to any depth; `else`, `and` and `option` separate the branches of `alt`, `par` and `critical`. `rect rgb(191, 223, 255)` shades the background behind a run of messages. `activate` / `deactivate` draw an activation bar, and so do the `+` and `-` shorthands on an arrow. `Note over A`, `Note over A,B`, `Note left of A` and `Note right of A` attach a note after the message above. `autonumber` numbers the messages that follow it, `autonumber off` stops, and `autonumber 10 5` restarts at 10 and counts by 5. Messages auto-declare unknown participants. Full grammar: [Mermaid support](../mermaid.md#sequence-diagram-subset).

## Builder API

`SequenceDiagramBuilder` (or `Diagram::sequence()`, which returns it) is the one way to build the model:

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

`$diagram->toSvg()` returns the SVG of the figure above, `$diagram->toMermaid()` its Mermaid source.

`title()`
: Sets a title serialized to Mermaid.

  | Argument | Type | Description |
  |---|---|---|
  | `$text` | `string` | Non-empty title. |

`participant()` / `actor()`
: Declares a participant drawn as a box, or as a person. Re-declaring an id throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Unique participant identifier. |
  | `$label` | `?string` | Display label; defaults to `$id`. |

`message()`
: Adds a message and auto-declares unknown endpoints.

  | Argument | Type | Description |
  |---|---|---|
  | `$from` | `string` | Source participant identifier. |
  | `$to` | `string` | Target participant identifier. |
  | `$label` | `string` | Message label. |
  | `$arrow` | `MessageArrow` | `Solid` by default; see the arrow table above. |

`loop()` / `opt()` / `break()`
: Frames the messages added inside the closure. Fragments nest: call another fragment method inside the closure.

  | Argument | Type | Description |
  |---|---|---|
  | `$label` | `string` | Fragment label. |
  | `$content` | `\Closure` | Receives the builder; must add at least one message. |

`alt()` / `par()` / `critical()`
: Frames several branches, one closure each. The first entry is the main branch; the others become `else`, `and` or `option`.

  | Argument | Type | Description |
  |---|---|---|
  | `$branches` | `array<string, \Closure>` | Branch label => content. |

`highlight()`
: Shades the background behind the messages added inside the closure (Mermaid `rect`).

  | Argument | Type | Description |
  |---|---|---|
  | `$color` | `string` | CSS colour, e.g. `rgb(191, 223, 255)`. |
  | `$content` | `\Closure` | Receives the builder. |

`noteOver()` / `noteLeftOf()` / `noteRightOf()`
: Attaches a note after the last message. `noteOver()` takes an optional second participant to span.

  | Argument | Type | Description |
  |---|---|---|
  | `$participant` | `string` | Participant identifier; auto-declared when unknown. |
  | `$text` | `string` | Note text. |
  | `$through` | `?string` | `noteOver()` only: second participant the note spans to. |

`autonumber()`
: Shows message numbers from the next message on, or hides them. As in Mermaid, every message counts, shown or not: called after the first message, it numbers the second one 2.

  | Argument | Type | Description |
  |---|---|---|
  | `$autonumber` | `bool` | `true` shows the numbers, `false` hides them (`autonumber off`). |
  | `$start` | `?float` | Number of the next message, at most two decimals; zero keeps the count. |
  | `$step` | `?float` | What each message adds, after a start: 1 when not given; zero keeps the step. |

`activate()` / `deactivate()`
: Opens or closes an activation bar. Invalid activation state throws; bars left open at `build()` close at the last message.

  | Argument | Type | Description |
  |---|---|---|
  | `$participant` | `string` | Participant identifier. |

`block()`
: Low-level form of the fragment methods, taking message indexes. The closures compute them for you.

  | Argument | Type | Description |
  |---|---|---|
  | `$kind` | `SequenceBlockKind` | Block kind. |
  | `$label` | `string` | Block label. |
  | `$firstMessageIndex` | `int` | First included message index. |
  | `$lastMessageIndex` | `int` | Last included message index. |
  | `$branches` | `list<SequenceBlockBranch>` | Optional branch definitions. |

`messageCount()`
: Returns the current message count, for `block()` index ranges.

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Assembles the immutable `SequenceDiagram`. A diagram without participants throws.

## Options

| Setting | Default | Effect |
|---|---|---|
| `title(string)` | none | heading included in Mermaid serialization |
| `loop()`, `alt()`, `opt()`, `par()`, `critical()`, `break()` | none | frame a run of messages; branches split it; fragments nest |
| `highlight(color, content)` | none | shades the background behind a run of messages |
| `noteOver()`, `noteLeftOf()`, `noteRightOf()` | none | note after the last message |
| `autonumber()` | off | numbers the messages that follow |
| `activate()` / `deactivate()` | none | activation bars over a lifeline |

- **Determinism**: layout is source-order based and deterministic; the same model always yields the same SVG.
- **Line breaks and wrapping**: `<br>` or `"\n"` breaks a message, a note, a participant label or the title of a block or branch. A message wraps to the distance between the lifelines it joins, at most `24 * spacingUnit`, and its row grows for the lines; a note wraps at `22 * spacingUnit`.

`Layout\Sequence\SequenceLayoutEngine` solves participant tracks with `atelier/layout`, then draws headers, dotted lifelines, block spans, message rows with labels and arrowheads, notes, and self-message loops into the shared `Scene` IR. Dashed messages use a dashed line; self-messages draw a small loop back to the same lifeline. A nested fragment opens below the fragments that contain it, closes above them, and is inset on both sides. A note lengthens the row of the message it follows.

## Themes

Sequence diagrams use `nodeFillColor` and `nodeStrokeColor` for participant headers and activation bars, `edgeColor` for message lines, arrowheads and autonumber discs, `mutedTextColor` for lifelines and block frames, `textColor` for message labels, and `backgroundColor` behind label halos. Block frames are unfilled outlines stroked with `mutedTextColor`, so they sit cleanly on any preset.

All presets apply (`Theme::default()`, `dark()`, `blueprint()`, `mono()`, `neutral()`); no `Scene\BackgroundPattern` is drawn for this type. See [Theming](../theming.md).

<img src="../images/sequence-diagram-theme.svg" alt="The same sequence diagram in the mono preset">

`Theme::mono()`: a single ink, no accent cycle. Useful when the output is going to be printed or embedded in a document that owns its own colours.

## Parse

Header keyword: `sequenceDiagram`.

```php
$diagram = Diagram::fromMermaid($source);        // throws ParseException
$result  = Diagram::tryFromMermaid($source);      // non-throwing ParseResult
```

`toMermaid()` / `toMarkdown()` serialize titles, blocks, and activations in canonical form. Full grammar and round-trip rules: [Mermaid support](../mermaid.md#sequence-diagram-subset).

## Debug

On a rejected source, inspect `ParseResult::getDiagnostic()` (a `ParserDiagnostic` with a message, a stable `code`, and a source span) or catch `ParseException` (`getLineNumber()`, `getSourceLine()`). Render a code frame with `ParserDiagnosticFormatter`:

```php
$result = Diagram::tryFromMermaid($source);
if ($result->isFailure()) {
    echo \Atelier\Diagram\Parser\Support\ParserDiagnosticFormatter::format($result->getDiagnostic());
}
```

See [parser diagnostics](../mermaid.md#debugging).
