---
order: 90
title: Journey
description: A user's tasks in sections, each scored from 1 to 5. Mermaid journey syntax, PHP builder, layout, themes and errors.
---
# Journey diagrams

A journey diagram lists the tasks of a user experience in sections, each task scored from 1 to 5 and done by one or more actors.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/journey-diagram-dark.svg">
<img src="../images/journey-diagram.svg" alt="A checkout user journey in two sections, Browse and Payment, with four tasks scored from 3 to 5 and a face under each">
</picture>
<figcaption>The example below: sections, scored tasks and their actors.</figcaption>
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

Use a journey to show how each step of a flow feels: a checkout, an onboarding, a support case. The score is drawn on a badge and as a face under each card, so the faces trace the mood of the journey. There is no axis and no scale.

Use a [timeline](timeline-diagram.md) instead to order events without scoring them, and a [flowchart](flowchart.md) when the flow branches.

## Example

<!-- example: ../examples/journey-diagram.mmd -->
```mermaid
journey
    title Checkout experience
    section Browse
        Open product page: 5: Customer
        Add to cart: 4: Customer
    section Payment
        Enter card: 3: Customer, PSP
        Confirm order: 5: Customer
```

The same journey, built in PHP:

<!-- example: ../examples/journey-diagram.php -->
```php
use Atelier\Diagram\Diagram;

$diagram = Diagram::journey()
    ->title('Checkout experience')
    ->section('Browse')
    ->task('Open product page', 5, ['Customer'])
    ->task('Add to cart', 4, ['Customer'])
    ->section('Payment')
    ->task('Enter card', 3, ['Customer', 'PSP'])
    ->task('Confirm order', 5, ['Customer'])
    ->diagram();
```

Render either one with `$diagram->toSvg()`, or `Diagram::fromMermaid($source)->toSvg()` for the Mermaid text. Both give the figure above.

## Mermaid syntax

Header: `journey`.

| Statement | Meaning |
|---|---|
| `title Checkout experience` | title |
| `section Browse` | starts a section |
| `Open product page: 5: Customer` | a task: its text, its score, its actor |
| `Enter card: 3: Customer, PSP` | a task with several actors, separated by commas |

- A score is a whole number from 1 to 5.
- A task belongs to a section and has at least one actor.
- `<br>` is text in a journey, as Mermaid's journey draws the tag.

Style statements are rejected in both modes: lenient mode drops nothing in a journey.

**Not supported.** Mermaid's documentation has 1 journey example, and it reads as written. What Mermaid reads and this package does not:

| Mermaid feature | Here | Write instead |
|---|---|---|
| a score outside 1 to 5, or not a whole number | rejected | a score from 1 to 5 |
| a task before the first `section` | rejected | a `section` line first |
| a task without an actor | rejected | `Task: 3: Me` |

## Builder API

`Diagram::journey()` returns a `JourneyDiagramBuilder`. Its methods return the builder, except `diagram()` and `build()`.

`task()`
: Adds a task to the current section. Called before `section()`, it throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$text` | `string` | The task. |
  | `$score` | `int` | From `1` to `5`. |
  | `$actors` | `non-empty-list<string>` | Who does it. |

`section()`
: Starts a section. A blank title throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$title` | `string` | Section title. |

`title()`
: Sets the title, drawn above the cards and written as a `title` statement.

  | Argument | Type | Description |
  |---|---|---|
  | `$text` | `string` | Title; a blank one throws. |

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Returns the immutable `JourneyDiagram`. A journey without a section throws, and so does a section without a task.

## Styling

No style statements: a journey rejects `classDef`, `class` and `style`, in both modes. Use a [theme](../guides/theming.md).

[Styling](../guides/styling.md) compares the style statements of every type.

## Layout and options

| Setting | Default | Effect |
|---|---|---|
| `title()` / `title` | none | title above the cards; a long one widens the canvas |
| `Theme::$spacingUnit` | per preset | card size, gaps, face size |

How it is drawn (`Layout\Journey\JourneyLayoutEngine`):

- One row of equal cards, in source order, under a header per section that spans its tasks.
- A card holds the wrapped task text, the score on a badge and the actors joined with `+`; every card is as tall as the fullest one.
- Under each card a dashed line holds a face as high as the score: smiling above 3, neutral at 3, sad below.

## Themes

| Theme field | Used for |
|---|---|
| `accentColors` | one per section: its header, and the edge, wash and score badge of its cards; then lighter and darker versions past the last accent |
| `textColor` | task text, and the eyes and mouth of the faces |
| `mutedTextColor` | actors, and the dashed line under each card |
| `nodeFillColor`, `nodeStrokeColor` | the faces |
| `backgroundColor` | the canvas, under the card wash |
| `fontFamily`, `fontSize`, `spacingUnit`, `strokeWidth` | text, gaps and lines |

Section titles and scores are written in `inkOn()` of the section colour.

`Theme::neutral()` on the example: a rust and a slate section on warm paper.

<img src="../images/gallery/journey-diagram-neutral.svg" alt="The checkout journey in the neutral preset: a rust Browse section and a slate Payment section on a beige canvas">

See [Theming](../guides/theming.md).

## Round-trip

`$diagram->toMermaid()` on the example writes it back unchanged:

```mermaid
journey
    title Checkout experience
    section Browse
        Open product page: 5: Customer
        Add to cart: 4: Customer
    section Payment
        Enter card: 3: Customer, PSP
        Confirm order: 5: Customer
```

- Tasks are indented under their section, written `Text: score: actors`, actors separated by `, `.
- Two sections with the same title stay two sections.
- Nothing the grammar reads is lost.

## Errors

| You write | Message | Write instead |
|---|---|---|
| `Task: 6: Me` | `Journey task score must be between 1 and 5, got 6` | a score from 1 to 5 |
| `Task: 3.5: Me` | `Unsupported journey diagram syntax` | a whole number: `Task: 3: Me` |
| `Task: 3` | `Unsupported journey diagram syntax` | an actor: `Task: 3: Me` |
| `Task: 3: Me` before any `section` | `Journey task must belong to a section` | a `section` line first |

The table quotes the diagnostic's message; `ParseException::getMessage()` adds the place, as in ` at line 3: "Task: 6: Me"`. Every message carries a code, such as `parser.semantic_error`. See [parser diagnostics](../reference/mermaid.md#diagnostics).

[Troubleshooting](../guides/troubleshooting.md) lists the common errors of every type, and their fixes.

## Model

`Atelier\Diagram\Journey\`, all `final readonly`:

- `JourneyDiagram`: `sections` (at least one), `title`.
- `JourneySection`: `title`, `tasks` (at least one).
- `JourneyTask`: `text`, `score` (1 to 5), `actors` (at least one `JourneyActor`).
- `JourneyActor`: `name`.
