<?php

declare(strict_types=1);

namespace Atelier\Diagram;

use Atelier\Diagram\Architecture\ArchitectureDiagramBuilder;
use Atelier\Diagram\Block\BlockDiagramBuilder;
use Atelier\Diagram\C4\C4DiagramBuilder;
use Atelier\Diagram\ClassDiagram\ClassDiagramBuilder;
use Atelier\Diagram\Er\ErDiagramBuilder;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Exception\RuntimeException;
use Atelier\Diagram\Flow\FlowchartBuilder;
use Atelier\Diagram\Gantt\GanttChartBuilder;
use Atelier\Diagram\Git\GitGraphBuilder;
use Atelier\Diagram\Journey\JourneyDiagramBuilder;
use Atelier\Diagram\Kanban\KanbanDiagramBuilder;
use Atelier\Diagram\Layout\LayoutRegistry;
use Atelier\Diagram\Mindmap\MindmapDiagramBuilder;
use Atelier\Diagram\Model\DiagramModel;
use Atelier\Diagram\Parser\MermaidParser;
use Atelier\Diagram\Parser\Support\HeaderParser;
use Atelier\Diagram\Parser\Support\MermaidTheme;
use Atelier\Diagram\Parser\Support\ParseResult;
use Atelier\Diagram\Parser\Support\ParserInputLimits;
use Atelier\Diagram\Parser\Support\Preamble;
use Atelier\Diagram\Pie\PieChartBuilder;
use Atelier\Diagram\Renderer\Markdown\MarkdownRenderer;
use Atelier\Diagram\Renderer\Svg\SvgRenderer;
use Atelier\Diagram\Requirement\RequirementDiagramBuilder;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Sequence\SequenceDiagramBuilder;
use Atelier\Diagram\State\StateDiagramBuilder;
use Atelier\Diagram\Theme\Theme;
use Atelier\Diagram\Timeline\TimelineDiagramBuilder;
use Atelier\Diagram\Venn\VennDiagramBuilder;
use Atelier\Svg\Document;

/**
 * Facade: one obvious line from a diagram idea to its output.
 *
 * Two ways in. The builder factories (state(), flowchart(), sequence(), ...)
 * return the fluent builders unchanged; end the chain with ->diagram() to
 * get a wrapped diagram, or ->build() for the bare model. fromMermaid()
 * parses text and wraps the model directly. Use save() for files, toSvg()
 * or toSvgDocument() for drawings, and toMarkdown() or toMermaid() for
 * text output from Mermaid-backed diagrams.
 *
 * Engine dispatch is a match on the model class -- the documented reason
 * there is no LayoutEngineInterface. Advanced users compose the
 * underlying classes (engines, renderers, parser) directly.
 *
 * ```php
 * Diagram::state()
 *     ->initial('Draft')
 *     ->transition('Draft', 'Done', 'finish')
 *     ->final('Done')
 *     ->diagram()
 *     ->save('diagram.svg');
 *
 * $markdown = Diagram::fromMermaid($mermaidSource)->toMarkdown();
 * ```
 */
final class Diagram
{
    private function __construct(
        private readonly DiagramModel $model,
        private readonly ?string $accessibleTitle = null,
        private readonly ?string $accessibleDescription = null,
        private readonly ?Theme $theme = null,
    ) {
    }

    /**
     * Starts a state diagram; finish with ->diagram(), or ->build() for the bare model.
     */
    public static function state(): StateDiagramBuilder
    {
        return new StateDiagramBuilder();
    }

    /**
     * Starts a Venn diagram; finish with ->diagram(), or ->build() for the bare model.
     */
    public static function venn(): VennDiagramBuilder
    {
        return new VennDiagramBuilder();
    }

    /**
     * Starts a git graph; finish with ->diagram(), or ->build() for the bare model.
     */
    public static function git(): GitGraphBuilder
    {
        return new GitGraphBuilder();
    }

    /**
     * Starts a sequence diagram; finish with ->diagram(), or ->build() for the bare model.
     */
    public static function sequence(): SequenceDiagramBuilder
    {
        return new SequenceDiagramBuilder();
    }

    /**
     * Starts a flowchart; finish with ->diagram(), or ->build() for the bare model.
     */
    public static function flowchart(): FlowchartBuilder
    {
        return new FlowchartBuilder();
    }

