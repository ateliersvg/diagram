---
order: 61
title: Renderers
description: 'The two outputs: SVG from a laid-out scene, and canonical Mermaid from a model. Post-processing with atelier/svg, and the pieces below the facade.'
---
# Renderers

Two renderers, one per output. `Renderer\Svg\SvgRenderer` draws the SVG from the `Scene` a layout engine produced. `Renderer\Markdown\MarkdownRenderer` writes canonical Mermaid from the model. The `Diagram` facade fronts both.

- [Save to a file](#save-to-a-file)
- [SVG](#svg)
- [Mermaid and Markdown](#mermaid-and-markdown)
- [Below the facade](#below-the-facade)

## Save to a file

`save()` uses the last extension, ignoring case. Each call returns the original diagram.

```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Theme\Theme;

$diagram = Diagram::fromMermaid("flowchart LR\n    Cart --> Payment");

$diagram
    ->save('checkout.svg', Theme::dark())
    ->save('checkout.mmd')
    ->save('checkout.md');
```

| Extension | File contents |
|---|---|
| `.svg` | SVG markup from `toSvg()` |
| `.mmd` | Canonical Mermaid source from `toMermaid()` |
| `.md` | A fenced Mermaid block from `toMarkdown()` |

A theme argument applies to that file alone. Mermaid and Markdown include the theme
setting only for the `default`, `dark` and `neutral` presets that Mermaid recognises.

A missing or unsupported extension raises `Exception\InvalidArgumentException`.
The same exception is thrown for a text export of a Venn diagram. Rendering happens
before the file is opened, so a failed conversion leaves existing content intact.
A successful save replaces the file contents. A failed write raises `Exception\RuntimeException`.

## SVG

```php
use Atelier\Diagram\Diagram;

$diagram = Diagram::fromMermaid($source);

$svg = $diagram->toSvg();              // a string
$diagram->save('diagram.svg');         // the same, written to a file
$document = $diagram->toSvgDocument(); // an Atelier\Svg\Document
```

All three take an optional `Theme` (see [Theming](../guides/theming.md)).

What the SVG holds:

- One element per scene item: `rect`, `circle`, `line`, `path`, `text` and `g`, with coordinates rounded to two decimals. Arrowheads are filled paths, not `<marker>` elements, so any SVG reader draws them.
- Colours as plain attributes, never CSS. A background pattern or a pie hatch is a `<pattern>` in `<defs>`.
- On the root: `class="atelier-diagram"` and `data-renderer="atelier/diagram"`, for your CSS and scripts.
- With a title or a description: `role="img"`, `<title>` and `<desc>`. See [Accessibility](../guides/accessibility.md).

### Post-processing with atelier/svg

`toSvgDocument()` returns an `Atelier\Svg\Document`, the entry point to the `atelier/svg` toolbox: optimizer, sanitizer, validator.

```php
use Atelier\Diagram\Diagram;
use Atelier\Svg\Dumper\CompactXmlDumper;
use Atelier\Svg\Optimizer\Optimizer;
use Atelier\Svg\Optimizer\OptimizerPresets;

$document = Diagram::fromMermaid($source)->toSvgDocument();

(new Optimizer(OptimizerPresets::web()))->optimize($document);

$svg = (new CompactXmlDumper())->dump($document);
```

## Mermaid and Markdown

```php
use Atelier\Diagram\Diagram;

$diagram = Diagram::fromMermaid($source);

$mermaid = $diagram->toMermaid();    // canonical Mermaid
$markdown = $diagram->toMarkdown();  // the same in a ```mermaid fence
```

`MarkdownRenderer` renders a model, not a scene: `(new MarkdownRenderer())->renderMermaid($model)`, or `render($model)` for the fenced form. The facade's `toMermaid()` adds what the `Diagram` carries besides the model: the theme, `accTitle` and `accDescr`.

The output is canonical: the header first, one statement per line indented with four spaces (two per level in a mindmap), statements in a fixed order, no trailing spaces. Equivalent spellings come out the same, and writing, reading and writing again gives the same text. See [round-trip guarantees](mermaid.md#round-trip-guarantees) for what is normalised and what is lost.

A model built in PHP can hold what Mermaid cannot write: a state id with a space, a git graph whose first branch is not the initial one, a commit id with a quote, a label with Mermaid's control characters. `toMermaid()` then throws an `Exception\InvalidArgumentException` naming the element. Venn diagrams have no Mermaid form: `toMermaid()`, `toMarkdown()` and `MarkdownRenderer` throw for them.

## Below the facade

A layout engine produces a `Scene`; any `Renderer\RendererInterface` consumes it:

```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Layout\State\StateLayoutEngine;
use Atelier\Diagram\Renderer\Svg\SvgRenderer;
use Atelier\Diagram\State\StateDiagram;
use Atelier\Diagram\Theme\Theme;

$model = Diagram::fromMermaid("stateDiagram-v2\n    [*] --> Idle\n")->getModel();
assert($model instanceof StateDiagram);

$scene = (new StateLayoutEngine())->layout($model, Theme::default());
$svg = (new SvgRenderer())->render($scene);
```

Each type has its own engine, listed in [API](api.md#types-builders-models-layouts). The scene holds positioned shapes, text and paths, with plain colour strings and no SVG types, so another renderer can draw it without touching the layouts.
