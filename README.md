<h1 align="center">
  <img src=".github/atelier-diagram.svg"
       alt="Atelier Diagram">
</h1>

<p align="center">Seventeen diagram families, from PHP or from Mermaid, rendered to SVG without a browser.</p>

<p align="center">
  <img alt="PHP Version" src="https://img.shields.io/badge/PHP-8.3%2B-7e73ee?labelColor=14141c">
  <img alt="Version" src="https://img.shields.io/packagist/v/atelier/diagram?label=Version&labelColor=14141c&color=7e73ee">
  <img alt="Tests" src="https://img.shields.io/github/actions/workflow/status/ateliersvg/diagram/CI.yml?branch=main&label=Tests&labelColor=14141c&color=7e73ee">
  <img alt="PHPUnit" src="https://img.shields.io/badge/PHPUnit-12%20%7C%2013-7e73ee?labelColor=14141c">
  <img alt="PHPStan" src="https://img.shields.io/badge/PHPStan-max-7e73ee?labelColor=14141c">
  <img alt="License" src="https://img.shields.io/github/license/ateliersvg/diagram?label=License&labelColor=14141c&color=7e73ee">
</p>

Build a typed model with a fluent builder, or parse a documented Mermaid subset, then render
deterministic SVG. No headless browser, no JavaScript runtime, no external binary.

```php
echo Diagram::fromMermaid($source)->toSvg();
```

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/images/readme/quick-start-dark.svg">
    <img src="docs/images/readme/quick-start-light.svg" width="600"
         alt="A state diagram: Draft goes to Review on submit, Review goes back to Draft on reject or on to Approved on approve">
  </picture>
</p>

<p align="center"><sub>The <a href="#quick-start">Quick start</a> source, drawn with <code>Theme::default()</code>, or <code>Theme::dark()</code> on a dark page.</sub></p>

The same model renders back to canonical Mermaid, and round-trip tests hold both directions to
it. Backed by an extensive test suite and PHPStan at its highest level.

