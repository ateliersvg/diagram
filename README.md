<h1 align="center">
  <img src=".github/atelier-diagram.svg" alt="Atelier Diagram">
</h1>

<p align="center">Create SVG diagrams with PHP or Mermaid.</p>

<p align="center">
  <img alt="PHP Version" src="https://img.shields.io/badge/PHP-8.3%2B-7e73ee?labelColor=14141c">
  <img alt="Version" src="https://img.shields.io/packagist/v/atelier/diagram?label=Version&labelColor=14141c&color=7e73ee">
  <img alt="Tests" src="https://img.shields.io/github/actions/workflow/status/ateliersvg/diagram/CI.yml?branch=main&label=Tests&labelColor=14141c&color=7e73ee">
  <img alt="PHPUnit" src="https://img.shields.io/badge/PHPUnit-12%20%7C%2013-7e73ee?labelColor=14141c">
  <img alt="PHPStan" src="https://img.shields.io/badge/PHPStan-max-7e73ee?labelColor=14141c">
  <img alt="License" src="https://img.shields.io/badge/License-MIT-7e73ee?labelColor=14141c">
</p>

```php
use Atelier\Diagram\Diagram;

echo Diagram::fromMermaid(<<<MERMAID
    flowchart LR
        Cart -->|checkout| Payment
        Payment --> Receipt
    MERMAID)
    ->toSvg();
```

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/images/getting-started-dark.svg">
    <img src="docs/images/getting-started.svg" width="440" alt="Cart leads to Payment on checkout, then to Receipt">
  </picture>
</p>

