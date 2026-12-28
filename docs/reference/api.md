---
order: 60
title: API
description: 'The public API at a glance: the Diagram facade, the builders and models of each type, parsing and diagnostics, themes, renderers and exceptions.'
---
# API

Everything starts at `Atelier\Diagram\Diagram`. This page lists the public classes and what they are for; each type page documents its builder and model in full. Class names below are relative to `Atelier\Diagram\`.

- [The Diagram facade](#the-diagram-facade)
- [Types: builders, models, layouts](#types-builders-models-layouts)
- [Parsing](#parsing)
- [Themes](#themes)
- [Rendering](#rendering)
- [Exceptions](#exceptions)

Classes marked `@internal` in their docblock are not part of the public API and may change in any release.

## The Diagram facade

`Diagram` is `final` and immutable: every `with*()` and `describedAs()` returns a copy.

| Method | Returns | |
|---|---|---|
| `Diagram::flowchart()`, `Diagram::state()`, … | a builder | one factory per type, see [below](#types-builders-models-layouts) |
| `Diagram::of(Model\DiagramModel $model)` | `Diagram` | wraps a built model |
| `Diagram::fromMermaid(string $source, ?ParserInputLimits $limits = null, bool $strict = true)` | `Diagram` | parses Mermaid; throws `Exception\ParseException` |
| `Diagram::tryFromMermaid(string $source, ?ParserInputLimits $limits = null, bool $strict = true)` | `Parser\Support\ParseResult` | parses without throwing; the result's model is a `Diagram` |
| `describedAs(?string $title = null, ?string $description = null)` | `Diagram` | sets the accessible name and description |
| `withTheme(?Theme\Theme $theme)` | `Diagram` | sets the diagram's own theme; null removes it |
| `getTheme()` | `?Theme\Theme` | the diagram's own theme |
| `getModel()` | `Model\DiagramModel` | the model |
| `toSvg(?Theme\Theme $theme = null)` | `string` | the SVG document |
| `toSvgDocument(?Theme\Theme $theme = null)` | `Atelier\Svg\Document` | the SVG as an `atelier/svg` document |
| `save(string $path, ?Theme\Theme $theme = null)` | `Diagram` | [writes SVG, Mermaid or Markdown](renderers.md#save-to-a-file) by file extension |
| `saveSvg(string $path, ?Theme\Theme $theme = null)` | `Diagram` | deprecated, always writes SVG |
| `toMermaid()` | `string` | canonical Mermaid |
| `toMarkdown()` | `string` | canonical Mermaid in a ` ```mermaid ` fence |

The theme used by `toSvg()`, `toSvgDocument()` and `save()` is the argument, else the diagram's own theme, else `Theme::default()`. `toMermaid()` and `toMarkdown()` throw `Exception\InvalidArgumentException` for a Venn diagram, and for a model that Mermaid cannot write.

## Types: builders, models, layouts

| Type | Factory | Builder | Model | Layout engine |
|---|---|---|---|---|
| [Flowchart](../diagrams/flowchart.md) | `flowchart()` | `Flow\FlowchartBuilder` | `Flow\Flowchart` | `Layout\Flow\FlowchartLayoutEngine` |
| [State](../diagrams/state-diagram.md) | `state()` | `State\StateDiagramBuilder` | `State\StateDiagram` | `Layout\State\StateLayoutEngine` |
| [Sequence](../diagrams/sequence-diagram.md) | `sequence()` | `Sequence\SequenceDiagramBuilder` | `Sequence\SequenceDiagram` | `Layout\Sequence\SequenceLayoutEngine` |
| [Class](../diagrams/class-diagram.md) | `classDiagram()` | `ClassDiagram\ClassDiagramBuilder` | `ClassDiagram\ClassDiagram` | `Layout\ClassDiagram\ClassDiagramLayoutEngine` |
| [ER](../diagrams/er-diagram.md) | `er()` | `Er\ErDiagramBuilder` | `Er\ErDiagram` | `Layout\Er\ErLayoutEngine` |
| [Requirement](../diagrams/requirement-diagram.md) | `requirement()` | `Requirement\RequirementDiagramBuilder` | `Requirement\RequirementDiagram` | `Layout\Requirement\RequirementLayoutEngine` |
| [C4](../diagrams/c4-diagram.md) | `c4()` | `C4\C4DiagramBuilder` | `C4\C4Diagram` | `Layout\C4\C4LayoutEngine` |
| [Architecture](../diagrams/architecture-diagram.md) | `architecture()` | `Architecture\ArchitectureDiagramBuilder` | `Architecture\ArchitectureDiagram` | `Layout\Architecture\ArchitectureLayoutEngine` |
| [Block](../diagrams/block-diagram.md) | `block()` | `Block\BlockDiagramBuilder` | `Block\BlockDiagram` | `Layout\Block\BlockLayoutEngine` |
| [Gantt](../diagrams/gantt-chart.md) | `gantt()` | `Gantt\GanttChartBuilder` | `Gantt\GanttChart` | `Layout\Gantt\GanttLayoutEngine` |
| [Timeline](../diagrams/timeline-diagram.md) | `timeline()` | `Timeline\TimelineDiagramBuilder` | `Timeline\TimelineDiagram` | `Layout\Timeline\TimelineLayoutEngine` |
| [Git graph](../diagrams/git-graph.md) | `git()` | `Git\GitGraphBuilder` | `Git\GitGraph` | `Layout\Git\GitLayoutEngine` |
| [Journey](../diagrams/journey-diagram.md) | `journey()` | `Journey\JourneyDiagramBuilder` | `Journey\JourneyDiagram` | `Layout\Journey\JourneyLayoutEngine` |
| [Pie](../diagrams/pie-chart.md) | `pie()` | `Pie\PieChartBuilder` | `Pie\PieChart` | `Layout\Pie\PieLayoutEngine` |
| [Venn](../diagrams/venn-diagram.md) | `venn()` | `Venn\VennDiagramBuilder` | `Venn\VennDiagram` | `Layout\Venn\VennLayoutEngine` |
| [Mindmap](../diagrams/mindmap-diagram.md) | `mindmap()` | `Mindmap\MindmapDiagramBuilder` | `Mindmap\MindmapDiagram` | `Layout\Mindmap\MindmapLayoutEngine` |
| [Kanban](../diagrams/kanban-diagram.md) | `kanban()` | `Kanban\KanbanDiagramBuilder` | `Kanban\KanbanDiagram` | `Layout\Kanban\KanbanLayoutEngine` |