**[Diagram types](#seventeen-diagram-types) · [Build from PHP](#build-from-php) ·
[Parse Mermaid](#parse-mermaid) · [Render](#render) · [Theming](#theming) ·
[Documentation](#documentation)**

## Installation

```bash
composer require atelier/diagram
```

Requires PHP 8.3 or later. Depends on `atelier/svg` for output and `atelier/layout` for
spatial maths, both pure PHP.

## Quick start

```php
use Atelier\Diagram\Diagram;

$source = <<<'MERMAID'
stateDiagram-v2
    direction LR
    [*] --> Draft
    Draft --> Review: submit
    Review --> Draft: reject
    Review --> Approved: approve
    Approved --> [*]
MERMAID;

file_put_contents('order.svg', Diagram::fromMermaid($source)->toSvg());
```

The grammar is detected from the first significant line. See
[Getting started](docs/getting-started.md).

## Seventeen diagram types

| To show | Type | Mermaid header |
|---|---|---|
| steps and decisions | [Flowchart](docs/diagrams/flowchart.md) | `flowchart` |
| states and the transitions between them | [State](docs/diagrams/state-diagram.md) | `stateDiagram-v2` |
| messages between participants, in order | [Sequence](docs/diagrams/sequence-diagram.md) | `sequenceDiagram` |
| classes, their members and relations | [Class](docs/diagrams/class-diagram.md) | `classDiagram` |
| entities, attributes and cardinalities | [ER](docs/diagrams/er-diagram.md) | `erDiagram` |
| requirements and what satisfies or verifies them | [Requirement](docs/diagrams/requirement-diagram.md) | `requirementDiagram` |
| people, systems, containers and components | [C4](docs/diagrams/c4-diagram.md) | `C4Context`, `C4Container`, `C4Component` |
| services and their links, grouped | [Architecture](docs/diagrams/architecture-diagram.md) | `architecture-beta` |
| blocks on a grid, joined by arrows | [Block](docs/diagrams/block-diagram.md) | `block-beta` |
| tasks on a time axis, with dependencies | [Gantt](docs/diagrams/gantt-chart.md) | `gantt` |
| events by period, in sections | [Timeline](docs/diagrams/timeline-diagram.md) | `timeline` |
| commits, branches and merges | [Git graph](docs/diagrams/git-graph.md) | `gitGraph` |
| a user's tasks, each scored | [Journey](docs/diagrams/journey-diagram.md) | `journey` |
| shares of a whole | [Pie](docs/diagrams/pie-chart.md) | `pie` |
| how two or three sets overlap | [Venn](docs/diagrams/venn-diagram.md) | builder only |
| ideas branching from one root | [Mindmap](docs/diagrams/mindmap-diagram.md) | `mindmap` |
| cards in columns | [Kanban](docs/diagrams/kanban-diagram.md) | `kanban` |

Each page gives the Mermaid syntax, the PHP builder, the options and the theme fields, with
rendered figures. Venn diagrams have no text form in this package.

## Build from PHP

Every type has a fluent builder reached from the facade, and each one speaks its own domain:
states and transitions, participants and messages, commits and branches. The order machine of
the Quick start, built in PHP and given a title:

```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Model\Direction;

Diagram::state()
    ->title('Order lifecycle')
    ->direction(Direction::LeftToRight)
    ->initial('Draft')
    ->transition('Draft', 'Review', 'submit')
    ->transition('Review', 'Approved', 'approve')
    ->transition('Review', 'Draft', 'reject')
    ->final('Approved')
    ->diagram()
    ->saveSvg('order-php.svg');
```

`diagram()` wraps the model for rendering. `build()` returns the model itself, typed and
immutable, to inspect, test, and render more than once through `Diagram::of($model)`.

Nested structures take a closure, so the code reads like the diagram:

```php
use Atelier\Diagram\Sequence\SequenceDiagramBuilder;

Diagram::sequence()
    ->message('Web', 'Api', 'POST /orders')
    ->loop('Retry up to 3 times', fn (SequenceDiagramBuilder $retry) => $retry
        ->message('Api', 'Db', 'INSERT order')
        ->noteRightOf('Db', 'Unique index on cart id'))
    ->diagram()
    ->saveSvg('order-sequence.svg');
```

## Parse Mermaid

Sixteen of the seventeen families parse an exactly specified Mermaid grammar: flowchart shapes
and link kinds, sequence fragments and notes, composite states, UML class relations, ER keys.
Anything outside it throws a `ParseException` carrying the offending line number, rather than
silently rendering something else.

```php
$diagram = Diagram::fromMermaid($source);   // throws on anything unsupported
$maybe   = Diagram::tryFromMermaid($source); // a ParseResult instead of an exception
$lenient = Diagram::fromMermaid($source, strict: false); // drops the presentation statements it cannot draw
```

`strict: false` drops the presentation statements listed under [Lenient mode](docs/reference/mermaid.md#lenient-mode), such as `click` or a style statement with a property outside the supported set, and `Diagram::tryFromMermaid()` lists each one in `ParseResult::getWarnings()`; the styles a grammar reads are drawn in both modes.

Frontmatter titles and `%%` comment lines are read for every grammar, `accTitle` / `accDescr` for every grammar whose Mermaid lexer has them (all but block, mindmap and kanban, where Mermaid reads a one-line one as a node or a card).

What the parser accepts, the Markdown renderer emits, and round-trip tests hold both sides to
it. See the [Mermaid reference](docs/reference/mermaid.md), and [Coming from Mermaid](docs/coming-from-mermaid.md) to check sources written for Mermaid.

## Render

```php
$diagram = Diagram::fromMermaid($source);

$diagram->toSvg();        // a string of SVG markup
$diagram->saveSvg($path); // the same, written to a file
$diagram->toMermaid();    // canonical Mermaid, back from the model
$diagram->toMarkdown();   // a fenced Mermaid block, for a README
```

`toSvgDocument()` hands back an `atelier/svg` document when the diagram has to compose into a
larger drawing. See [Renderers](docs/reference/renderers.md).

## Theming

Five presets, and every colour, font and spacing value is a field you can override.

```php
use Atelier\Diagram\Theme\Theme;

$diagram->toSvg(Theme::dark());
```

`default`, `dark`, `blueprint`, `mono`, and `neutral`. A Mermaid source's `config: theme:` picks
`default`, `dark` or `neutral`; a theme passed to `toSvg()` wins. See [Theming](docs/guides/theming.md),
and the [gallery](docs/gallery.md) for every type in every preset.

## Documentation

- [Getting started](docs/getting-started.md): install, first diagram, first render.
- [Coming from Mermaid](docs/coming-from-mermaid.md): what reads the same, what differs, and how to check your sources.
- [Every diagram type](docs/diagrams/overview.md): the seventeen side by side.
- [Theming](docs/guides/theming.md): presets and their values, your own theme, CSS variables.
- [Gallery](docs/gallery.md): every diagram type in the five presets.
- [Styling](docs/guides/styling.md): classDef, class, style and linkStyle, type by type.
- [Embedding](docs/guides/embedding.md): inline SVG, images, files, dark mode, caching.
- [Untrusted input](docs/guides/untrusted-input.md): drawing Mermaid that users write.
- [Accessibility](docs/guides/accessibility.md): names, descriptions, alt text and contrast.
- [Troubleshooting](docs/guides/troubleshooting.md): parse errors and drawings that look wrong.
- [Mermaid reference](docs/reference/mermaid.md): detection, common syntax, lenient mode, diagnostics, and a compatibility matrix.
- [API](docs/reference/api.md), [Renderers](docs/reference/renderers.md) and [Diagnostic codes](docs/reference/diagnostic-codes.md).
- [Upgrading](UPGRADE.md) from 0.8.0.

The full documentation is published at [ateliersvg.com/diagram](https://ateliersvg.com/diagram/).

## Contributing

Contributions are welcome. Visit the [project on GitHub](https://github.com/ateliersvg/diagram)
to [report a bug](https://github.com/ateliersvg/diagram/issues/new),
[suggest a feature](https://github.com/ateliersvg/diagram/issues/new), or
[open a pull request](https://github.com/ateliersvg/diagram/pulls).

Before submitting code, run:

```bash
composer qa   # PHP-CS-Fixer, PHPStan at level max, and PHPUnit
```

Changes to public behaviour need a test and a documentation update.
The documentation figures are drawn from the examples in `docs/examples`: after changing one,
or the rendering, run `php tools/generate-doc-figures.php`. `tests/Docs` fails on a stale figure.

## Support

Bug reports, security disclosures, and contribution guidelines are collected at
[ateliersvg.com/support](https://ateliersvg.com/support/).

Sharing the package or [starring it on GitHub](https://github.com/ateliersvg/diagram) helps more
than you would think.

## License

Atelier Diagram is released under the [MIT License](LICENSE).