    /**
     * Starts a class diagram; finish with ->diagram(), or ->build() for the bare model.
     */
    public static function classDiagram(): ClassDiagramBuilder
    {
        return new ClassDiagramBuilder();
    }

    /**
     * Starts an ER diagram; finish with ->diagram(), or ->build() for the bare model.
     */
    public static function er(): ErDiagramBuilder
    {
        return new ErDiagramBuilder();
    }

    /**
     * Starts a timeline diagram; finish with ->diagram(), or ->build() for the bare model.
     */
    public static function timeline(): TimelineDiagramBuilder
    {
        return new TimelineDiagramBuilder();
    }

    /**
     * Starts a gantt chart: tasks on a time axis, in sections.
     */
    public static function gantt(): GanttChartBuilder
    {
        return new GanttChartBuilder();
    }

    /**
     * Starts a pie chart; finish with ->diagram(), or ->build() for the bare model.
     */
    public static function pie(): PieChartBuilder
    {
        return new PieChartBuilder();
    }

    /**
     * Starts a user journey diagram; finish with ->diagram(), or ->build() for the bare model.
     */
    public static function journey(): JourneyDiagramBuilder
    {
        return new JourneyDiagramBuilder();
    }

    /**
     * Starts a mindmap; finish with ->diagram(), or ->build() for the bare model.
     */
    public static function mindmap(): MindmapDiagramBuilder
    {
        return new MindmapDiagramBuilder();
    }

    /**
     * Starts a requirement diagram; finish with ->diagram(), or ->build() for the bare model.
     */
    public static function requirement(): RequirementDiagramBuilder
    {
        return new RequirementDiagramBuilder();
    }

    /**
     * Starts a kanban board diagram; finish with ->diagram(), or ->build() for the bare model.
     */
    public static function kanban(): KanbanDiagramBuilder
    {
        return new KanbanDiagramBuilder();
    }

    /**
     * Starts a block diagram; finish with ->diagram(), or ->build() for the bare model.
     */
    public static function block(): BlockDiagramBuilder
    {
        return new BlockDiagramBuilder();
    }

    /**
     * Starts an architecture diagram; finish with ->diagram(), or ->build() for the bare model.
     */
    public static function architecture(): ArchitectureDiagramBuilder
    {
        return new ArchitectureDiagramBuilder();
    }

    /**
     * Starts a C4 diagram; finish with ->diagram(), or ->build() for the bare model.
     */
    public static function c4(): C4DiagramBuilder
    {
        return new C4DiagramBuilder();
    }

    /**
     * Wraps a built model.
     */
    public static function of(DiagramModel $model): self
    {
        return new self($model);
    }

    /**
     * Parses Mermaid source and wraps the model. The grammar is detected
     * from the header line; see docs/reference/mermaid.md for the supported set.
     *
     * With $strict false, the presentation statements listed in
     * docs/reference/mermaid.md (click, a style statement with a property outside the
     * supported set, C4 Update* macros…) are dropped so the structure still
     * renders; the styles a grammar reads are drawn in both modes.
     * tryFromMermaid() reports the dropped statements as warnings.
     *
     * A theme set by the source (frontmatter `config: theme:` or an init
     * directive) is kept when it names a preset: default, dark or neutral.
     *
     * @throws ParseException
     */
    public static function fromMermaid(string $source, ?ParserInputLimits $limits = null, bool $strict = true): self
    {
        return self::parsed(Preamble::read($source, $limits, $strict), $source, $limits, $strict);
    }

    /**
     * Non-throwing form of fromMermaid(). A lenient parse lists the
     * statements it left out in ParseResult::getWarnings(); either mode lists
     * the Mermaid settings it does not apply.
     */
    public static function tryFromMermaid(string $source, ?ParserInputLimits $limits = null, bool $strict = true): ParseResult
    {
        try {
            $preamble = Preamble::read($source, $limits, $strict);
        } catch (ParseException $exception) {
            return ParseResult::failure($exception);
        }
        $result = (new MermaidParser(limits: $limits))->tryParse($source, strict: $strict);
        $model = $result->getModel();
        if (!$model instanceof DiagramModel) {
            return $result;
        }

        return ParseResult::success(new self($model, $preamble->accessibleTitle, $preamble->accessibleDescription, $preamble->theme), $result->getWarnings());
    }

