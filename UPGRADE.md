# Upgrading

## From 0.8.0 to the next release

Most code written for 0.8.0 runs unchanged: new arguments come last and have defaults. This section lists what does not: one renamed argument, a few defaults, Mermaid sources that now read differently, and output that changes. The [CHANGELOG](CHANGELOG.md) has every change.

### PHP API

**Saving files.** Replace `$diagram->saveSvg('order.svg', $theme)` with
`$diagram->save('order.svg', $theme)`. The new method also accepts `.mmd` and `.md`.
The deprecated `saveSvg()` still writes SVG regardless of the filename. For a temporary
path without an extension, append `.svg` to the destination name or write the string
returned by `toSvg()` yourself.

**`FlowchartBuilder::subgraph()`: `$nodeIds` is now `$nodes`.** It takes a list of ids, as before, or a closure that declares the subgraph's nodes. A call that names the argument must be updated; a positional call is unchanged.

```php
// 0.8.0
$builder->subgraph('pay', 'Payment', nodeIds: ['Card', 'Fraud']);
```

```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Flow\FlowchartBuilder;

$builder = Diagram::flowchart()->node('Card')->node('Fraud');

$builder->subgraph('pay', 'Payment', nodes: ['Card', 'Fraud']);
// or
$builder->subgraph('pay', 'Payment', fn (FlowchartBuilder $pay) => $pay->node('Card')->node('Fraud'));
```

**Git graphs draw no legend unless asked**, as in Mermaid. `GitGraphBuilder::withLegend()` turns it on; `GitGraph::__construct()` takes `showLegend: false` by default. `withoutLegend()` still works.

```php
use Atelier\Diagram\Diagram;

$diagram = Diagram::git()->commit()->branch('dev')->commit()->withLegend()->diagram();
```

**New enum cases.** A `match` that lists every case of these enums needs an arm for the new ones: `Model\Direction::BottomToTop` and `RightToLeft`; `Model\ArrowHead::Cross`; `Sequence\MessageArrow::SolidLine`, `DashedLine`, `SolidCross`, `DashedCross`, `SolidAsync` and `DashedAsync`; `Sequence\SequenceBlockKind::Critical`, `Break` and `Rect`; `Parser\Support\ParserDiagnosticCode::IgnoredStatement`.

### Mermaid sources

**Timeline lines read `period : event`**, as in Mermaid. 0.8.0 read `event : period`. A source written for 0.8.0 still parses, with its two sides swapped: swap them back. The PHP builder is unchanged: `event($label, $date)` takes the event first, as before.

0.8.0:

```text
timeline
    section Build
        Beta : 2026-03
```

Now:

```mermaid
timeline
    section Build
        2026-03 : Beta
```

Sections are now optional, and one period can carry several events: `2026-03 : Beta : Pricing`.

**A theme named in an init directive applies.** 0.8.0 read `%%{init: {"theme": "dark"}}%%` and drew the default theme; it now draws `Theme::dark()` when `toSvg()` is given no theme. To keep the 0.8.0 drawing, pass the theme: `toSvg(Theme::default())`. (0.8.0 did not read a frontmatter at all.)

**`<br>` breaks the line.** 0.8.0 kept `<br>` as text in flowchart, sequence, state, ER, timeline, mindmap and block labels. It is now a line break, kept as `"\n"` in the model and written back by `toMermaid()` as `<br/>` (`<br>` in a timeline).

**A `;` at the end of a statement is dropped.** 0.8.0 kept it as text in a sequence message (`A->>B: hi;` read as "hi;") and an ER label (`: has;` as "has;"). Mermaid reads it as the end of the statement, and so does this release.

**Shapes and lines Mermaid reads differently**:

- `A[(DB)]` in a flowchart is a cylinder, where 0.8.0 drew a rectangle labelled `(DB)`. Quote the label to keep the text: `A["(DB)"]`.
- A mindmap line shaped like `f(x)` or `[WIP]` is a node with a shape, as Mermaid reads it: `f(x)` is a rounded node labelled `x`. To keep the text, give it an id and quote it: `n["f(x)"]`, a square node labelled `f(x)`.
- A mindmap Markdown string on one line is read as its text, without backticks and asterisks.

**Sources now rejected**, each with a message that says what to write instead:

| Source | Message | Write instead |
|---|---|---|
| `A ||--o{ B : "has" more` | `An ER relationship label is one quoted string or plain text without quotes` | `A ||--o{ B : "has more"` |
| a block declared twice | `Duplicate block id "A"` | one declaration |
| a block and a group with the same id | `Duplicate block id "A"` | two ids |
| a requirement field Mermaid does not read, such as `owner: Ann` or `risk: severe` | `Mermaid reads no field "owner" in a requirement diagram node of kind requirement, only …` | a field of the list |
| a git `merge` of a branch whose head is the current head | `Cannot merge branch "dev" into "main": both have commit "…" as head.` | a commit on one of them first |
| a git `merge` of the branch the current head still sits on: `checkout dev`, `merge main` before any commit on `dev` | `Cannot merge branch "main" into "dev": the head of "dev" is still commit "…" of "main", so Mermaid reads it as a merge of "main" into itself; commit on "dev" first.` | a commit on `dev` first |
| a C4 attribute other than `$sprite`, `$tags`, `$link`, such as `$descr="…"` | `Unsupported C4 attribute "$descr"; …` | the text as an argument |
| `accTitle` or `accDescr` in a block diagram, which Mermaid rejects | `Mermaid reads no accTitle or accDescr in a block-beta diagram; parse with strict: false to drop it` | nothing, or `describedAs()` in PHP |
| an `accDescr { … }` block in a mindmap or a kanban board | `Mermaid reads no accDescr block in a mindmap diagram; …` | nothing, or `describedAs()` in PHP |