Every builder is fluent: its methods return the builder. Each one ends with:

- `diagram()`: builds the model and wraps it in a `Diagram`;
- `build()`: returns the model, `final readonly`, which implements `Model\DiagramModel`.

A call that cannot be honoured throws `Exception\InvalidArgumentException`, at the call or at `build()`: a blank title, an unknown id, a merge of an unknown branch. State, git and Venn builders throw its subclass `Exception\InvalidDiagramException` for a diagram that is not valid as a whole.

## Parsing

| Class | |
|---|---|
| `Parser\MermaidParser` | `parse(string $source, ?ParserInputLimits $limits = null, bool $strict = true): Model\DiagramModel` and `tryParse(…): ParseResult`; returns the model, without the theme and accessibility a `Diagram` carries |
| `Parser\*Parser` | one parser per grammar, such as `Parser\FlowchartParser`, with `parse(string $source, ?ParserInputLimits $limits = null)`; it reads only its own header and returns its model |
| `Parser\Support\ParserInputLimits` | `new ParserInputLimits(maxSourceBytes: 1_000_000, maxLineBytes: 16_384)`; the defaults are `DEFAULT_MAX_SOURCE_BYTES` and `DEFAULT_MAX_LINE_BYTES` |
| `Parser\Support\ParseResult` | the result of `tryFromMermaid()` and `tryParse()`; see [below](#parseresult) |
| `Parser\Support\ParserDiagnostic` | `message`, `span`, `severity` (`'error'` or `'warning'`), `code`, `source` (a `SourceExcerpt`, or null), and `lineNumber()` |
| `Parser\Support\SourceSpan` | `startLine`, `startColumn`, `endLine`, `endColumn`: 1-based, the end excluded |
| `Parser\Support\SourceExcerpt` | `lineNumber`, `content`, `truncated` |
| `Parser\Support\ParserDiagnosticFormatter` | `format(ParserDiagnostic $diagnostic): string`, the message with a code frame |
| `Parser\Support\ParserDiagnosticCode` | the codes, as an enum; see [Diagnostic codes](diagnostic-codes.md) |

### ParseResult

| Method | Returns |
|---|---|
| `isSuccess()`, `isFailure()` | whether the parse succeeded |
| `getModel()` | the `Diagram` (from `tryParse()`, the model), or null on failure |
| `getDiagnostic()` | the `ParserDiagnostic` of the failure, or null |
| `getException()` | the `ParseException` of the failure, or null |
| `getWarnings()` | the statements a lenient parse dropped and the settings it did not apply, as `ParserDiagnostic`s |

See the [Mermaid reference](mermaid.md).

## Themes

| Class | |
|---|---|
| `Theme\Theme` | `final readonly`; the presets `default()`, `dark()`, `blueprint()`, `mono()`, `neutral()`; the `with*()` methods; `inkOn(string $fill)` |
| `Theme\Contrast` | `ratio()`, `luminance()`, `over()`, `distance()` |
| `Scene\BackgroundPattern`, `Scene\PatternKind` | the grid or dots a theme can draw behind a diagram |

See [Theming](../guides/theming.md).

## Rendering

A layout engine turns a model and a theme into a `Scene\Scene`: positioned shapes, text and paths, with plain colour strings. Each type has its own, listed [above](#types-builders-models-layouts), with `layout($model, $theme): Scene\Scene`. A renderer turns the scene into output.

| Class | |
|---|---|
| `Renderer\Svg\SvgRenderer` | `render(Scene\Scene $scene): string` and `renderToDocument(Scene\Scene $scene): Atelier\Svg\Document` |
| `Renderer\Markdown\MarkdownRenderer` | `renderMermaid(Model\DiagramModel $model): string` and `render()`, the same in a fence; it renders a model, not a scene |
| `Renderer\RendererInterface` | what a renderer of scenes implements |

See [Renderers](renderers.md).

## Exceptions

Every exception of the package implements `Exception\ExceptionInterface`:

| Class | Extends | Thrown for |
|---|---|---|
| `Exception\ParseException` | `Exception\RuntimeException` | Mermaid the parser does not read; `getLineNumber()`, `getSourceLine()`, `getDiagnostic()` |
| `Exception\RuntimeException` | `\RuntimeException` | a file `save()` cannot write |
| `Exception\InvalidArgumentException` | `\InvalidArgumentException` | an unsupported file extension, a blank title, a style it cannot read, a model `toMermaid()` cannot write |
| `Exception\InvalidDiagramException` | `Exception\InvalidArgumentException` | a state, git or Venn diagram that is not valid as a whole, such as a duplicate state id or more than three Venn sets |

```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\ExceptionInterface;

try {
    echo Diagram::fromMermaid($source)->toSvg();
} catch (ExceptionInterface $e) {
    // anything this package throws
}
```