    /**
     * Returns a copy carrying an accessible name and description: the SVG
     * title and desc elements, and Mermaid accTitle and accDescr.
     */
    public function describedAs(?string $title = null, ?string $description = null): self
    {
        foreach (['title' => $title, 'description' => $description] as $what => $value) {
            if (null !== $value && '' === trim($value)) {
                throw new InvalidArgumentException(\sprintf('The accessible %s must not be blank.', $what));
            }
        }

        return new self($this->model, $title ?? $this->accessibleTitle, $description ?? $this->accessibleDescription, $this->theme);
    }

    /**
     * Returns a copy that renders with $theme when toSvg(), toSvgDocument()
     * or save() is given none. Null drops the theme the copy carries.
     */
    public function withTheme(?Theme $theme): self
    {
        return new self($this->model, $this->accessibleTitle, $this->accessibleDescription, $theme);
    }

    /**
     * The theme set with withTheme() or by the Mermaid source; null when none.
     */
    public function getTheme(): ?Theme
    {
        return $this->theme;
    }

    /**
     * The wrapped model -- the escape hatch to the full API.
     */
    public function getModel(): DiagramModel
    {
        return $this->model;
    }

    /**
     * Renders to compact SVG markup. $theme wins over the diagram's own
     * theme, which wins over Theme::default().
     */
    public function toSvg(?Theme $theme = null): string
    {
        return (new SvgRenderer())->render($this->layout($theme));
    }

    /**
     * Renders to an Atelier\Svg\Document, for downstream processing
     * (optimizer, sanitizer) through atelier/svg.
     */
    public function toSvgDocument(?Theme $theme = null): Document
    {
        return (new SvgRenderer())->renderToDocument($this->layout($theme));
    }

    /**
     * Writes SVG (.svg), Mermaid (.mmd) or fenced Markdown (.md).
     * An explicit theme applies only to this export.
     *
     * @throws InvalidArgumentException for an unsupported extension or a model Mermaid cannot represent
     * @throws RuntimeException         if the file cannot be written
     */
    public function save(string $path, ?Theme $theme = null): self
    {
        $diagram = null === $theme ? $this : $this->withTheme($theme);

        return match (strtolower(pathinfo($path, \PATHINFO_EXTENSION))) {
            'svg' => $this->writeFile($path, $diagram->toSvg(), 'SVG'),
            'mmd' => $this->writeFile($path, $diagram->toMermaid(), 'Mermaid'),
            'md' => $this->writeFile($path, $diagram->toMarkdown(), 'Markdown'),
            default => throw new InvalidArgumentException(\sprintf('Expected a file ending in .svg, .mmd or .md, got "%s".', $path)),
        };
    }

    /**
     * Writes SVG regardless of the file extension.
     *
     * @deprecated Use save() with a .svg path instead.
     *
     * @throws RuntimeException if the file cannot be written
     */
    public function saveSvg(string $path, ?Theme $theme = null): self
    {
        return $this->writeFile($path, $this->toSvg($theme), 'SVG');
    }

    /**
     * Renders to a ```mermaid fenced markdown block (except Venn, which has no Mermaid grammar).
     *
     * @throws InvalidArgumentException for Venn diagrams (no Mermaid grammar)
     */
    public function toMarkdown(): string
    {
        if (null === $this->accessibleTitle && null === $this->accessibleDescription && null === $this->mermaidTheme()) {
            return (new MarkdownRenderer())->render($this->model);
        }

        return "```mermaid\n".$this->toMermaid()."```\n";
    }

    /**
     * Renders to raw canonical Mermaid source (except Venn, which has no Mermaid grammar).
     * A theme that is one of Mermaid's (default, dark, neutral) is written
     * in the frontmatter `config` block; any other theme is left out.
     *
     * @throws InvalidArgumentException for Venn diagrams (no Mermaid grammar)
     */
    public function toMermaid(): string
    {
        return $this->withAccessibility($this->withThemeSetting((new MarkdownRenderer())->renderMermaid($this->model)));
    }

    private function writeFile(string $path, string $contents, string $format): self
    {
        if (\strlen($contents) !== @file_put_contents($path, $contents)) {
            throw new RuntimeException(\sprintf('Failed to write %s to file: %s', $format, $path));
        }

        return $this;
    }

