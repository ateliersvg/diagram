---
order: 87
title: Gantt chart
description: Tasks on a time axis, in sections, placed from dates, durations and dependencies as Mermaid places them. Mermaid gantt syntax, PHP builder, layout, themes and errors.
---
# Gantt charts

A gantt chart lays tasks out on a time axis, one row each, grouped into sections: when each starts, how long it lasts, and what it waits for.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/gantt-chart-dark.svg">
<img src="../images/gantt-chart.svg" alt="A gantt chart of a release in three sections, Design, Build and Launch, with done, active and critical tasks, dependencies and a milestone">
</picture>
<figcaption>The example below: tasks placed from dates, durations and dependencies, with their tags.</figcaption>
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

Use a gantt chart to plan work over time: a release plan, project phases, a rollout. Tasks are placed in time as Mermaid places them, so the same source puts every bar at the same dates in both.

Use a [timeline](timeline-diagram.md) instead when the periods are labels rather than dates, and a [kanban board](kanban-diagram.md) when only the state of each task matters.

## Example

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

The same chart, built in PHP:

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

Render either one with `$diagram->toSvg()`, or `Diagram::fromMermaid($source)->toSvg()` for the Mermaid text. Both give the figure above.

## Mermaid syntax

Header: `gantt`. The statements after it read in any case (`dateFormat`, `DATEFORMAT`).

| Statement | Meaning |
|---|---|
| `title Release plan` | title |
| `dateFormat YYYY-MM-DD HH:mm` | how dates are written, with the dayjs tokens `YYYY`, `MM`, `M`, `DD`, `D`, `HH`, `H`, `mm`, `m`, `ss`, `s`, `SSS`; it applies to every task, wherever it stands |
| `axisFormat %b %d` | how the axis writes a date: `%Y %y %m %B %b %d %e %j %a %A %H %I %p %M %S %L %%`, each with an optional `-`, `_` or `0` |
| `tickInterval 1week` | one tick every interval: a count of `millisecond`, `second`, `minute`, `hour`, `day`, `week` or `month`, with no space |
| `todayMarker off` | read and left out of the output: no today line is ever drawn |
| `section Build` | starts a section; tasks before any section form an unnamed one |
| `API : crit, api, after proto, 3w` | a task: its label, a colon, then its tags, its id, its start and its end; only the end is required |

- Tags are `active`, `done`, `crit` and `milestone`.
- A start is a date or `after a b`: when the later of `a` and `b` ends. A task given its end only starts when the task before it ends.
- An end is a date, a duration (`ms`, `s`, `m`, `h`, `d`, `w`, `M`, `y`, such as `1.5h`) or `until a b`: when the earlier of `a` and `b` starts.
- A task without an id is known as `task1`, `task2` and so on, counting only the tasks without an id.
- Tasks are placed in passes, as Mermaid places them, so `after` may name a task further down.
- Without a `dateFormat` line a start is read as `YYYY-MM-DD` and an end cannot be a date, as in Mermaid.
- `<br>` is text in a gantt chart.

Rejected, because Mermaid would draw something else or nothing:

- `excludes`, `includes`, `weekend`, `weekday` and `inclusiveEndDates`: they move task dates, which this package does not do.
- The `vert` tag, which Mermaid draws as a vertical line across the chart.
- A date Mermaid reads only through its loose fallback (`2026-1-1` for `YYYY-MM-DD`), and a year before 0100.
- A duration that ends past the year 275760, the last date Mermaid can hold.
- A reference to an unknown task, and references that form a cycle.
- A label Mermaid reads as a comment (`%` first or second) and an HTML entity such as `#35;`.

