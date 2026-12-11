---
order: 120
title: Kanban
---
# Kanban Diagrams

A kanban board is a set of ordered columns, each holding an ordered stack of cards laid out left to right in source order.

<figure class="diagram-intro">
<img src="../images/kanban-diagram.svg" alt="A kanban board with columns and cards">
<figcaption>Ordered columns containing ordered stacks of cards.</figcaption>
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

```php
use Atelier\Diagram\Diagram;

$diagram = Diagram::kanban()
    ->title('Delivery board')
    ->column('todo', 'Todo')                  // declare a column
    ->card('todo', 'REQ-1', 'Write parser')   // add a card to a column
    ->card('todo', 'UI-2', 'Review SVG output')
    ->column('doing', 'Doing')
    ->card('doing', 'LAY-3', 'Layout docs')
    ->column('done', 'Done')
    ->card('done', 'SCN-1', 'Scene renderer')
    ->build();

Diagram::of($diagram)->saveSvg('kanban.svg');
```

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
  | `$ticket` | `?string` | Reference shown in place of the id, e.g. `MC-2037`. |
  | `$assigned` | `?string` | Who works on the card. |
  | `$priority` | `?string` | Free text; Mermaid knows `Very High`, `High`, `Low` and `Very Low`. |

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

`Layout\Kanban\KanbanLayoutEngine` renders columns as fixed-width lanes with a tinted header showing the label and card count, then stacks cards with a stable gap.

## Themes

Kanban uses `accentColors` per column: each column takes the next accent (cycled by index) as its header tint, so a larger palette gives more distinct columns. Lanes and cards use `nodeFillColor` and `nodeStrokeColor`, labels use `textColor`, and card ids and column counts use `mutedTextColor`.

All presets apply (`Theme::default()`, `dark()`, `blueprint()`, `mono()`, `neutral()`); `mono()` collapses the per-column accents to one tone. See [Theming](../theming.md).

<img src="../images/kanban-diagram-theme.svg" alt="The same board in the blueprint preset">

`Theme::blueprint()` changes the palette while preserving the board's column widths.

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
