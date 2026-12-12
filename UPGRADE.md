# Upgrading

## From 0.8.0 to the next release

Most code written for 0.8.0 runs unchanged: new arguments come last and have defaults. This section lists what does not: one renamed argument, a few defaults, Mermaid sources that now read differently, and output that changes. The [CHANGELOG](CHANGELOG.md) has every change.

### PHP API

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

**`SequenceDiagramBuilder::autonumber()` numbers from where it is called**, as Mermaid's `autonumber`. Called before the first message, as most code does, it numbers every message as before. Called later, the messages before it are not numbered.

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

**A theme named in the source applies.** `%%{init: {"theme": "dark"}}%%` or `config: theme: dark` in the frontmatter now draws `Theme::dark()` when `toSvg()` is given no theme. To keep the 0.8.0 drawing, pass the theme: `toSvg(Theme::default())`.

**Shapes and lines Mermaid reads differently**:

- `A[(DB)]` in a flowchart is a cylinder, where 0.8.0 drew a rectangle labelled `(DB)`. Quote the label to keep the text: `A["(DB)"]`.
- A mindmap line shaped like `f(x)` or `[WIP]` is a node with a shape, as Mermaid reads it. Quote the text to keep it: `"f(x)"`.
- A mindmap Markdown string on one line is read as its text, without backticks and asterisks.
- A bare `block` header followed by a row of ids (`A B`) reads as two blocks, as in Mermaid. A source in the Atelier dialect of 0.8.0 (`block Solver [...]`, `group Core [...]`, `A -> B`, `title ...`) still reads as before.

**Sources now rejected**, each with a message that says what to write instead:

| Source | Message | Write instead |
|---|---|---|
| `autonumber 10;` | `Unsupported sequence diagram syntax: Mermaid reads no ";" right after an autonumber number: end the line there, or put a space before the ";"` | `autonumber 10` |
| `A ||--o{ B : "has" more` | `An ER relationship label is one quoted string or plain text without quotes` | `A ||--o{ B : "has more"` |
| a block declared twice | `Duplicate block id "A"` | one declaration |
| a block and a group with the same id | `Duplicate block id "A"` | two ids |

### Mermaid output

`toMermaid()` writes the form Mermaid reads, which is not always the form 0.8.0 wrote. The output reads back to the same diagram; 0.8.0 itself reads neither the frontmatter nor the `-beta` headers. Update stored snapshots:

- Titles of flowchart, state, class, ER, kanban, git graph and block diagrams are written as a frontmatter block (`---` / `title: …` / `---`). 0.8.0 wrote a `title` line, or dropped the title of state, git and block diagrams.
- Architecture and block diagrams are written as `architecture-beta` and `block-beta`. An architecture id that Mermaid reads as a keyword or a side, such as `Buyer`, `in` or `title_bar`, is written with a leading underscore (`service _Buyer[Buyer]`); the parser takes it off again.
- Kanban cards are written as `id[Label]`, columns and cards indented by their depth.
- Requirement field values that hold more than words are quoted: `id: "REQ-1"`.
- A mindmap root built without a shape is written as a plain label.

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
- `MindmapShape::fromDelimiters()` reads delimiters as Mermaid does, the opening one deciding: it returns a shape for pairs it refused with null, such as `[` closed by `)`.
- `toMermaid()` throws `Exception\InvalidArgumentException` for a model Mermaid would misread, where 0.8.0 wrote it:
  - a mindmap label that reads as a shaped node, such as `f(x)`: `Cannot render mindmap to Mermaid: node label reads as a shaped node; give the node that shape.`
  - a block id that is a Mermaid keyword: `Cannot render block diagram to Mermaid: block id "end" is a Mermaid keyword.`
  - a requirement field holding a double quote or a line break: `Cannot render requirement diagram to Mermaid: field "text" of node "a" contains a line break or a double quote.`
