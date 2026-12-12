---
order: 80
title: Timeline
---
# Timeline Diagrams

A timeline is a sequence of events grouped into named sections, drawn as one horizontal lane per section along a shared axis.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/timeline-diagram-dark.svg">
<img src="../images/timeline-diagram.svg" alt="A product launch timeline in two sections, Discovery and Build, with one period holding two events">
</picture>
<figcaption>The example below: sections, periods, and a period with two events.</figcaption>
</figure>

- [Overview](#overview)
- [Format](#format)
- [Builder API](#builder-api)
- [Options](#options)
- [Themes](#themes)
- [Parse](#parse)
- [Debug](#debug)

## Overview

The model lives in `Atelier\Diagram\Timeline\`: `TimelineDiagram` (sections plus an optional `Title`), `TimelineSection` (`title`, empty for a timeline without lanes, and a non-empty list of events), and `TimelineEvent` (`label`, `date`). All model classes are immutable.

Reach for it to show ordered events grouped into lanes: product plans, release narratives, incident reviews, and project phases. Use it when the point is "what happened in which lane" rather than a charted date scale. Dates are rendered as labels; they are not parsed or scaled onto a calendar axis.

## Format

<!-- example: ../examples/timeline-diagram.mmd -->
```mermaid
timeline
    title Product launch
    section Discovery
        2026-01 : Research complete
        2026-02 : Prototype review : Pricing set
    section Build
        2026-04 : Private beta
        2026-06 : Public launch
```

This is the Mermaid `timeline` grammar: a line is the time period, a colon, then the event. One period can carry several events, on the same line (`2004 : Facebook : Google`) or on continuation lines that start with a colon. `title` and `section` are both optional; a timeline without sections is a single lane. The time period is free text, shown as a label.

> Versions up to 0.8 read the line the other way round (`Label : date`). Swap the two sides of each line when you upgrade. Full grammar: [Mermaid support](../mermaid.md#timeline-subset).

## Builder API

`TimelineDiagramBuilder` (or `Diagram::timeline()`, which returns it) is the one way to build the model:

<!-- example: ../examples/timeline-diagram.php -->
```php
use Atelier\Diagram\Diagram;

$diagram = Diagram::timeline()
    ->title('Product launch')
    ->section('Discovery')
    ->event('Research complete', '2026-01')
    ->event('Prototype review', '2026-02')
    ->event('Pricing set', '2026-02')
    ->section('Build')
    ->event('Private beta', '2026-04')
    ->event('Public launch', '2026-06')
    ->diagram();
```

`$diagram->toSvg()` returns the SVG of the figure above, `$diagram->toMermaid()` its Mermaid source.

`title()`
: Sets an optional diagram title.

  | Argument | Type | Description |
  |---|---|---|
  | `$text` | `string` | Non-empty title. |

`section()`
: Starts a new lane. An empty title throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$title` | `string` | Section title. |

`event()`
: Adds an event to the current section; the date remains a display label. Called before any `section()`, the event joins an unnamed section, the form of a timeline without lanes.

  | Argument | Type | Description |
  |---|---|---|
  | `$label` | `string` | Event label. |
  | `$date` | `string` | Displayed date label. |

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Assembles the immutable `TimelineDiagram`. A timeline without events throws, and so does an empty section.

## Options

| Setting | Default | Effect |
|---|---|---|
| `title(string)` | none | centered heading above the lanes |
| `Theme::minNodeWidth` | `null` | floor for event cards, alongside `17 * spacingUnit` |
| `Theme::spacingUnit` | per preset | card width floor, lane spacing, padding |

- **Determinism**: sections and events are drawn in source order with equal spacing; the same model always yields the same SVG.
- **Line breaks and wrapping**: an event, a time period and a section title break at the exact `<br>` (as Mermaid's timeline does) or `"\n"`; events wrap at `24 * spacingUnit`. Each card is as wide and as tall as its own text needs.

`Layout\Timeline\TimelineLayoutEngine` stacks one horizontal lane per section, each along its own axis. A time period is one dot on the axis, in its section's color, with a stem to one card that holds the period's date and all its events, the cards above and below the axis in turn. Dates are rendered as labels only; there is no calendar scale, duration math, or range bars. A lane is as tall as its cards and its section title, and the canvas as large as its content and title: there is no minimum size.

## Themes

Timelines use `accentColors` per section, then lighter and darker versions of them past the last accent (see [Contrast](../theming.md#contrast)), coloring that lane's connector lines and axis dots; a timeline without sections gives each period a color of its own instead, as Mermaid does. The axis uses `mutedTextColor`, lanes and event cards use `nodeFillColor` (lanes at reduced opacity) with `nodeStrokeColor`, and section and event labels use `textColor`. The date chip text is `inkOn()` of the section color.

All presets apply (`Theme::default()`, `dark()`, `blueprint()`, `mono()`, `neutral()`); with `mono()` the sections differ in gray only. See [Theming](../theming.md).

<img src="../images/timeline-diagram-theme.svg" alt="The same timeline in the blueprint preset">

`Theme::blueprint()` on the same events. Section colours come from `accentColors`, which the preset supplies.

## Parse

Header keyword: `timeline`.

```php
$diagram = Diagram::fromMermaid($source);        // throws ParseException
$result  = Diagram::tryFromMermaid($source);      // non-throwing ParseResult
```

`toMermaid()` / `toMarkdown()` serialize a built model back, time period first, with the consecutive events of one period on one line. Full grammar and round-trip rules: [Mermaid support](../mermaid.md#timeline-subset).

## Debug

On a rejected source, inspect `ParseResult::getDiagnostic()` (a `ParserDiagnostic` with a message, a stable `code`, and a source span) or catch `ParseException` (`getLineNumber()`, `getSourceLine()`). Render a code frame with `ParserDiagnosticFormatter`:

```php
$result = Diagram::tryFromMermaid($source);
if ($result->isFailure()) {
    echo \Atelier\Diagram\Parser\Support\ParserDiagnosticFormatter::format($result->getDiagnostic());
}
```

See [parser diagnostics](../mermaid.md#debugging).
