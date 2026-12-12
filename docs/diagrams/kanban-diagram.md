---
order: 120
title: Kanban
---
# Kanban Diagrams

A kanban board is a set of ordered columns, each holding an ordered stack of cards laid out left to right in source order.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/kanban-diagram-dark.svg">
<img src="../images/kanban-diagram.svg" alt="A kanban board with Todo, Doing and Done columns; one card shows its ticket, assignee and priority">
</picture>
<figcaption>The example below: three columns, four cards, one with metadata.</figcaption>
</figure>

- [Overview](#overview)
- [Format](#format)
- [Builder API](#builder-api)
- [Options](#options)
- [Themes](#themes)
- [Parse](#parse)
- [Debug](#debug)

## Overview

The model lives in `Atelier\Diagram\Kanban\`: `KanbanDiagram`, `KanbanColumn` (`id`, `label`, ordered `cards`), and `KanbanCard` (`id`, `label`, optional `ticket`, `assigned` and `priority`). All model classes are immutable.

Reach for it to show work items moving across the stages of a workflow: a backlog split into todo, doing, and done, or a review pipeline. Layout preserves source order and never sorts, balances, or applies WIP limits. Use a [flowchart](flowchart.md) instead when you need to show transitions between stages rather than the items parked in each one.

## Format

Kanban round-trips through the Mermaid `kanban` grammar. Indentation carries the structure: a line indented deeper than the current column is one of its cards.

<!-- example: ../examples/kanban-diagram.mmd -->
```mermaid
---
title: Delivery board
---
kanban
    todo[Todo]
        REQ-1[Write parser]
        UI-2[Review SVG output]@{ ticket: 'MC-2037', assigned: 'knsv', priority: 'High' }
    doing[Doing]
        LAY-3[Layout docs]
    done[Done]
        SCN-1[Scene renderer]
```

An item is `id[Label]`, `[Label]` or bare text; an item without an id gets `column1`, `card1`, and so on. Ids match `[A-Za-z_][A-Za-z0-9_-]*`, so issue-like ids such as `REQ-1` are accepted. Labels are the bracket text and cannot contain `]`. A card may carry `@{ ticket: ..., assigned: ..., priority: ... }`. The title travels in a frontmatter block, since Mermaid kanban has no title statement; the `title Text` line and the `id [Label]` spelling of earlier versions still parse. Tabs in the indentation and any other metadata key are rejected, never skipped. Full grammar: [Mermaid support](../mermaid.md#kanban-subset).

## Builder API

`KanbanDiagramBuilder` (or `Diagram::kanban()`, which returns it) is the one way to build the model:

<!-- example: ../examples/kanban-diagram.php -->
```php
use Atelier\Diagram\Diagram;

$diagram = Diagram::kanban()
    ->title('Delivery board')
    ->column('todo', 'Todo')
    ->card('todo', 'REQ-1', 'Write parser')
    ->card('todo', 'UI-2', 'Review SVG output', ticket: 'MC-2037', assigned: 'knsv', priority: 'High')
    ->column('doing', 'Doing')
    ->card('doing', 'LAY-3', 'Layout docs')
    ->column('done', 'Done')
    ->card('done', 'SCN-1', 'Scene renderer')
    ->diagram();
```

`$diagram->toSvg()` returns the SVG of the figure above, `$diagram->toMermaid()` its Mermaid source.

`title()`
: Sets a title, serialized as a frontmatter block in Mermaid output.

  | Argument | Type | Description |
  |---|---|---|
  | `$text` | `string` | Non-empty title. |

`column()`
: Declares a column. Empty labels and duplicate ids throw.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Unique column identifier. |
  | `$label` | `string` | Display label. |

`card()`
: Appends a card to an existing column. Unknown columns and duplicate card ids throw.

  | Argument | Type | Description |
  |---|---|---|
  | `$columnId` | `string` | Existing column identifier. |
  | `$id` | `string` | Unique card identifier. |
  | `$label` | `string` | Card label. |
  | `$ticket` | `?string` | Reference shown on the card, e.g. `MC-2037`; the id itself is never shown, as in Mermaid. |
  | `$assigned` | `?string` | Who works on the card. |
  | `$priority` | `?string` | Free text, written on the card; `Very High`, `High`, `Low` and `Very Low` also draw a red, orange, blue or light blue rule inside the card's left edge, as in Mermaid, each moved towards `textColor` until it reaches 3:1 against the card; on a gray theme such as `mono()` the rules are grays, darker for a higher priority. |

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Assembles the immutable `KanbanDiagram`. A diagram without columns throws.

## Options

| Setting | Default | Effect |
|---|---|---|
| `title(string)` | none | heading above the board, written to Mermaid as a frontmatter block |
| `Theme::spacingUnit` | per preset | lane width, gaps, header height, card padding |
| `Theme::fontSize` | per preset | card and header text size |

- **Order**: layout is source-order based and deterministic. Columns run left to right, cards top to bottom, in declaration order. There is no sorting or balancing.
- **Card wrapping**: card labels wrap into multiple text lines when they exceed the card content width; column width is fixed.

`Layout\Kanban\KanbanLayoutEngine` renders columns as fixed-width lanes with a tinted header showing the label and card count, then stacks cards with a stable gap. A card shows its ticket and details on a first row when it has any, then its label; a card with neither is only as tall as its label. A title wider than the board widens the canvas.

## Themes

Kanban uses `accentColors` per column: each column takes the next accent as its header tint, then lighter and darker versions of them past the last accent. Lanes use `nodeFillColor`, cards `backgroundColor` so they stand out from their lane, both outlined in `nodeStrokeColor`; labels use `textColor`, and tickets, details and column counts use `mutedTextColor`.

All presets apply (`Theme::default()`, `dark()`, `blueprint()`, `mono()`, `neutral()`); `mono()` collapses the per-column accents to one tone. See [Theming](../theming.md).

<img src="../images/kanban-diagram-theme.svg" alt="The same board in the blueprint preset">

`Theme::blueprint()` on the same board: a navy grid and a monospace font.

## Parse

Header keyword: `kanban`.

```php
$diagram = Diagram::fromMermaid($source);        // throws ParseException
$result  = Diagram::tryFromMermaid($source);      // non-throwing ParseResult
```

`toMermaid()` / `toMarkdown()` serialize a built model back in Mermaid's own spelling: `id[Label]` items, card metadata, and the title in frontmatter. Full grammar and round-trip rules: [Mermaid support](../mermaid.md#kanban-subset).

## Debug

On a rejected source, inspect `ParseResult::getDiagnostic()` (a `ParserDiagnostic` with a message, a stable `code`, and a source span) or catch `ParseException` (`getLineNumber()`, `getSourceLine()`). Render a code frame with `ParserDiagnosticFormatter`:

```php
$result = Diagram::tryFromMermaid($source);
if ($result->isFailure()) {
    echo \Atelier\Diagram\Parser\Support\ParserDiagnosticFormatter::format($result->getDiagnostic());
}
```

See [parser diagnostics](../mermaid.md#debugging).
