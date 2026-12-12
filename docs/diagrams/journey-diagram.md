---
order: 90
title: Journey
---
# Journey Diagrams

A journey diagram models a user experience as ordered tasks grouped into sections, each task scored 1 to 5 and attributed to one or more actors.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/journey-diagram-dark.svg">
<img src="../images/journey-diagram.svg" alt="A checkout user journey in two sections, Browse and Payment, with four tasks scored from 3 to 5 and a face under each">
</picture>
<figcaption>The example below: sections, scored tasks and their actors.</figcaption>
</figure>

- [Overview](#overview)
- [Format](#format)
- [Builder API](#builder-api)
- [Options](#options)
- [Themes](#themes)
- [Parse](#parse)
- [Debug](#debug)

## Overview

The model lives in `Atelier\Diagram\Journey\`: `JourneyDiagram` (sections plus an optional `Title`), `JourneySection` (a title and a non-empty list of tasks), `JourneyTask` (`text`, integer `score`, non-empty list of actors), and `JourneyActor` (a name). All model classes are immutable.

Reach for it to trace how a user moves through a flow and how each step feels: a checkout, an onboarding, a support case. It is a diagram type, not a chart type. The score renders as a badge on the card and, as in Mermaid, as a face below it, as high as the score, so the faces trace how the journey feels; there are no axes or scales. Use a [timeline](timeline-diagram.md) instead when you are ordering events over time rather than scoring experience steps.

## Format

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

Scores are integers from 1 to 5. A task must belong to a section and must declare at least one actor; multiple actors are comma-separated. Unsupported journey syntax is rejected, never skipped. Full grammar: [Mermaid support](../mermaid.md#journey-diagram-subset).

## Builder API

`JourneyDiagramBuilder` (or `Diagram::journey()`, which returns it) is the one way to build the model:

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

`$diagram->toSvg()` returns the SVG of the figure above, `$diagram->toMermaid()` its Mermaid source.

`title()`
: Sets the diagram title.

  | Argument | Type | Description |
  |---|---|---|
  | `$text` | `string` | Non-empty title. |

`section()`
: Starts a new section. An empty title throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$title` | `string` | Section title. |

`task()`
: Appends a task to the current section. Calling it before `section()` throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$text` | `string` | Task label. |
  | `$score` | `int` | Experience score from `1` to `5`. |
  | `$actors` | `non-empty-list<string>` | Actors involved in the task. |

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Assembles the immutable `JourneyDiagram`. A diagram without sections or a section without tasks throws.

## Options

| Setting | Default | Effect |
|---|---|---|
| `title(string)` | none | heading above the tasks |
| `Theme::accentColors` | per preset | one per section: its header, and the edge, wash and badge of its task cards |

- **Determinism**: layout is source-order based; the tasks of every section run left to right on one row, so the same model always yields the same SVG.

`Layout\Journey\JourneyLayoutEngine` lays the tasks out as Mermaid does: one row of equal cards under a header per section that spans its tasks, each card carrying wrapped task text, a score badge and its actors joined with `+`, all as tall as the fullest card. Below each card, a dashed line holds a face as high as the score: smiling above 3, neutral at 3, sad below.

## Themes

Each section takes the next of `accentColors`: its header is filled with it, its title in `inkOn()` of it, and its task cards are edged in it, washed with it over `backgroundColor`, and carry a badge in it with the score in `inkOn()`. Task text uses `textColor`, actors `mutedTextColor`; faces are filled with `nodeFillColor`, outlined in `nodeStrokeColor`, their eyes and mouth in `textColor`, on dashed lines in `mutedTextColor`. Text uses the `fontFamily` / `fontSize` pair.

All presets apply (`Theme::default()`, `dark()`, `blueprint()`, `mono()`, `neutral()`). See [Theming](../theming.md).

<img src="../images/journey-diagram-theme.svg" alt="The same journey in the neutral preset">

`Theme::neutral()` on the same journey.

## Parse

Header keyword: `journey`.

```php
$diagram = Diagram::fromMermaid($source);        // throws ParseException
$result  = Diagram::tryFromMermaid($source);      // non-throwing ParseResult
```

Full grammar and round-trip rules: [Mermaid support](../mermaid.md#journey-diagram-subset).

## Debug

On a rejected source, inspect `ParseResult::getDiagnostic()` (a `ParserDiagnostic` with a message, a stable `code`, and a source span) or catch `ParseException` (`getLineNumber()`, `getSourceLine()`). Render a code frame with `ParserDiagnosticFormatter`:

```php
$result = Diagram::tryFromMermaid($source);
if ($result->isFailure()) {
    echo \Atelier\Diagram\Parser\Support\ParserDiagnosticFormatter::format($result->getDiagnostic());
}
```

See [parser diagnostics](../mermaid.md#debugging).
