---
order: 87
title: Gantt chart
---
# Gantt Charts

A gantt chart lays tasks out on a time axis, one row each, grouped into sections: when each starts, how long it lasts, and what it waits for.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/gantt-chart-dark.svg">
<img src="../images/gantt-chart.svg" alt="A gantt chart of a release in three sections, Design, Build and Launch, with done, active and critical tasks, dependencies and a milestone">
</picture>
<figcaption>The example below: tasks placed from dates, durations and dependencies, with their tags.</figcaption>
</figure>

- [Overview](#overview)
- [Format](#format)
- [Builder API](#builder-api)
- [Options](#options)
- [Themes](#themes)
- [Parse](#parse)
- [Debug](#debug)

## Overview

The model lives in `Atelier\Diagram\Gantt\`: `GanttChart` (sections, and an optional `Title`, `GanttDateFormat`, `GanttAxisFormat` and `GanttTickInterval`), `GanttSection` (a title, empty for the tasks written before any section, and its tasks) and `GanttTask` (`label`, a `GanttStart`, a `GanttEnd`, an optional `id`, and `GanttTag`s). A start is a date, `after` other tasks, or the end of the task before; an end is a date, a `GanttDuration`, or `until` other tasks. All model classes are immutable.

Reach for it to plan work over time: release plans, project phases, rollouts. `GanttSchedule` places each task as Mermaid does, so a chart drawn here and the same source drawn by Mermaid put every bar at the same dates.

## Format

<!-- example: ../examples/gantt-chart.mmd -->
```mermaid
gantt
    title Release plan
    dateFormat YYYY-MM-DD
    axisFormat %b %d
    section Design
    Research : done, research, 2026-01-05, 10d
    Prototype : active, proto, after research, 2w
    section Build
    API : crit, api, after proto, 3w
    Client : client, after proto, 25d
    Docs : 8d
    section Launch
    Beta : beta, after api client, 1w
    Release : milestone, after beta, 0d
```

This is the Mermaid `gantt` grammar. A task is a label, a colon, its tags, then one, two or three items: its end; its start and its end; or its id, its start and its end. A task written with its end only starts when the task before it ends. `after a b` starts when the latest of `a` and `b` ends; `until a` ends when `a` starts. A task without an id can still be referred to as Mermaid names it: `task1`, `task2`, counting only the tasks without an id. Mermaid has no default `dateFormat`: without one it reads a start as `YYYY-MM-DD` and no end date at all, so a source that ends a task on a date needs the line. Full grammar: [Mermaid support](../mermaid.md#gantt-chart-subset).

## Builder API

`GanttChartBuilder` (or `Diagram::gantt()`, which returns it) is the one way to build the model:

<!-- example: ../examples/gantt-chart.php -->
```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Gantt\GanttTag;

$diagram = Diagram::gantt()
    ->title('Release plan')
    ->dateFormat('YYYY-MM-DD')
    ->axisFormat('%b %d')
    ->section('Design')
    ->task('Research', '2026-01-05', '10d', id: 'research', tags: [GanttTag::Done])
    ->task('Prototype', 'after research', '2w', id: 'proto', tags: [GanttTag::Active])
    ->section('Build')
    ->task('API', 'after proto', '3w', id: 'api', tags: [GanttTag::Crit])
    ->task('Client', 'after proto', '25d', id: 'client')
    ->task('Docs', null, '8d')
    ->section('Launch')
    ->task('Beta', 'after api client', '1w', id: 'beta')
    ->task('Release', 'after beta', '0d', tags: [GanttTag::Milestone])
    ->diagram();
```

`$diagram->toSvg()` returns the SVG of the figure above, `$diagram->toMermaid()` its Mermaid source.

`title()`
: Sets an optional title.

  | Argument | Type | Description |
  |---|---|---|
  | `$title` | `string` | Non-empty title. |

`dateFormat()`
: Sets how dates are written, with the dayjs tokens `YYYY`, `MM`, `M`, `DD`, `D`, `HH`, `H`, `mm`, `m`, `ss`, `s` and `SSS`. Dates given as strings to `task()` are read in this format, so set it first.

  | Argument | Type | Description |
  |---|---|---|
  | `$format` | `?string` | `YYYY-MM-DD` by default; names the year, the month and the day. Null writes no `dateFormat` line, and then no task may end on a date. |

`axisFormat()`
: Sets how the axis writes a date, in d3-time-format directives.

  | Argument | Type | Description |
  |---|---|---|
  | `$format` | `string` | Without one, each label says as much as its spacing needs: the date when labels are a day or more apart, otherwise the time, with the date on the first label of each day, and the seconds when they are less than a minute apart. |

`tickInterval()`
: Puts one axis tick every interval instead of about ten.

  | Argument | Type | Description |
  |---|---|---|
  | `$interval` | `string` | A count and a unit: `1week`, `2day`, `3month`. |

`section()`
: Starts a section; the tasks added before any section form an unnamed one.

  | Argument | Type | Description |
  |---|---|---|
  | `$title` | `string` | Section title. |

`task()`
: Adds a task to the current section.

  | Argument | Type | Description |
  |---|---|---|
  | `$label` | `string` | Task label. |
  | `$start` | `GanttStart\|DateTimeInterface\|string\|null` | A date, `after a b`, or null for the end of the task before. |
  | `$end` | `GanttEnd\|GanttDuration\|DateTimeInterface\|string` | A date, a duration such as `3d`, or `until a`. |
  | `$id` | `?string` | Id other tasks refer to. |
  | `$tags` | `list<GanttTag>` | `Active`, `Done`, `Crit`, `Milestone`. |

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Assembles the immutable `GanttChart`. It throws when a section has no task, an id is used twice, a reference names no task, the references form a cycle, a task ends before it starts or past the year 275760, or a task ends on a date without a date format.

## Options

| Setting | Default | Effect |
|---|---|---|
| `title(string)` | none | centered heading above the chart |
| `axisFormat(string)` | the date, the time within a day | tick labels |
| `tickInterval(string)` | about ten ticks | tick spacing |
| `Theme::spacingUnit` | per preset | row height, axis width (64 units, up to 96), margins |

- **Durations**: `ms`, `s`, `m` and `h` add exact time; `d` and `w` add whole days, rounding as dayjs does; `M` and `y` add whole months or years and keep the day of the month when the target month has it. Dates are in UTC.
- **Ticks**: without `tickInterval`, the ticks fall where d3 puts about ten of them; weeks start on Sunday. An interval that would draw more than 10,000 ticks gives way to the default ones, as in Mermaid. Only every second (third…) tick is labelled when the labels would not clear each other, and every tick keeps its grid line. The axis is 64 spacing units wide, and widens, up to 96, only when that would leave fewer than five labels. A label that would repeat the one before it is not written.
- **Labels**: a label sits inside its bar when it fits, to the right of it otherwise; a milestone's label is always to its right.

`Layout\Gantt\GanttLayoutEngine` draws one row per task in source order, each section as a tinted band named in a left column, and the axis below grid lines across the rows. No today line is drawn, so the same chart always gives the same SVG.

## Themes

Each section takes the next of `accentColors`, for its band and its bars; every other band is a little stronger. A `done` task is its section color faded into the band, with a dashed edge, an `active` one is filled with `nodeFillColor` and outlined in its section color, and a `crit` one is ringed in `textColor`, a gap away from the bar, so each reads without color. On a theme with a `backgroundPattern`, the plot covers the pattern. Labels inside a bar are written in `inkOn()` of the bar, the others and the section names in `textColor`, and the axis in `mutedTextColor`.

All presets apply (`Theme::default()`, `dark()`, `blueprint()`, `mono()`, `neutral()`). See [Theming](../theming.md).

<img src="../images/gantt-chart-theme.svg" alt="The same gantt chart in the neutral preset">

`Theme::neutral()` on the same tasks.

## Parse

Header keyword: `gantt`.

```php
$diagram = Diagram::fromMermaid($source);        // throws ParseException
$result  = Diagram::tryFromMermaid($source);      // non-throwing ParseResult
```

`toMermaid()` / `toMarkdown()` serialize a built model back: the title, the formats, then each section and its tasks, each in the shortest of Mermaid's three forms that keeps it. Full grammar and round-trip rules: [Mermaid support](../mermaid.md#gantt-chart-subset).

## Debug

On a rejected source, inspect `ParseResult::getDiagnostic()` (a `ParserDiagnostic` with a message, a stable `code`, and a source span) or catch `ParseException` (`getLineNumber()`, `getSourceLine()`). A task that cannot be placed in time is reported at its own line. Render a code frame with `ParserDiagnosticFormatter`:

```php
$result = Diagram::tryFromMermaid($source);
if ($result->isFailure()) {
    echo \Atelier\Diagram\Parser\Support\ParserDiagnosticFormatter::format($result->getDiagnostic());
}
```

See [parser diagnostics](../mermaid.md#debugging).