**Read differently.** A one-line `accTitle: …` or `accDescr: …` in a mindmap or a kanban board was read as the accessible name or description; it is now a node or a card, as Mermaid reads it. A C4 `$tags="v1"` was read as the description text; it is now kept as an attribute and not drawn. A second `style` for one state replaces the first, in the builder as in the parser. The frontmatter title of a requirement diagram is drawn. A block link `a --- b` has no arrowhead, as in Mermaid.

### Mermaid output

`toMermaid()` writes the form Mermaid reads, which is not always the form 0.8.0 wrote. The output reads back to the same diagram; 0.8.0 itself reads neither the frontmatter nor the `-beta` headers. Update stored snapshots:

- Titles of flowchart, state, class, ER, kanban, git graph and block diagrams are written as a frontmatter block (`---` / `title: …` / `---`). 0.8.0 wrote a `title` line, or dropped the title of state diagrams and git graphs.
- Architecture and block diagrams are written as `architecture-beta` and `block-beta`. An architecture id that Mermaid reads as a keyword or a side, such as `Buyer`, `in` or `title_bar`, is written with a leading underscore (`service _Buyer[Buyer]`); the parser takes it off again.
- Kanban cards are written as `id[Label]`, columns and cards indented by their depth.
- Requirement field values that hold more than words are quoted: `id: "REQ-1"`, and so is a value starting with a requirement keyword, `type: "test suite"`. `risk` and `verifyMethod` are written bare.
- A git branch name that is not a plain word, starts with a digit or `title`, or is a git graph keyword, is quoted: `branch "my feature"`, `branch "2024-fix"`, `branch "commit"`; one holding a double quote is single-quoted.
- A mindmap root built without a shape is written as a plain label.
- A block link `a --- b` is written `---`, where 0.8.0 wrote `-->`.
- `describedAs()` on a block diagram, a mindmap or a kanban board is not written: Mermaid has no `accTitle` or `accDescr` there. The SVG keeps the title and description.

### Drawings

Every SVG changes. The layouts of flowchart, state, class, ER, requirement and C4 diagrams are new, and so are the drawings of block, architecture, mindmap, journey, timeline, gantt, git and kanban diagrams. Regenerate stored SVGs and compare them by eye. The changes most likely to matter:

- **Preset colours.** Accents are reordered for colour-blind readers, and text on a coloured fill takes the theme colour that contrasts most with it (`Theme::inkOn()`). `neutral()` draws its edges in `#655e53`, which does not follow `withNodeStrokeColor()`; call `withEdgeColor(null)` to make them follow it again. `dark()` takes the default font size and spacing.
- **Requirement relationships** are labelled `<<satisfies>>`, as in Mermaid, where 0.8.0 wrote `satisfies`.
- **ER cardinalities** are crow's-foot markers instead of `||` / `o{` text.
- **Kanban cards** no longer show their id; a card shows its ticket.
- **Minimum canvases** of 420 by 260 (mindmap) and 680 by 220 (timeline) are gone: those drawings fit their content.
- **Block diagrams** follow Mermaid's grid: one row without `columns`, blocks in source order (0.8.0 swapped the first two), no id under the label.

### Builders and serialization

- `BlockDiagramBuilder::relationship()` to a group id links to the group, where 0.8.0 made a new block of that id. A block and a group may not share an id.
- `toMermaid()` throws `Exception\InvalidArgumentException` for a model Mermaid would misread, where 0.8.0 wrote it:
  - a mindmap label that reads as a shaped node, such as `f(x)`: `Cannot render mindmap to Mermaid: node label reads as a shaped node; give the node that shape.`
  - a block id that is a Mermaid keyword: `Cannot render block diagram to Mermaid: block id "end" is a Mermaid keyword.`
  - a requirement field holding a double quote where Mermaid cannot read it bare, or `direction LR` (or TB, BT, RL, in any case), which Mermaid reads as a direction (a line break already threw in 0.8.0).
- The builders reject what Mermaid would not read, where 0.8.0 accepted it: `GitGraphBuilder` a branch name with a line break or with both a double and a single quote, an empty commit id, and a merge of two branches with the same head; `RequirementDiagramBuilder::field()` a field, risk or verify method Mermaid does not read. `StateDiagramBuilder::style()` replaces a state's style instead of merging into it, and `transition('[*]', …)` means the start or the end, as in the parser.