In lenient mode, `click`, `topAxis` and a `todayMarker` other than `off` are dropped and listed in `ParseResult::getWarnings()`. See [lenient mode](../reference/mermaid.md#lenient-mode).

**Not supported.** Mermaid's documentation has 11 gantt examples: 4 read as written, 7 are rejected.

| Mermaid feature | Here | Write instead |
|---|---|---|
| `excludes weekends`, `weekday monday`, `includes`, `weekend friday`, `inclusiveEndDates` | rejected | dates that already skip the days off |
| the `vert` tag | rejected | a `milestone` task |
| a `dateFormat` without the year, the month and the day (`HH:mm`, `YYYY`) | rejected | a format that names all three |
| `dateFormat X` (Unix timestamps) | rejected | a date format |
| `click`, `topAxis`, `todayMarker` styles | dropped when lenient | leave them out |
| `displayMode: compact` in the frontmatter | ignored, with a warning | nothing: every task has its own row |

## Builder API

`Diagram::gantt()` returns a `GanttChartBuilder`. Its methods return the builder, except `diagram()` and `build()`.

`section()`
: Starts a section. The tasks added before any section form an unnamed one. A blank title throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$title` | `string` | Section title. |

`task()`
: Adds a task to the current section.

  | Argument | Type | Description |
  |---|---|---|
  | `$label` | `string` | Task label. |
  | `$start` | `GanttStart`, `DateTimeInterface`, `string` or `null` | A date, `'after a b'`, or null: when the task before ends. |
  | `$end` | `GanttEnd`, `GanttDuration`, `DateTimeInterface` or `string` | A date, a duration such as `'3d'`, or `'until a'`. |
  | `$id` | `?string` | The id other tasks refer to. |
  | `$tags` | `list<GanttTag>` | `Active`, `Done`, `Crit`, `Milestone`. |

  A string date is read in the chart's `dateFormat`, so call `dateFormat()` first. `GanttStart::after('a')`, `GanttEnd::until('a')` and `new GanttDuration(2, 'd')` build the same values as objects.

`dateFormat()`
: Sets how dates are written.

  | Argument | Type | Description |
  |---|---|---|
  | `$format` | `?string` | `YYYY-MM-DD` by default; it must name the year, the month and the day. Null writes no `dateFormat` line, and then no task may end on a date. |

`axisFormat()`
: Sets how the axis writes a date. Without it, a label says as much as its spacing needs: the date when labels are a day or more apart, otherwise the time, with the date on the first label of each day.

  | Argument | Type | Description |
  |---|---|---|
  | `$format` | `string` | d3-time-format directives, such as `'%b %d'`. |

`tickInterval()`
: Puts one tick every interval instead of about ten ticks in all.

  | Argument | Type | Description |
  |---|---|---|
  | `$interval` | `string` | A count and a unit, no space: `'1week'`, `'2day'`. |

`title()`
: Sets the title, drawn above the chart and written as a `title` statement.

  | Argument | Type | Description |
  |---|---|---|
  | `$title` | `string` | Title; a blank one throws. |

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Returns the immutable `GanttChart`. It throws for a chart without a task, a section without a task, an id used twice, a reference to no task, references that form a cycle, a task that ends before it starts or past the year 275760, and a task that ends on a date without a date format.

## Styling

No style statements: a gantt chart rejects `classDef`, `class` and `style`, in both modes. Use a [theme](../guides/theming.md), and the `done`, `active` and `crit` tags.

[Styling](../guides/styling.md) compares the style statements of every type.

## Layout and options

| Setting | Default | Effect |
|---|---|---|
| `title()` / `title` | none | title above the chart |
| `axisFormat()` / `axisFormat` | the date, or the time within a day | tick labels |
| `tickInterval()` / `tickInterval` | about ten ticks | tick spacing |
| `Theme::$spacingUnit` | per preset | row height, axis width (64 units, up to 96), margins |

How it is drawn (`Layout\Gantt\GanttLayoutEngine`):

- One row per task, in source order; each section is a tinted band named in a left column, with the axis below grid lines across the rows. No today line is drawn, so the same chart always gives the same SVG.
- Durations: `ms`, `s`, `m` and `h` add exact time; `d` and `w` add whole days; `M` and `y` add whole months or years. Dates are in UTC.
- Ticks fall where d3 puts about ten of them, weeks starting on Sunday. When labels would not clear each other only every second (third…) tick is labelled, the axis widening from 64 to at most 96 spacing units when fewer than five labels would be left. With an `axisFormat`, a tick whose label would repeat the one before keeps its grid line only. A task label sits inside its bar when it fits, to the right otherwise; a milestone's label is always to its right.

## Themes

| Theme field | Used for |
|---|---|
| `accentColors` | one per section, for its band and its bars, then lighter and darker versions of them past the last accent |
| `nodeFillColor` | the fill of an `active` bar, outlined in the section colour |
| `textColor` | section names, labels outside a bar, the ring around a `crit` bar |
| `mutedTextColor` | the axis, tick labels and grid lines |
| `backgroundColor` | the canvas, and the plot that covers a `backgroundPattern` |
| `fontFamily`, `fontSize`, `spacingUnit`, `strokeWidth` | text, rows and lines |

A label inside a bar is written in `inkOn()` of the bar. A `done` bar is its section colour faded, with a dashed edge; every other band is a little stronger, so neighbouring sections stay apart when two accents look alike.

`Theme::neutral()` on the example: earth-coloured bands and bars on warm paper.

<img src="../images/gallery/gantt-chart-neutral.svg" alt="The release plan in the neutral preset: rust, slate and green sections on a beige canvas">

See [Theming](../guides/theming.md).

## Round-trip

`$diagram->toMermaid()` on the example writes it back unchanged:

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

- The title, `dateFormat`, `axisFormat` and `tickInterval` come first, then each section and its tasks.
- A task is written `Label : tags, id, start, end`, leaving out the tags, id and start it does not have. A task with an id that starts when the task before ends is written `after` that task.
- Keywords are written in lower case.
- `todayMarker off`, and what lenient mode drops, are lost.
- `toMermaid()` rejects a label holding a colon or an entity, or one that starts as a gantt statement or a comment.

## Errors

| You write | Message | Write instead |
|---|---|---|
| `excludes weekends` | `Unsupported gantt chart syntax: excludes, includes, weekend, weekday and inclusiveEndDates move task dates and are not supported` | dates that skip the days off |
| `dateFormat HH:mm` | `Gantt date format "HH:mm" must name the year, the month and the day, each once` | `dateFormat YYYY-MM-DD HH:mm` |
| `A : 2026-01-01, 2026-01-05` with no `dateFormat` | `Gantt task end "2026-01-05" is a date, which Mermaid reads only after a dateFormat line; without one it gives the task no length` | add `dateFormat YYYY-MM-DD`, or end on a duration: `4d` |
| `B : after A, 3d` where `A` is a label | `Gantt task "B" refers to unknown task "A"` | give the task an id: `A : a, 2026-01-01, 3d`, then `after a` |
| `tickInterval 1 week` | `Gantt tick interval "1 week" must be a positive count of millisecond, second, minute, hour, day, week or month, as in "1week"` | `tickInterval 1week` |

The table quotes the diagnostic's message; `ParseException::getMessage()` adds the place, as in ` at line 3: "excludes weekends"`. Every message carries a code, such as `parser.semantic_error`. See [parser diagnostics](../reference/mermaid.md#diagnostics).

[Troubleshooting](../guides/troubleshooting.md) lists the common errors of every type, and their fixes.

## Model

`Atelier\Diagram\Gantt\`; the model classes are `final readonly`:

- `GanttChart`: `sections`, `title`, `dateFormat` (`GanttDateFormat`), `axisFormat` (`GanttAxisFormat`), `tickInterval` (`GanttTickInterval`); `tasks()` lists every task.
- `GanttSection`: `title` (empty for the tasks before any section), `tasks`.
- `GanttTask`: `label`, `start` (`GanttStart`), `end` (`GanttEnd`), `id`, `tags` (`GanttTag`).
- `GanttStart`: a date, or the ids it comes `after`; `GanttStart::previous()` is the end of the task before. `GanttEnd`: a date, a `GanttDuration` (`value`, `unit`), or the ids it lasts `until`.
- `GanttSchedule` places the tasks in time as Mermaid does; a task it cannot place throws `GanttTaskException`.