    private static function parsed(Preamble $preamble, string $source, ?ParserInputLimits $limits, bool $strict): self
    {
        return new self(
            (new MermaidParser(limits: $limits))->parse($source, strict: $strict),
            $preamble->accessibleTitle,
            $preamble->accessibleDescription,
            $preamble->theme,
        );
    }

    private function layout(?Theme $theme): Scene
    {
        $model = $this->model;
        $theme ??= $this->theme ?? Theme::default();

        $scene = LayoutRegistry::default()->layout($model, $theme);

        if (null !== $theme->backgroundPattern) {
            $scene = $scene->withBackgroundPattern($theme->backgroundPattern);
        }

        if (null !== $this->accessibleTitle || null !== $this->accessibleDescription) {
            $scene = $scene->withAccessibility($this->accessibleTitle, $this->accessibleDescription);
        }

        return $scene;
    }

    /**
     * A description that spans lines is written as an `accDescr { }` block,
     * which Mermaid reads up to the first closing brace. Mermaid folds blank
     * lines of a block, so they are left out.
     *
     * @return list<string>
     */
    private static function accessibleDescription(string $description): array
    {
        $lines = array_values(array_filter(
            array_map('trim', preg_split('/\R/u', trim($description)) ?: [$description]),
            static fn (string $line): bool => '' !== $line,
        ));
        if (1 === \count($lines)) {
            return ['    accDescr: '.$lines[0]];
        }
        if (str_contains($description, '}')) {
            throw new InvalidArgumentException('Cannot render the accessible description to Mermaid: a description that spans lines cannot hold "}".');
        }

        return ['    accDescr {', ...array_map(static fn (string $line): string => '        '.trim($line), $lines), '    }'];
    }

    private function mermaidTheme(): ?string
    {
        return null !== $this->theme ? MermaidTheme::nameOf($this->theme) : null;
    }

    /**
     * Writes the theme as `config: theme:` at the end of the frontmatter
     * block, which is opened when the diagram has no title.
     */
    private function withThemeSetting(string $mermaid): string
    {
        $name = $this->mermaidTheme();
        if (null === $name) {
            return $mermaid;
        }

        $config = ['config:', '  theme: '.$name];
        $lines = explode("\n", $mermaid);
        if ('---' !== $lines[0]) {
            return implode("\n", ['---', ...$config, '---', ...$lines]);
        }
        $close = array_search('---', \array_slice($lines, 1), true);
        $end = false === $close ? 1 : $close + 1;
        // A grammar's own settings (git graph) already opened the config map: the theme joins it.
        $open = array_search('config:', \array_slice($lines, 1, $end - 1), true);
        if (false !== $open) {
            array_splice($lines, $open + 2, 0, [$config[1]]);

            return implode("\n", $lines);
        }
        array_splice($lines, $end, 0, $config);

        return implode("\n", $lines);
    }

    /**
     * Inserts accTitle and accDescr right after the header line, past any
     * frontmatter block. Block diagrams, mindmaps and kanban boards leave
     * them out: their Mermaid grammars have no such statements, and no
     * other place Mermaid reads holds them.
     */
    private function withAccessibility(string $mermaid): string
    {
        $statements = [];
        if (null !== $this->accessibleTitle) {
            if (1 === preg_match('/\R/u', $this->accessibleTitle)) {
                throw new InvalidArgumentException('Cannot render the accessible title to Mermaid: accTitle holds one line.');
            }
            $statements[] = '    accTitle: '.$this->accessibleTitle;
        }
        if (null !== $this->accessibleDescription) {
            $statements = [...$statements, ...self::accessibleDescription($this->accessibleDescription)];
        }
        if ([] === $statements) {
            return $mermaid;
        }

        $lines = explode("\n", $mermaid);
        $header = 0;
        if ('---' === $lines[0]) {
            $close = array_search('---', \array_slice($lines, 1), true);
            $header = false === $close ? 0 : $close + 2;
        }
        if (!Preamble::readsAccessibility(HeaderParser::keyword($lines[$header]))) {
            return $mermaid;
        }
        array_splice($lines, $header + 1, 0, $statements);

        return implode("\n", $lines);
    }
}
