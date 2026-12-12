---
order: 50
title: Mermaid
description: Parse and emit canonical Mermaid for sixteen diagram types. Each supported subset is small, exactly specified, and symmetric.
---
# Mermaid Support

`atelier/diagram` parses Mermaid grammars: `stateDiagram-v2`, `gitGraph`, `sequenceDiagram`, `flowchart` (and `graph`), `classDiagram`, `erDiagram`, `timeline`, `pie`, `gantt`, `journey`, `mindmap`, `requirementDiagram`, `kanban`, `block-beta`, `architecture-beta`, `C4Context`, `C4Container`, and `C4Component`. The bare `block` and `architecture` headers read the same grammars, and also the Atelier dialects of earlier releases when the source is written in them (see each section). Each grammar is exactly specified and symmetric: everything the parser accepts can be emitted back by the [markdown renderer](renderers.md). Venn diagrams have no text form in this package. Each grammar below builds the model its own [diagram type page](diagrams/overview.md) documents.

## Parsing

```php
use Atelier\Diagram\Diagram;

$diagram = Diagram::fromMermaid($source);   // grammar auto-detected
$svg = $diagram->toSvg();
```

`Diagram::fromMermaid()` (backed by `Parser\MermaidParser`) dispatches on the first significant line through `Parser\MermaidGrammarRegistry`: `stateDiagram-v2` or `stateDiagram` selects the state parser, `gitGraph` the git parser, `sequenceDiagram` the sequence parser, `flowchart` or `graph` the flowchart parser, `classDiagram` the class parser, `erDiagram` the ER parser, `timeline` the timeline parser, `pie` the pie parser, `gantt` the gantt parser, `journey` the journey parser, `mindmap` the mindmap parser, `requirementDiagram` the requirement parser, `kanban` the kanban parser, `block` or `block-beta` the block parser, `architecture` or `architecture-beta` the architecture parser, and `C4Context`, `C4Container`, or `C4Component` the C4 parser. Anything else throws a `ParseException` at line 1. All grammars skip blank lines and `%%` comment lines. Most grammars ignore indentation; `mindmap` and `kanban` use strict indentation because indentation is part of their structure.

Every grammar accepts only the statements documented below. Unsupported syntax raises a `ParseException` instead of being skipped, and supported models serialize back to canonical Mermaid.

## Common syntax

What surrounds a diagram body is read once, for every grammar, by `Parser\Support\Preamble`, whether the source goes through `Diagram::fromMermaid()` or straight to a grammar parser:

| Syntax | Meaning |
|---|---|
| `---` / `title: Text` / `---` | frontmatter block before the header; the `title` key sets the diagram title (mindmap and requirement diagrams have none) |
| `config:` / `  theme: dark` | in the frontmatter, the diagram's theme (see [Theme](#theme)); the `gitGraph` settings the [git graph](#git-graph-subset) reads, and the `mindmap` setting `colorBy` the [mindmap](#mindmap-subset) reads; every other `config` key, and `displayMode`, is reported as a warning |
| `%%{init: {"theme": "dark"}}%%` | init directive, single or double quotes, on one line or several; its `theme` is read like the frontmatter's, and wins over it |
| `accTitle: Text` | accessible name, emitted as the SVG `<title>` |
| `accDescr: Text` or `accDescr { ... }` | accessible description, emitted as the SVG `<desc>`; the block form keeps its line breaks |
| `%% note` | a comment, on a line of its own; inside a statement, `%%` is text |
| `A --> B;` | optional statement terminator in `flowchart`, `sequenceDiagram`, `erDiagram` and `requirementDiagram`; elsewhere `;` is text |

Line numbers in diagnostics always refer to the source as written. The accessible name and description travel with the `Diagram`: `toSvg()` writes them into the SVG, `toMermaid()` writes them back after the header, and `Diagram::describedAs(title:, description:)` sets them on a diagram built in PHP. A description on several lines is written as an `accDescr { }` block, so it cannot contain `}`; an accessible name holds one line.

## Theme

A source can set Mermaid's theme in the frontmatter or in an init directive. When both do, the directive wins, as in Mermaid. Three Mermaid themes have a preset here:

| Mermaid theme | Preset |
|---|---|
| `default` | `Theme::default()` |
| `dark` | `Theme::dark()` |
| `neutral` | `Theme::neutral()` |

`forest` and `base` have none: the diagram keeps the default theme and the setting is reported as a warning. The source theme applies when `toSvg()`, `toSvgDocument()` or `saveSvg()` is given none; a theme passed there wins. `toMermaid()` writes the theme back as `config: theme:` in the frontmatter, when it is one of those three presets.

Mermaid settings other than the theme (`themeVariables`, `look`, `flowchart`, a `%%{wrap}%%` directive) are not applied. `Diagram::tryFromMermaid()` lists each one in `ParseResult::getWarnings()` as `Ignored setting look`, in strict and lenient mode alike; a directive that cannot be read is reported and skipped, and an init directive that cannot be read drops the other init directives too, as in Mermaid. None of them fails the parse.