**[Diagram types](#diagram-types) · [PHP builders](#php-builders) · [Mermaid](#mermaid) ·
[Themes](#themes) · [Node styles](#node-styles) · [Export](#export)**

## Installation

```bash
composer require atelier/diagram
```

Requires PHP 8.3 or later with `ext-mbstring`. Composer installs `atelier/svg` for SVG output
and `atelier/layout` for geometry.

## Diagram types

Version 0.8.0 includes 15 PHP builders. Every type except Venn also accepts Mermaid.
The previews link to examples and include Gantt and Pie from `main`.

<table>
  <tr>
    <td align="center" valign="top" width="33%">
      <a href="docs/diagrams/git-graph.md">
        <strong>Git graph</strong><br>
        <img src="docs/images/git-graph.svg" width="232" alt="A feature branch merges back into main">
      </a>
    </td>
    <td align="center" valign="top" width="33%">
      <a href="docs/diagrams/mindmap-diagram.md">
        <strong>Mindmap</strong><br>
        <img src="docs/images/mindmap-diagram.svg" width="232" alt="Branches from Atelier to SVG, Diagram and Layout">
      </a>
    </td>
    <td align="center" valign="top" width="33%">
      <a href="docs/diagrams/kanban-diagram.md">
        <strong>Kanban</strong><br>
        <img src="docs/images/kanban-diagram.svg" width="232" alt="Tasks move from Todo to Doing to Done">
      </a>
    </td>
  </tr>
  <tr>
    <td align="center" valign="top" width="33%">
      <a href="docs/diagrams/flowchart.md">
        <strong>Flowchart</strong><br>
        <img src="docs/images/flowchart.svg" width="72" alt="A decision splits an order into payment and stock checks">
      </a>
    </td>
    <td align="center" valign="top" width="33%">
      <a href="docs/diagrams/sequence-diagram.md">
        <strong>Sequence</strong><br>
        <img src="docs/images/sequence-diagram.svg" width="100" alt="A customer, API and database exchange messages">
      </a>
    </td>
    <td align="center" valign="top" width="33%">
      <a href="docs/diagrams/timeline-diagram.md">
        <strong>Timeline</strong><br>
        <img src="docs/images/timeline-diagram.svg" width="124" alt="Milestones on a product launch timeline">
      </a>
    </td>
  </tr>
  <tr>
    <td align="center" valign="top" width="33%">
      <a href="docs/diagrams/class-diagram.md">
        <strong>Class</strong><br>
        <img src="docs/images/class-diagram.svg" width="124" alt="Shape and Circle, Order and OrderLine">
      </a>
    </td>
    <td align="center" valign="top" width="33%">
      <a href="docs/diagrams/er-diagram.md">
        <strong>ER</strong><br>
        <img src="docs/images/er-diagram.svg" width="106" alt="Customers place orders with line items">
      </a>
    </td>
    <td align="center" valign="top" width="33%">
      <a href="docs/diagrams/requirement-diagram.md">
        <strong>Requirement</strong><br>
        <img src="docs/images/requirement-diagram.svg" width="127" alt="A checkout component satisfies a payment requirement">
      </a>
    </td>
  </tr>
  <tr>
    <td align="center" valign="top" width="33%">
      <a href="docs/diagrams/c4-diagram.md">
        <strong>C4</strong><br>
        <img src="docs/images/c4-diagram.svg" width="113" alt="A buyer reaches the API through a web app">
      </a>
    </td>
    <td align="center" valign="top" width="33%">
      <a href="docs/diagrams/venn-diagram.md">
        <strong>Venn</strong><br>
        <img src="docs/images/venn-diagram.svg" width="91" alt="Frontend, backend and operations skills overlap">
      </a>
    </td>
    <td align="center" valign="top" width="33%">
      <a href="docs/diagrams/architecture-diagram.md">
        <strong>Architecture</strong><br>
        <img src="docs/images/architecture-diagram.svg" width="227" alt="A checkout service connects to payments and storage">
      </a>
    </td>
  </tr>
  <tr>
    <td align="center" valign="top" width="33%">
      <a href="docs/diagrams/state-diagram.md">
        <strong>State</strong><br>
        <img src="docs/images/state-diagram.svg" width="232" alt="An order moves through checkout and shipping">
      </a>
    </td>
    <td align="center" valign="top" width="33%">
      <a href="docs/diagrams/block-diagram.md">
        <strong>Block</strong><br>
        <img src="docs/images/block-diagram.svg" width="232" alt="A layout solver between a grid and a text measurer">
      </a>
    </td>
    <td align="center" valign="top" width="33%">
      <a href="docs/diagrams/journey-diagram.md">
        <strong>Journey</strong><br>
        <img src="docs/images/journey-diagram.svg" width="232" alt="Scores across browsing and payment">
      </a>
    </td>
  </tr>
  <tr>
    <td align="center" width="33%"><strong>In development</strong><br><sub>Available on main</sub></td>
    <td align="center" valign="top" width="33%">
      <a href="docs/diagrams/gantt-chart.md">
        <strong>Gantt</strong><br>
        <img src="docs/images/gantt-chart.svg" width="232" alt="Release tasks grouped by design, build and launch">
      </a>
    </td>
    <td align="center" valign="top" width="33%">
      <a href="docs/diagrams/pie-chart.md">
        <strong>Pie</strong><br>
        <img src="docs/images/pie-chart.svg" width="173" alt="Build time divided among five tasks">
      </a>
    </td>
  </tr>
</table>

<details>
<summary>Compare types, use cases and Mermaid headers</summary>

| Type | What it shows | Mermaid header |
|---|---|---|
| [Flowchart](docs/diagrams/flowchart.md) | steps and decisions | `flowchart` |
| [State](docs/diagrams/state-diagram.md) | states and the transitions between them | `stateDiagram-v2` |
| [Sequence](docs/diagrams/sequence-diagram.md) | messages between participants, in order | `sequenceDiagram` |
| [Class](docs/diagrams/class-diagram.md) | classes, their members and relations | `classDiagram` |
| [ER](docs/diagrams/er-diagram.md) | entities, attributes and cardinalities | `erDiagram` |
| [Requirement](docs/diagrams/requirement-diagram.md) | requirements and what satisfies or verifies them | `requirementDiagram` |
| [C4](docs/diagrams/c4-diagram.md) | people, systems, containers and components | `C4Context`, `C4Container`, `C4Component` |
| [Architecture](docs/diagrams/architecture-diagram.md) | services and their links, grouped | `architecture` (also `architecture-beta` in development) |
| [Block](docs/diagrams/block-diagram.md) | blocks on a grid, joined by arrows | `block` (also `block-beta` in development) |
| [Git graph](docs/diagrams/git-graph.md) | commits, branches and merges | `gitGraph` |
| [Timeline](docs/diagrams/timeline-diagram.md) | events by period, in sections | `timeline` |
| [Journey](docs/diagrams/journey-diagram.md) | a user's tasks, each scored | `journey` |
| [Mindmap](docs/diagrams/mindmap-diagram.md) | ideas branching from one root | `mindmap` |
| [Venn](docs/diagrams/venn-diagram.md) | how two or three sets overlap | builder only |
| [Kanban](docs/diagrams/kanban-diagram.md) | cards in columns | `kanban` |
| [Gantt](docs/diagrams/gantt-chart.md) | tasks on a time axis, with dependencies | `gantt` (development only) |
| [Pie](docs/diagrams/pie-chart.md) | shares of a whole | `pie` (development only) |

</details>

## Quick start

### PHP builders

```php
use Atelier\Diagram\Model\Direction;

$builder = Diagram::state()
    ->direction(Direction::LeftToRight)
    ->initial('Draft')
    ->transition('Draft', 'Review', 'submit')
    ->transition('Review', 'Draft', 'reject')
    ->transition('Review', 'Approved', 'approve')
    ->final('Approved');

$diagram = Diagram::of($builder->build());
echo $diagram->toSvg();
```

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/images/readme/quick-start-dark.svg">
    <img src="docs/images/readme/quick-start-light.svg" width="600" alt="Draft moves to Review, which can return to Draft or proceed to Approved">
  </picture>
</p>

On `main`, call `$builder->diagram()` to create the diagram directly.

### Mermaid

Pass a string to `Diagram::fromMermaid()` or read a Mermaid file with `file_get_contents()`.

<details>
<summary>Show the same order in Mermaid</summary>

```php
$source = <<<'MERMAID'
stateDiagram-v2
    direction LR
    [*] --> Draft
    Draft --> Review: submit
    Review --> Draft: reject
    Review --> Approved: approve
    Approved --> [*]
MERMAID;

echo Diagram::fromMermaid($source)
    ->toSvg();
```

</details>

## Styling

### Themes

The same Git history in three themes. Each theme sets the colors, fonts, spacing
and stroke widths. Font size and spacing also affect the layout.

<table>
  <tr>
    <td align="center" width="33%">
      <img src="docs/images/git-graph.svg" width="220" alt="Blue and orange branches on white"><br>
      <code>Theme::default()</code>
    </td>
    <td align="center" width="33%">
      <img src="docs/images/git-graph-dark.svg" width="220" alt="Cyan and yellow branches on a dark background"><br>
      <code>Theme::dark()</code>
    </td>
    <td align="center" width="33%">
      <img src="docs/images/gallery/git-graph-blueprint.svg" width="220" alt="Cyan and pink branches over a drafting grid"><br>
      <code>Theme::blueprint()</code>
    </td>
  </tr>
</table>

Choose a theme when rendering.

```php
use Atelier\Diagram\Theme\Theme;

$light = $diagram->toSvg(Theme::default());
$dark = $diagram->toSvg(Theme::dark());
$blueprint = $diagram->toSvg(Theme::blueprint());
```

Use `Theme::mono()` for grayscale or `Theme::neutral()` for warm paper tones.
The [gallery](docs/gallery.md) shows all five presets on each diagram type.

### Node styles

On `main`, use the [PHP builder](#php-builders) to highlight **Review** and **Approved**.

```php
use Atelier\Diagram\Theme\Theme;

$theme = Theme::default()
    ->withFont('Helvetica, Arial, sans-serif', 16)
    ->withSpacingUnit(10);

$builder
    ->classDef('success', 'fill:#dcfce7,stroke:#15803d,color:#14532d')
    ->addClass('success', 'Approved')
    ->style('Review', 'fill:#fef3c7,stroke:#b45309,stroke-width:3px')
    ->diagram()
    ->save('order-styled.svg', $theme);
```

<p align="center">
  <img src=".github/order-styled.svg" width="700" alt="Draft leads to Review in amber. Approval leads to the green Approved state and rejection returns to Draft.">
</p>

Use `classDef()` to share a style across states and `style()` for a single state.

Flowcharts also support `edgeStyle()` in PHP and `linkStyle` in Mermaid.
See [Styling](docs/guides/styling.md) for supported properties and diagram types,
and [Theming](docs/guides/theming.md) for custom themes and CSS variables.

## Export

On `main`, `save()` chooses the format from the filename. Each call returns the
same diagram, so you can write all three files in one chain.

```php
$diagram
    ->save('order.svg')
    ->save('order.mmd')
    ->save('order.md');
```

Version 0.8.0 uses `saveSvg('order.svg')` for SVG files. On `main`, `saveSvg()`
is deprecated. Venn diagrams support SVG output only.

Use `toSvg()` for inline markup or `toSvgDocument()` to combine the drawing
with other elements in an Atelier SVG document.

For types that support Mermaid, you can also export the model as text.

```php
$source = $diagram->toMermaid();
$markdown = $diagram->toMarkdown();
```

`toMermaid()` writes canonical Mermaid. Spacing and declarations can change.
`toMarkdown()` wraps the result in a fenced Mermaid block for a README.
See [Renderers](docs/reference/renderers.md).

## Documentation

- [Build your first diagram](docs/getting-started.md)
- [Import Mermaid diagrams](docs/coming-from-mermaid.md)
- [Compare diagram types](docs/diagrams/overview.md)
- [Explore the theme gallery](docs/gallery.md)
- [Embed an SVG](docs/guides/embedding.md)
- [Add accessible names and descriptions](docs/guides/accessibility.md)
- [Handle untrusted Mermaid input](docs/guides/untrusted-input.md)
- [Upgrade from 0.8.0](UPGRADE.md)

[Full documentation](https://ateliersvg.com/diagram/)

## Contributing

[Report a bug or suggest a feature](https://github.com/ateliersvg/diagram/issues/new)
or [open a pull request](https://github.com/ateliersvg/diagram/pulls).

Run the checks before submitting a change.

```bash
composer qa
```

Please add tests for your changes and update the documentation where needed.
Regenerate the figures with `php tools/generate-doc-figures.php` after changing
the renderer or the examples in `docs/examples`.

## License

Atelier Diagram is released under the [MIT License](LICENSE).
