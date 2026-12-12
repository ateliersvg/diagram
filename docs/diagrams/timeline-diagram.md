---
order: 80
title: Timeline
description: Events by period, in sections, drawn as one lane per section. Mermaid timeline syntax, PHP builder, layout, themes and errors.
---
# Timeline diagrams

A timeline is a list of time periods, each with one or more events, grouped into sections and drawn as one lane per section.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/timeline-diagram-dark.svg">
<img src="../images/timeline-diagram.svg" alt="A product launch timeline in two sections, Discovery and Build, with one period holding two events">
</picture>
<figcaption>The example below: sections, periods, and a period with two events.</figcaption>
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

Use a timeline to tell what happened, or will happen, period by period: a product plan, a release history, an incident review. Periods are labels, written as you want them read; they are not placed on a calendar.

Use a [gantt chart](gantt-chart.md) instead when tasks have dates and durations, and a [journey](journey-diagram.md) when each step is scored.

## Example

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

The same timeline, built in PHP:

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

Render either one with `$diagram->toSvg()`, or `Diagram::fromMermaid($source)->toSvg()` for the Mermaid text. Both give the figure above.

## Mermaid syntax

Header: `timeline`, alone on its line.

| Statement | Meaning |
|---|---|
| `title Product launch` | title |
| `section Discovery` | starts a section, drawn as a lane; sections are optional |
| `2026-01 : Research complete` | a time period, then its event |
| `2026-02 : Prototype review : Pricing set` | several events for one period |
| `: Docs published` | one more event for the period above |

- A colon followed by a space separates a period from its events. A period holds no colon and no `#`; an event may hold a colon that no space follows: `Morning : Standup at 10:30`.
- A timeline without `section` lines is one lane.
- The exact `<br>` breaks a section title, a period or an event, as in Mermaid's timeline; `<br/>` and other spellings stay text.
- Versions up to 0.8 read each line the other way round, `Label : date`. Swap the two sides of each line when you upgrade.

Style statements are rejected in both modes: lenient mode drops nothing in a timeline.

**Not supported.** Mermaid's documentation has 14 timeline examples: 13 read as written, 1 is rejected.

| Mermaid feature | Here | Write instead |
|---|---|---|
| `timeline TD`, `timeline LR` (a direction after the header) | rejected | `timeline`: lanes always run left to right |
| `timeline: disableMulticolor`, `themeVariables`, `logLevel` in the frontmatter or an init directive | ignored, with a warning | a [theme](../guides/theming.md) |
| `theme: base` or `forest` | ignored, with a warning | a preset, or a theme of your own |

## Builder API

`Diagram::timeline()` returns a `TimelineDiagramBuilder`. Its methods return the builder, except `diagram()` and `build()`.

`event()`
: Adds an event to the current section. Called before any `section()`, it joins an unnamed section: a timeline without lanes. Consecutive events of one period share its card.

  | Argument | Type | Description |
  |---|---|---|
  | `$label` | `string` | The event. |
  | `$date` | `string` | The time period, a label written as given. |

`section()`
: Starts a section. A blank title throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$title` | `string` | Section title. |

`title()`
: Sets the title, drawn above the lanes and written as a `title` statement.

  | Argument | Type | Description |
  |---|---|---|
  | `$text` | `string` | Title; a blank one throws. |

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Returns the immutable `TimelineDiagram`. A timeline without an event throws, and so does a section without one.

## Styling

No style statements: a timeline rejects `classDef`, `class` and `style`, in both modes. Use a [theme](../guides/theming.md).

[Styling](../guides/styling.md) compares the style statements of every type.

## Layout and options

| Setting | Default | Effect |
|---|---|---|
| `title()` / `title` | none | title above the lanes; a long one widens the canvas |
| `Theme::$minNodeWidth` | none | the smallest card, with `17 * spacingUnit` |
| `Theme::$spacingUnit` | per preset | card width, lane spacing, padding |

How it is drawn (`Layout\Timeline\TimelineLayoutEngine`):

- One lane per section, each along its own axis, in source order. A period is one dot on the axis, with a stem to one card that holds the period and all its events; cards go above and below the axis in turn.
- Periods are labels: there is no calendar scale, no duration and no range bar. Each card follows the one before it, `4 * spacingUnit` apart, so periods of two lanes do not line up.
- Events wrap at `24 * spacingUnit`, and each card is as wide as its text needs, at least `17 * spacingUnit`. A lane is as tall as its cards and its section title; there is no minimum canvas.

## Themes

| Theme field | Used for |
|---|---|
| `accentColors` | one per section: its stems, the ring of its dots and the chip that holds the period; then lighter and darker versions past the last accent. Without sections, each period takes a colour of its own, as in Mermaid |
| `nodeFillColor`, `nodeStrokeColor` | cards; the lane behind them, in `nodeFillColor` at low opacity |
| `textColor` | section titles and events |
| `mutedTextColor` | the axis |
| `backgroundColor` | the inside of the dots |
| `fontFamily`, `fontSize`, `spacingUnit`, `strokeWidth` | text, gaps and lines |

The period in its chip is written in `inkOn()` of the section colour.

`Theme::blueprint()` on the example: a navy grid, a monospace font, and the preset's cyan and pink accents for the two sections.

<img src="../images/gallery/timeline-diagram-blueprint.svg" alt="The product launch timeline in the blueprint preset: cyan and pink period chips on a navy grid">

See [Theming](../guides/theming.md).

## Round-trip

`$diagram->toMermaid()` on the example writes it back unchanged:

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

- The period comes first; consecutive events of one period go on one line, so a continuation line `: event` is joined to the line above.
- Events are indented under their section.
- A `<br>` is written back as `<br>`, the one spelling Mermaid's timeline breaks at.
- `toMermaid()` rejects a period holding a colon or a `#`.

## Errors

| You write | Message | Write instead |
|---|---|---|
| `timeline TD` | `Expected "timeline" header` | `timeline` |
| `10:30 : Standup` | `Unsupported timeline diagram syntax` | a period without a colon: `10h30 : Standup` |
| `2020` alone on a line | `Unsupported timeline diagram syntax` | `2020 : Event` |
| `section Empty` followed by another `section` | `Timeline section "Empty" must contain at least one event` | an event under each section |

The table quotes the diagnostic's message; `ParseException::getMessage()` adds the place, as in ` at line 2: "10:30 : Standup"`. Every message carries a code, such as `parser.unsupported_syntax`. See [parser diagnostics](../reference/mermaid.md#diagnostics).

[Troubleshooting](../guides/troubleshooting.md) lists the common errors of every type, and their fixes.

## Model

`Atelier\Diagram\Timeline\`, all `final readonly`:

- `TimelineDiagram`: `sections` (at least one), `title`.
- `TimelineSection`: `title` (empty for a timeline without sections), `events` (at least one).
- `TimelineEvent`: `label`, `date` (the period, a free label).