## Line breaks

`<br>`, `<br/>`, `<br />` and `</br>`, in any case, break a label as Mermaid breaks it. The model keeps the break as `"\n"`, the SVG draws one line per break and sizes the shape for them, and `toMermaid()` writes each one back as `<br/>`. A label built in PHP with `"\n"` is drawn and written the same way; the spaces around a break are not written, as they draw nothing, and a break at either end is an empty line.

| Grammar | Labels that break |
|---|---|
| `flowchart`, `graph` | node, link and subgraph labels |
| `sequenceDiagram` | messages, notes, participant and actor labels, the titles of `loop`, `alt`, `opt`, `par`, `critical` and `break` and of their branches |
| `stateDiagram-v2` | state descriptions, composite labels, transition labels, notes |
| `classDiagram` | relation labels |
| `erDiagram` | relationship labels |
| `timeline` | sections, time periods and events, at the exact `<br>` only, written back as `<br>`: Mermaid's timeline draws any other spelling as text |
| `mindmap` | node labels |
| `kanban` | card labels |
| `block-beta`, `block` | block, group and link labels |

Anywhere else, `<br>` stays text: titles, journey sections and tasks (Mermaid's journey draws the tag), class members, and the pie, gantt, git graph, requirement, architecture and C4 grammars.

Long labels also wrap: flowchart nodes at 200px on the default theme (`25 * spacingUnit`, as Mermaid wraps them), diamonds narrower (`16 * spacingUnit`) and never more than 2.4 times as wide as they are tall, mindmap nodes at `25 * spacingUnit`, timeline events at `24 * spacingUnit`, and sequence messages to the distance between the lifelines they join, at most `24 * spacingUnit`.

## Lenient mode

Mermaid sources often carry presentation statements: classes, inline styles, click handlers. A strict parse rejects the ones it cannot draw, like any statement outside the grammar. `strict: false` drops the presentation statements listed in the table below, such as `click` or a style statement with a property outside the supported set (the whole statement, not the one property), and `Diagram::tryFromMermaid()` lists each one in `ParseResult::getWarnings()`; the styles a grammar reads are drawn in both modes. A grammar missing from the table drops nothing:

```php
$diagram = Diagram::fromMermaid($source, strict: false);

$result = Diagram::tryFromMermaid($source, strict: false);
foreach ($result->getWarnings() as $warning) {
    echo ParserDiagnosticFormatter::format($warning);   // Ignored presentation statement [parser.ignored_statement] at line 6
}
```

| Grammar | Dropped in lenient mode |
|---|---|
| `flowchart`, `graph` | `click`, `direction` inside a subgraph, and a `classDef`, `class`, `style` or `linkStyle` that a strict parse rejects: a property outside the [supported set](#flowchart-subset), a link that does not exist |
| `gantt` | `click`, `topAxis`, and a `todayMarker` other than `off` |
| `stateDiagram-v2`, `erDiagram` | a `classDef`, `class` or `style` that a strict parse rejects, and the `:::name` of a statement it rejects |
| `block-beta`, `block` | a `classDef`, `class` or `style` that a strict parse rejects |
| `classDiagram` | `click`, `link`, `callback`, a `classDef`, `cssClass` or `style` that a strict parse rejects, and the `:::name` of a statement it rejects |
| `sequenceDiagram` | `link`, `links`, `properties` |
| `C4Context`, `C4Container`, `C4Component` | `Update*()` macros |

Only presentation is dropped. A statement that would change the structure of the diagram still fails, in either mode.

## State diagram subset

Header: `stateDiagram-v2` (or `stateDiagram`). Then, in any order:

| Statement | Meaning |
|---|---|
| `direction TB` / `LR` / `BT` / `RL` | flow direction (TB is the default); also valid inside a composite |
| `A --> B` | transition; endpoints are auto-declared |
| `A --> B : label` | labeled transition (label must be non-empty) |
| `[*] --> A` | transition from the initial pseudo-state |
| `A --> [*]` | transition to the final pseudo-state |
| `state "Long label" as A` | declare a state with a display label |
| `state A` | declare a state |
| `A : description` | set/override the label of A |
| `state A {` ... `}` | composite state holding a diagram of its own; `state "Label" as A {` adds a label; nesting is supported |
| `state A <<choice>>` / `<<fork>>` / `<<join>>` | routing pseudo-state |
| `note right of A: text` / `note left of A: text` | note beside a state |
| `note right of A` ... `end note` | multi-line note |
| `classDef hot fill:#fee2e2` | class definition |
| `class A,B hot` / `A --> B:::hot` | gives states a class; `:::` works on a transition only |
| `style A,B fill:#fee2e2` | style of states, on top of their classes; a later `style` of the same state replaces it |

State ids match `[A-Za-z_][A-Za-z0-9_]*`. A state id belongs to one scope: a transition that names a state declared inside another composite is a semantic error. Concurrency regions (`--`) are rejected, never skipped.

Styles take the properties of the [flowchart](#flowchart-subset), and a state takes its classes, then its `style`, as in a flowchart. Mermaid reads them only at the top level, so `classDef`, `class`, `style` and `:::` inside a composite are rejected, and so are a `default` class, a class on `[*]`, a `:::` on a state written alone, a style of a composite state and a style of a state that does not exist. The canonical output writes the styles after the structure.

## Git graph subset

Header: `gitGraph` or `gitGraph:`, optionally suffixed `LR:`, `TB:` or `BT:` (LR is the default; `BT` runs the commits upwards). Then:

| Statement | Meaning |
|---|---|
| `commit` | commit on the current branch, auto-generated id |
| `commit id: "x"` | commit with an explicit id |
| `commit tag: "v1"` | commit with a tag |
| `commit type: HIGHLIGHT` | commit drawn as `NORMAL`, `REVERSE` or `HIGHLIGHT` |
| `commit msg: "Fix login"` | commit with a message, kept and written back but not drawn, as in Mermaid (`id`, `msg`, `tag` and `type` combine, in any order, each at most once) |
| `cherry-pick id: "x"` | copy of a commit of another branch, with an optional `tag`; a merge commit is copied with `parent: "y"`, one of its parents |
| `branch <name>` | create a branch at the current tip and check it out |
| `branch <name> order: 2` | the same, its lane sorted by `order` as in Mermaid: a branch without one, or with `order: 0`, keeps its place after the first |
| `checkout <name>` / `switch <name>` | switch the current branch |
| `merge <name>` | merge the named branch into the current one, with the optional `id`, `tag` and `type` of a commit |

Branch names are whitespace-free tokens. A title is read from the frontmatter, and four `gitGraph` settings from the frontmatter's `config:` or an init directive: `mainBranchName`, `mainBranchOrder`, `showBranches` and `showCommitLabel`; the others (`rotateCommitLabel`, `parallelCommits`...) are reported as ignored, and so are `gitGraph` settings given to another diagram (`Ignored setting gitGraph`). A commit id is written once: Mermaid replaces a commit whose id comes again, this parser rejects it.

## Sequence diagram subset

Header: `sequenceDiagram`. Then:

| Statement | Meaning |
|---|---|
| `title Text` | optional title |
| `autonumber` / `autonumber off` / `autonumber 10 5` | number the messages that follow, stop, or restart at 10 counting by 5 (a start alone counts by 1); every message counts, numbered or not. As in Mermaid, a `;` right after the number is an error: `autonumber 10;` is rejected, `autonumber 10 ;` is read |
| `participant A` / `actor A` | declare a participant drawn as a box, or as a person |
| `participant A as Alice` | declare with a display label (`actor` too) |
| `A->>B: label` / `A-->>B: label` | message / dashed reply; endpoints are auto-declared |
| `A->B: label` / `A-->B: label` | line without arrowhead |
| `A-xB: label` / `A--xB: label` | lost message, cross at the end |
| `A-)B: label` / `A--)B: label` | asynchronous message, open arrowhead |
| `A->>+B: label` / `B-->>-A: label` | `+` activates the receiver, `-` deactivates the sender; an activation does not stack, so `+` on a participant already active is rejected |
| `activate A` / `deactivate A` | activation span on a participant lifeline |
| `loop Label` ... `end` | block spanning messages; blocks nest |
| `alt Label` / `else Label` ... `end` | alternatives |
| `opt Label` ... `end` | optional block |
| `par Label` / `and Label` ... `end` | parallel branches |
| `critical Label` / `option Label` ... `end` | critical region and its options |
| `break Label` ... `end` | break out of the flow |
| `rect rgb(191, 223, 255)` ... `end` | background highlight behind a run of messages |
| `Note over A: text` / `Note over A,B: text` | note over one participant, or spanning two |
| `Note left of A: text` / `Note right of A: text` | note beside a lifeline |

Participant ids match `[A-Za-z_][A-Za-z0-9_]*`. Every block must hold at least one message, and so must each branch. Participant creation and destruction and `box` groups are rejected.

## Flowchart subset

Header: `flowchart` or `graph`, followed by `TD`, `TB`, `LR`, `BT` or `RL` (top to bottom when left out). Then:

| Statement | Meaning |
|---|---|
| `A[Label]` | rectangle; `A` alone declares a rectangle labelled with its id |
| `A(Label)` / `A([Label])` / `A[[Label]]` | rounded, stadium, subroutine |
| `A[(Label)]` / `A((Label))` | cylinder, circle |
| `A{Label}` / `A{{Label}}` | diamond, hexagon |
| `A["Label with (brackets)"]` | quoted label, for text that holds syntax characters; `#quot;` stands for a double quote |
| `A --> B` / `A --- B` / `A --x B` | solid link with an arrow, a plain end, a cross |
| `A -.-> B` / `A -.- B` / `A -.-x B` | dotted link |
| `A ==> B` / `A === B` / `A ==x B` | thick link |
| `A -->\|label\| B` / `A -- label --> B` | labeled link, in either spelling |
| `A --> B --> C` | chain: one edge per hop |
| `A & B --> C & D` | group: one edge per pair |
| `subgraph id [Label]` ... `end` | node cluster; nesting is supported; `subgraph Title` generates the id |
| `title Text` | title, read for compatibility; the canonical form is frontmatter |
| `classDef warn fill:#fde68a,stroke:#b45309` | class definition; `classDef a,b ...` defines several, and `default` applies to every node |
| `class A,B warn` / `A:::warn` | gives nodes or subgraphs a class; a class with no `classDef` is kept and draws nothing |
| `style A fill:#fde68a` | style of one node or subgraph, on top of its classes |
| `linkStyle 0,2 stroke:#e11d48` / `linkStyle default stroke:#94a3b8` | style of links, counted from 0 in source order, on top of the default |

Node ids match `[A-Za-z_][A-Za-z0-9_]*`, except the words Mermaid reads as keywords (`class`, `classDef`, `end`, `flowchart`, `graph`, `interpolate`, `linkStyle`, `style`, `subgraph`), which no node or class may take. A shape written inside a link declares the node (`A[Start] --> B{Ready?}`). Slanted shapes (`[/x/]`), the `@{ shape: ... }` form, bidirectional and circle-ended links, and markdown labels are rejected; `click` is rejected too, or dropped in [lenient mode](#lenient-mode).

A style takes `fill`, `stroke`, `stroke-width`, `stroke-dasharray`, `color` (the text) and `font-weight`; a colour is a `#hex` or a name. A node takes the `default` class, then its classes in the order it was given them, so the last one wins, then its own `style`. A `classDef` or `style` written twice keeps the properties of both. Another property, or a colour such as `rgb(…)`, is rejected, or the whole statement dropped in lenient mode. The canonical output writes the styles after the structure, the `class` lines in each element's own order, and one `linkStyle` per edge.

## Class diagram subset

Header: `classDiagram`. Then:

| Statement | Meaning |
|---|---|
| `class User` | declare a class |
| `class User {` ... `}` | declare a class with one member per line |
| `User : +id int` | add a member row; class is auto-declared if needed |
| `<<interface>> User` | stereotype; also a `<<interface>>` line inside the class block |
| `User --> Order` | association; endpoints are auto-declared |
| `Dog --\|> Animal` / `Animal <\|-- Dog` | inheritance |
| `Circle ..\|> Shape` / `Shape <\|.. Circle` | realization |
| `OrderLine --* Order` / `Order *-- OrderLine` | composition |
| `Player --o Team` / `Team o-- Player` | aggregation |
| `Order ..> Clock` / `Clock <.. Order` | dependency |
| `A -- B` / `A .. B` | solid and dashed link |
| `Order "1" --> "0..*" Item : holds` | multiplicities and a label |
| `cssClass "Order,Item" hot` / `class Order:::hot` | gives classes a style class |
| `classDef hot fill:#fee2e2` | style class definition; `classDef a,b ...` defines several, and `default` applies to every class |
| `style Order fill:#fee2e2` | style of one class, on top of its style classes |

Class ids match `[A-Za-z_][A-Za-z0-9_]*`. The marker may sit on either side; the canonical output writes it on the target. Namespaces, generics (`List~T~`), notes and visibility parsing are outside the grammar.

Styles take the properties of the [flowchart](#flowchart-subset). Mermaid applies each style statement once, to the classes that exist when it reads it, and applies the style classes in the order they were defined, so the one defined last wins, then the `style`. A statement Mermaid would draw otherwise is rejected: a `cssClass` or `style` naming a class declared below it, a style class given below its `classDef`, a class declared below `classDef default`, a `classDef` defined again below another one or below a `style` it would override, and a `classDef` name found inside another class name (Mermaid matches `hot` in `hotter`, and `de` in `default`). Mermaid also reads no hyphen in the first property, so a style starts with `fill`, `stroke` or `color`. The canonical output writes the `cssClass` lines, then the `classDef` lines in the order they were defined, then the `style` lines.

## ER diagram subset

Header: `erDiagram`. Then:

| Statement | Meaning |
|---|---|
| `CUSTOMER \|\|--o{ ORDER : places` | identifying relationship with a cardinality on each side and an optional label |
| `ORDER }\|..\|{ ITEM : "is made of"` | non-identifying relationship (`..`), quoted label |
| `ORDER {` ... `}` | entity block |
| `ORDER` | entity without attributes |
| `int id` | attribute row (`type name`) inside an entity block |
| `int id PK` / `int ref FK, UK` | key markers |
| `int id PK "surrogate key"` | comment |
| `classDef hot,warm fill:#fee2e2` | class definition; `default` applies to every entity |
| `class ORDER,ITEM hot,new` / `ORDER:::hot` | gives entities classes; `:::` also works on an entity block and on either end of a relationship |
| `style ORDER fill:#fee2e2` | style of entities, on top of their classes |

Cardinality tokens are written per side, as in Mermaid: `\|o` / `o\|` (zero or one), `\|\|` (exactly one), `}o` / `o{` (zero or more), and `}\|` / `\|{` (one or more). The mirrored spelling of earlier versions (`o{` on the left) still parses, and the canonical output is Mermaid's. Entity ids match `[A-Za-z_][A-Za-z0-9_-]*`. Quoted attribute names, composite attributes and entity aliases are outside the grammar.

Styles take the properties of the [flowchart](#flowchart-subset) and cascade as in a flowchart. Mermaid styles only an entity declared above the statement, and reads no dot in a style, so a `class` or `style` before its entity and a value such as `1.5px` are rejected, and so is a class name its lexer reads as a keyword (`one`, `many`, `to`, `end`, `style`, `class`, `classDef`, `subgraph`, or a name starting `u-`). A filled entity has its header filled too. The canonical output writes the styles after the structure.

## Timeline subset

Header: `timeline`. Then:

| Statement | Meaning |
|---|---|
| `title Product launch` | optional title |
| `section Discovery` | starts a named horizontal lane; optional |
| `2026-01 : Research complete` | a time period, then its event |
| `2026-02 : Prototype review : Pricing set` | several events for one period |
| `: Docs published` | continuation: one more event for the period above |

Time periods are free-text labels: they are shown as written, in source order. A colon followed by a space separates a period from its events, so a period holds no colon (nor `#`, which opens a comment in Mermaid), while an event may hold one that no space follows: `Morning : Standup at 10:30`. A timeline without `section` lines is a single unnamed lane. Versions up to 0.8 read each line as `Label : date`, the reverse of Mermaid; swap the two sides when upgrading.

## Pie chart subset

Header: `pie`, optionally followed by `showData`, then optionally by `title Text` on the same line. Then:

| Statement | Meaning |
|---|---|
| `title Where the build time goes` | optional title |
| `"Tests" : 42` / `'Docs' : 10.5` | a slice: its label in double or single quotes, a colon, and its value |

A value is written as Mermaid reads it: `42`, `0` or `42.5`, never `.5` or `1e3`; a value below zero is rejected, and so are a label used twice and a chart whose values are all zero. `showData` puts each value next to its label in the legend. The canonical output writes the title on its own line and the labels in double quotes, so a label holding one is rejected.

## Gantt chart subset

Header: `gantt`. Keywords read in any case. Then:

| Statement | Meaning |
|---|---|
| `title Release plan` | optional title |
| `dateFormat YYYY-MM-DD HH:mm` | how dates are written: the dayjs tokens `YYYY`, `MM`, `M`, `DD`, `D`, `HH`, `H`, `mm`, `m`, `ss`, `s`, `SSS`, read as dayjs reads them; it applies to every task, wherever it is written. Without it, as in Mermaid, a start is read as `YYYY-MM-DD` and an end cannot be a date |
| `axisFormat %b %d` | how the axis writes a date: `%Y %y %m %B %b %d %e %j %a %A %H %I %p %M %S %L %%`, each with an optional `-`, `_` or `0` |
| `tickInterval 1week` | one tick every interval: a count of `millisecond`, `second`, `minute`, `hour`, `day`, `week` or `month`, after one space and with none after it |
| `todayMarker off` | read, and left out of the output: no today line is ever drawn |
| `section Build` | starts a section; tasks before any section form an unnamed one |
| `API : crit, api, after proto, 3w` | a task: a label, a colon, tags, then the end; the start and the end; or the id, the start and the end |

Tags are `active`, `done`, `crit` and `milestone`. A start is a date or `after a b`; an end is a date, a duration (`ms`, `s`, `m`, `h`, `d`, `w`, `M`, `y`, such as `1.5h`), or `until a b`. A task written with its end only starts when the task before it ends, and a task without an id is known as `task1`, `task2` and so on, counting only such tasks. Tasks are placed in passes as Mermaid places them, so a reference to a task further down is found, and a cycle is rejected at its line. `excludes`, `includes`, `weekend`, `weekday`, `inclusiveEndDates` and the `vert` tag move dates and are rejected, as are a date Mermaid would read only through its loose fallback, a year before 0100, a duration ending past the year 275760, a reference to an unknown task, a label Mermaid reads as a comment (`%` first or second) and an HTML entity such as `#35;`. The canonical output writes the title, the formats, then each section and its tasks with `Label : items`; a label holding a colon or an entity, or starting as a gantt statement or comment, is rejected.

## Journey diagram subset

Header: `journey`. Then:

| Statement | Meaning |
|---|---|
| `title Text` | optional title |
| `section Browse` | start a section lane |
| `Open product page: 5: Customer` | task with score and actor |
| `Enter card: 3: Customer, PSP` | task with multiple actors |

Scores must be integers from 1 to 5. Tasks must belong to a section and must declare at least one actor. The layout renders score as a badge/intensity, not as a chart axis.

## Mindmap subset

Header: `mindmap`. Then:

| Statement | Meaning |
|---|---|
| `Atelier` / `root((Atelier))` | the single root node, the least indented line |
| `  Layout` | child of the closest node above that sits further left |
| `  id[Square]` / `id(Rounded)` / `id((Circle))` / `id))Bang((` / `id)Cloud(` / `id{{Hexagon}}` | shaped node; as in Mermaid, the opening delimiter decides, and `(` closed by anything but `)` is a cloud |
| `  ::icon(fa fa-book)` / `  :::urgent large` | icon or classes of the node above; written back, not drawn |
| `  id["Mermaid (in, out)"]` | quoted label, for text holding brackets |
| `` id["`**Bold** text`"] `` | Markdown string on one line, read as its text: `Bold text`; written back plainly |

Indentation is relative, in spaces. A shaped node keeps its written id, and a plain one gets a generated id. A Markdown string over several lines, and multiple roots, are rejected. The `mindmap` setting `colorBy: depth`, from the frontmatter's `config:` or an init directive, colors the nodes by depth rather than by top-level branch, as in Mermaid, and is written back to the frontmatter.

## Requirement diagram subset

Header: `requirementDiagram`. Then:

| Statement | Meaning |
|---|---|
| `requirement checkout {` ... `}` | requirement node block |
| `element cart {` ... `}` | element node block |
| `id: "REQ-1"` / `risk: high` | key/value field inside a node block, the value bare or in double quotes |
| `cart - satisfies -> checkout` | typed relationship |

Relationship kinds are validated: `contains`, `copies`, `derives`, `satisfies`, `verifies`, `refines`, and `traces`. A value holding more than letters, digits, spaces, `_` and `.` is written in double quotes, which is how Mermaid reads it. Full SysML requirement semantics, nested packages, and generated ids are outside the subset.

## Kanban subset

Header: `kanban`. Then:

| Statement | Meaning |
|---|---|
| `todo[Todo]` | column, at the shallowest indentation |
| `    docs[Write the docs]` | card: any line indented deeper than its column |
| `[In progress]` / `Review the parser` | item without an id; it gets `column1`, `card1`, and so on |
| `id3[Update]@{ ticket: MC-2037, assigned: 'knsv', priority: 'High' }` | card metadata |
| `title Delivery board` | title, read for compatibility; the canonical form is frontmatter |
| `todo [Todo]` | spelling of earlier versions, still read |

Columns and cards render in source order. Ids match `[A-Za-z_][A-Za-z0-9_-]*`; labels are bracket text and cannot contain `]`. Indentation uses spaces. Metadata keys other than `ticket`, `assigned` and `priority` are rejected.

## Block diagram subset

Two grammars, one model.

`block-beta` is the Mermaid grammar and the form `toMermaid()` writes. It is read under the bare `block` header too:

| Statement | Meaning |
|---|---|
| `Solver` / `Solver["Layout solver"]` / `Solver[Solver]` | block declaration; several may share a line |
| `block:Core` ... `end` / `block:Core["Core"]` / `block:Core["Core"]:2` | one-level group, spanning two columns with `:2` after the label (Mermaid rejects `block:Core:2["Core"]`); its label shows when it differs from its id |
| `Solver --> Grid` / `Solver --- Grid` | relationship, kept in the order written |
| `Solver -- "measures" --> Text` | labeled relationship |
| `columns 3` / `space` / `space:2` / `Grid:2` | the grid, laid out as Mermaid lays it out: `columns` of the diagram or of the group it stands in (one row without it), empty cells, and a block spanning two columns |
| `classDef hot fill:#fee2e2` | class definition |
| `class Solver,Grid hot` | gives blocks a class |
| `style Solver fill:#fee2e2` | style of one block, on top of its classes; a later `style` of the same block replaces it |

The title travels in a frontmatter block. Block and group ids match `[A-Za-z_][A-Za-z0-9_]*`; labels are written in double quotes and cannot contain one. Shapes other than the rectangle, anonymous or nested `block` groups, and block arrows are rejected.

Styles take the properties of the [flowchart](#flowchart-subset), and a block takes its classes, then its `style`. Mermaid styles only a block declared above the statement and draws a group's classes over its style, so a `class` or `style` before its block and a style of a group are rejected, and so is a `default` class, which Mermaid gives only to the blocks with no class. The canonical output writes the styles after the structure.

`block` with these statements is the Atelier dialect of earlier releases, still read:

| Statement | Meaning |
|---|---|
| `title Layout kernel` | optional title |
| `block Solver [LayoutSolver]` | block declaration |
| `group Primitives [Primitives]` ... `end` | one-level cluster |
| `Solver -> Text : measures` | directed relationship with optional label |

## Architecture subset

Two grammars, one model.

`architecture-beta` is the Mermaid grammar and the form `toMermaid()` writes. Recent Mermaid versions accept the bare `architecture` header for it too, so a source under that header is read as Mermaid as soon as it declares a `service`:

| Statement | Meaning |
|---|---|
| `title Checkout platform` | optional title |
| `group api(cloud)[API]` | group; icon and label are optional |
| `service db(database)[Database] in api` | node, optionally in a group; the icon picks the kind |
| `service db(database)["Orders DB (pg)"]` | quoted label, for text holding more than words |
| `db:L -- R:server` | relationship without arrowhead, leaving `db` by its left side and entering `server` by its right: `server` sits left of `db` |
| `db:L --> R:server` / `db:L <-- R:server` / `db:L <--> R:server` | arrowhead at `server`, at `db`, or at both |
| `db:L -[reads]-> R:server` | labeled relationship |

Icons map to node kinds: `database` and `disk` to database, `server` and `container` to container, `cloud` and `system` to system, `internet` and `external` to external, `queue` to queue, `user` and `person` to person, anything else to component. On the way out the kinds become `database`, `server`, `cloud`, `internet`, `queue` and `user`, and a component has no icon. Edge sides and arrowheads are kept and written back; they place the services as Mermaid places them (`a:R -- L:b` puts `b` right of `a`, `a:B -- T:b` below it), and an edge built without sides is written, and placed, as `from:R --> L:to`. `{group}` after an id is read and dropped: the edge ends at the service. Nodes outside any group are written before the groups. Nested groups (`in` on a group), `junction` and `align` are rejected.

`architecture` with these statements is the Atelier dialect of earlier releases, still read:

| Statement | Meaning |
|---|---|
| `title Checkout platform` | optional title |
| `group Web [Web tier]` | start a group lane; subsequent nodes belong to it |
| `component App [Frontend app]` | node declaration in the current group, by kind name |
| `App -> Api : calls` | directed relationship with optional label |

Group and node ids match `[A-Za-z_][A-Za-z0-9_]*`. An id Mermaid cannot read (one that opens with `L`, `R`, `T`, `B` or `title`, or a keyword) is written with a leading underscore. Labels cannot contain brackets or double quotes.

## C4 subset

Headers: `C4Context`, `C4Container`, or `C4Component`. Then:

| Statement | Meaning |
|---|---|
| `title Shop platform` | optional title |
| `Person(buyer, "Buyer")` | person |
| `Person_Ext(auditor, "Auditor", "Reviews exports")` | external person with optional description |
| `System(shop, "Shop Platform")` | software system |
| `System_Ext(stripe, "Stripe", "Payment provider")` | external system |
| `System_Boundary(shop, "Shop Platform") {` ... `}` | one-level boundary; `Container_Boundary` and `Boundary` too, each drawn with its type under the label |
| `Container(web, "Web App", "Symfony", "Checkout UI")` | container with optional technology and description |
| `ContainerDb(db, "Orders DB", "PostgreSQL")` | container database |
| `Component(api, "Orders", "PHP")` | component |
| `ComponentDb(store, "Order Store", "PostgreSQL")` | component database |
| `Rel(web, api, "calls", "HTTPS")` | directed relationship with optional technology |

Element and boundary ids match `[A-Za-z_][A-Za-z0-9_]*`. Text fields are quoted, cannot contain quotes or newlines, and are emitted canonically by `toMermaid()`. The supported subset does not include nested boundaries, deployment nodes, dynamic views, sprites, tags, links, styling macros, layout directives, or macros outside the subset above.

## Debugging

Every violation throws `Exception\ParseException`, never a silent skip. The exception message names the problem and carries the position:

```php
use Atelier\Diagram\Exception\ParseException;

try {
    Diagram::fromMermaid($source);
} catch (ParseException $e) {
    $e->getMessage();     // 'A cherry-pick names the commit it copies with id: "..." at line 4: "cherry-pick"'
    $e->getLineNumber();  // 4 (1-based, counted in the raw input)
    $e->getSourceLine();  // 'cherry-pick'
    $e->getDiagnostic()->code;             // 'parser.syntax_error'
    $e->getDiagnostic()->span->startLine;  // 4
}
```

The message says what to write instead when it can:

- **A common mistake** names the fix: `A -> B` in a flowchart or state diagram ("a link takes two dashes"), and a feature Mermaid has but this package does not read is named as such (`box` groups, `@{ shape: … }`, `excludes`, the `vert` tag…).
- **A presentation statement** that a strict parse rejects (`classDef default` in a state diagram, `click`, a style outside the supported set) ends with "parse with strict: false to drop it".
- **An unknown header** suggests the closest one (`sequence` → `sequenceDiagram`, `flowChart` → `flowchart`), and a Mermaid diagram type this package does not read (`quadrantChart`, `xychart-beta`, `C4Dynamic`…) is named as such.

Two error classes share this shape:

- **Syntax errors**: a line the grammar does not accept.
- **Semantic errors**: a line the builder rejects (`merge` of an unknown branch, duplicate commit id, transition out of `[*]` final). The builder's `InvalidDiagramException` is wrapped in a `ParseException` carrying the offending line, with the original as `previous`. End-of-source validation reports the most specific known line when the parser tracks one, such as an empty timeline/journey section; otherwise it falls back to the header line.

`ParseException::getDiagnostic()` is the structured form for tooling. It
contains the human message without location suffix, a stable optional code, a
1-based, end-exclusive source span, and a short source excerpt when the parser
knows the offending line. `Parser\Support\ParserDiagnosticCode` is the source
of truth for known parser codes; it includes header errors, unsupported syntax,
semantic builder failures, empty labels/blocks/branches, indentation errors,
branch context errors, and unclosed block spans. The text message remains the
compatibility surface; structured diagnostics are suitable for CLI and editor output.

For human-facing tools, `Parser\Support\ParserDiagnosticFormatter` renders the
same diagnostic as a compact code frame:

```php
use Atelier\Diagram\Parser\MermaidParser;
use Atelier\Diagram\Parser\Support\ParserDiagnosticFormatter;

echo ParserDiagnosticFormatter::format($exception->getDiagnostic());

$result = (new MermaidParser())->tryParse($source);
if (null !== $result->getDiagnostic()) {
    echo ParserDiagnosticFormatter::format($result->getDiagnostic());
}
```

`Diagram::tryFromMermaid()` offers the same non-throwing shape at the facade
level. On success, `ParseResult::getModel()` is a wrapped `Diagram`; on failure,
it is `null` and `getDiagnostic()` / `getException()` expose the parse failure.

The parser bounds untrusted input before any line-level work: by default the
source is capped at **1,000,000 bytes** (`DEFAULT_MAX_SOURCE_BYTES`) and any
single raw line at **16,384 bytes** (`DEFAULT_MAX_LINE_BYTES`). These limits
are the first-line defense against oversized or pathological input and are
configurable through `ParserInputLimits`:

```php
use Atelier\Diagram\Parser\MermaidParser;
use Atelier\Diagram\Parser\Support\ParserInputLimits;

$diagram = Diagram::fromMermaid($source, new ParserInputLimits(
    maxSourceBytes: 250_000,
    maxLineBytes: 8_192,
));

$parser = new MermaidParser(limits: new ParserInputLimits(
    maxSourceBytes: 250_000,
    maxLineBytes: 8_192,
));

$diagram = $parser->parse($source);

// Per-call limits override constructor limits.
$diagram = $parser->parse($source, new ParserInputLimits(maxSourceBytes: 1_000_000));
```

Oversized payloads fail with `parser.source_too_large`; oversized raw lines
fail with `parser.line_too_long`.

## Round-trip guarantees

The parser and the markdown renderer are inverses over each grammar:

- `parse(renderMermaid($model))` yields a model that renders byte-identical SVG to `$model`, except for the git legend flag, which the grammar has no statement for and the renderer drops.
- The canonical form is Mermaid that Mermaid reads: `tools/mermaid` parses every canonical fixture and every Mermaid block of these docs with Mermaid itself, and CI runs it.
- `renderMermaid(parse($text))` is canonical: parsing the result and rendering again returns the same string. Equivalent spellings normalize (`A : d` → `state "d" as A`, `switch` → `checkout`, attribute order `id`, `tag`, then `type`, `Animal <|-- Dog` → `Dog --|> Animal`, `A -- yes --> B` → `A -->|yes| B`, `A->>+B` → `activate B`); the user's original formatting is left behind.
- Titles are serialized for every type that has one: as a `title` statement where Mermaid has it (sequence, timeline, pie, gantt, journey, C4, architecture), in a frontmatter block otherwise (flowchart, state, class, ER, kanban, git graph, block).
- Auto-generated commit ids are deterministic and omitted on rendering, so they survive any number of round-trips.
- Auto-declared participants, flow nodes, and classes are serialized explicitly, so the canonical form is stable.
- Sequence blocks at any depth, activations and notes, composite states, and nested flowchart subgraphs are serialized canonically.
- An accessible name and description read from `accTitle` / `accDescr` are written back by `Diagram::toMermaid()`.
