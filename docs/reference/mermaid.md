---
order: 50
title: Mermaid reference
description: How Diagram::fromMermaid() detects a grammar and reads the frontmatter, directives, accessibility statements and line breaks; lenient mode, diagnostics, limits, round-trip, and a compatibility matrix per grammar.
---
# Mermaid reference

`Diagram::fromMermaid()` reads sixteen of Mermaid's diagram types. Each type page owns its grammar, in its "Mermaid syntax" section. This page covers what all grammars share, and how close each one is to Mermaid.

- [Compatibility matrix](#compatibility-matrix)
- [Detection](#detection)
- [Common syntax](#common-syntax)
- [Theme](#theme)
- [Line breaks](#line-breaks)
- [Lenient mode](#lenient-mode)
- [Diagnostics](#diagnostics)
- [Input limits](#input-limits)
- [Round-trip guarantees](#round-trip-guarantees)

New to this package with Mermaid sources in hand? Start with [Coming from Mermaid](../coming-from-mermaid.md).

## Compatibility matrix

The parser tests run every example of Mermaid's syntax pages (Mermaid 12.4.1, 379 examples) through `Diagram::fromMermaid()`. "Read" examples parse as written and write back the same diagram; "lenient" ones parse with `strict: false`, which drops presentation statements; "rejected" ones fail in both modes, at a line and with a message the tests pin down.

| Grammar | Header | Read | Lenient | Rejected | Main features not supported |
|---|---|---|---|---|---|
| [Flowchart](../diagrams/flowchart.md#mermaid-syntax) | `flowchart`, `graph` | 44 | 4 | 68 | `@{ shape: … }` (50 of the rejected examples), Markdown strings, slanted, asymmetric and double-circle shapes, circle-ended, two-headed and invisible links, edge ids |
| [State](../diagrams/state-diagram.md#mermaid-syntax) | `stateDiagram-v2`, `stateDiagram` | 16 | 3 | 3 | concurrency regions (`--`), a state id alone on a line, a `%%` comment after a statement |
| [Sequence](../diagrams/sequence-diagram.md#mermaid-syntax) | `sequenceDiagram` | 22 | 2 | 14 | participant types (`@{ "type": … }`), `create` / `destroy`, `box`, central connections |
| [Class](../diagrams/class-diagram.md#mermaid-syntax) | `classDiagram`, `classDiagram-v2` | 20 | 3 | 15 | namespaces, notes, generics, class labels, lollipop interfaces, `direction` |
| [ER](../diagrams/er-diagram.md#mermaid-syntax) | `erDiagram` | 10 | 0 | 15 | word cardinalities (`one to many`), entity aliases, quoted entity names, a relationship without spaces, `direction`, subgraphs |
| [Requirement](../diagrams/requirement-diagram.md#mermaid-syntax) | `requirementDiagram` | 1 | 0 | 8 | requirement subtypes (`functionalRequirement`…), quoted names, styles, `direction` |
| [C4](../diagrams/c4-diagram.md#mermaid-syntax) | `C4Context`, `C4Container`, `C4Component` | 0 | 0 | 6 | `Enterprise_Boundary`, `ContainerDb_Ext` and the other macros not read, `Rel_Back` and the other directed relations, `C4Dynamic`, `C4Deployment` |
| [Architecture](../diagrams/architecture-diagram.md#mermaid-syntax) | `architecture-beta`, `architecture` | 2 | 0 | 4 | `junction`, `align` |
| [Block](../diagrams/block-diagram.md#mermaid-syntax) | `block-beta`, `block` | 9 | 3 | 18 | shapes other than the rectangle, block arrows, anonymous groups |
| [Gantt](../diagrams/gantt-chart.md#mermaid-syntax) | `gantt` | 4 | 0 | 7 | `excludes`, `includes`, `weekend`, `weekday`, `inclusiveEndDates`, date formats without a full date |
| [Timeline](../diagrams/timeline-diagram.md#mermaid-syntax) | `timeline` | 13 | 0 | 1 | a direction after the header |
| [Git graph](../diagrams/git-graph.md#mermaid-syntax) | `gitGraph` | 34 | 0 | 1 | a commit id used twice |
| [Journey](../diagrams/journey-diagram.md#mermaid-syntax) | `journey` | 1 | 0 | 0 | |
| [Pie](../diagrams/pie-chart.md#mermaid-syntax) | `pie` | 2 | 0 | 0 | |
| [Mindmap](../diagrams/mindmap-diagram.md#mermaid-syntax) | `mindmap` | 14 | 0 | 1 | a Markdown string over several lines |
| [Kanban](../diagrams/kanban-diagram.md#mermaid-syntax) | `kanban` | 2 | 0 | 1 | a card id used twice |
| [Venn](../diagrams/venn-diagram.md#mermaid-syntax) | none | 0 | 0 | 8 | Mermaid's `venn-beta`: Venn diagrams are built in PHP only |

Mermaid types with no grammar here (`quadrantChart`, `xychart-beta`, `sankey-beta`, `packet-beta`, `radar-beta`, `treemap-beta`…) fail at the header with `Mermaid "…" diagrams are not supported`. The [Lenient mode](#lenient-mode) table lists what `strict: false` drops, per grammar.

The examples and their expected results are in `tests/Parser/Fixtures/mermaid/docs`. Every `mermaid` block of this documentation is also checked with Mermaid itself (`composer mermaid`).

## Detection

```php
use Atelier\Diagram\Diagram;

$diagram = Diagram::fromMermaid($source);   // the grammar is detected
```

The first significant line names the grammar: the line after the frontmatter, blank lines, `%%` comments and directives. A directive may share the header's line: `%%{init: {"theme": "dark"}}%% flowchart TD`.

| Header | Grammar |
|---|---|
| `flowchart`, `graph` | [flowchart](../diagrams/flowchart.md) |
| `stateDiagram-v2`, `stateDiagram` | [state](../diagrams/state-diagram.md) |
| `sequenceDiagram` | [sequence](../diagrams/sequence-diagram.md) |
| `classDiagram`, `classDiagram-v2` | [class](../diagrams/class-diagram.md) |
| `erDiagram` | [ER](../diagrams/er-diagram.md) |
| `requirementDiagram` | [requirement](../diagrams/requirement-diagram.md) |
| `C4Context`, `C4Container`, `C4Component` | [C4](../diagrams/c4-diagram.md) |
| `architecture-beta`, `architecture` | [architecture](../diagrams/architecture-diagram.md) |
| `block-beta`, `block` | [block](../diagrams/block-diagram.md) |
| `gantt` | [gantt](../diagrams/gantt-chart.md) |
| `timeline` | [timeline](../diagrams/timeline-diagram.md) |
| `gitGraph` | [git graph](../diagrams/git-graph.md) |
| `journey` | [journey](../diagrams/journey-diagram.md) |
| `pie` | [pie](../diagrams/pie-chart.md) |
| `mindmap` | [mindmap](../diagrams/mindmap-diagram.md) |
| `kanban` | [kanban](../diagrams/kanban-diagram.md) |

Any other header fails at line 1 with `parser.unknown_header`:

- a near miss names the closest header: `Unknown diagram header "sequence", did you mean "sequenceDiagram"?`;
- a Mermaid type this package does not read is named as such: `Mermaid "quadrantChart" diagrams are not supported, expected …`;
- a source with nothing but comments fails with `Cannot detect the diagram type of empty input` (`parser.empty_input`).

Blank lines and `%%` comment lines are skipped. Indentation is free, except in mindmaps and kanban boards, where it is the structure: spaces only, no tabs.

Under the bare `architecture` and `block` headers, the parser also reads the Atelier dialects of earlier releases; see those pages.

## Common syntax

What surrounds a diagram body is read the same way for every grammar, whether the source goes through `Diagram::fromMermaid()` or straight to a grammar parser.

| Syntax | Meaning |
|---|---|
| `---` / `title: Text` / `---` | frontmatter before the header; `title` sets the title. A mindmap has none, as in Mermaid: its `title` is dropped with an `Ignored setting title` warning |
| `config:` / `  theme: dark` | in the frontmatter: the [theme](#theme); the git graph reads some `gitGraph` settings and the mindmap `colorBy` (see their pages); every other key, and `displayMode`, is reported as a warning |
| `%%{init: {"theme": "dark"}}%%` | init directive, in single or double quotes, on one line or several; its `theme` wins over the frontmatter's |
| `accTitle: Text` | accessible name: the SVG `<title>`; not in block, mindmap or kanban, whose Mermaid grammars have none: in a block diagram a strict parse rejects it and a lenient one drops it with a warning; in a mindmap or a kanban board it is a node or a card, as Mermaid reads it |
| `accDescr: Text` or `accDescr { … }` | accessible description: the SVG `<desc>`; the block form keeps its line breaks; the same grammars as `accTitle`, but Mermaid rejects the block form in a mindmap or a kanban board too |
| `%% note` | a comment, on a line of its own. After a statement, `%%` is rejected, except in text that runs to the end of the line, where it is kept as text: sequence messages and notes, ER relationship labels, timeline events, journey tasks, mindmap and kanban labels |
| `A --> B;` | the `;` that ends a statement, in flowchart, sequence, ER and requirement diagrams; elsewhere `;` is text |

Line numbers in diagnostics always count from the first line of the source as written.

`Diagram::describedAs(title:, description:)` sets the accessible name and description of a diagram built in PHP. `toMermaid()` writes them back as `accTitle` and `accDescr` after the header, except in a block diagram, mindmap or kanban board, where Mermaid has no place for them: there they are left out, and kept in the SVG only; a description on several lines becomes an `accDescr { }` block, so it cannot hold `}`. See [Accessibility](../guides/accessibility.md).

## Theme

A source can name Mermaid's theme, in the frontmatter or in an init directive; the init directive wins. `default`, `dark` and `neutral` select the presets of the same name; `forest` and `base` select none, with a warning.

The source's theme applies when `toSvg()`, `toSvgDocument()` or `saveSvg()` is given none; a theme passed there wins. `toMermaid()` writes it back as `config: theme:` when it is one of the three presets.

Other settings (`themeVariables`, `look`, `layout`, `flowchart`, a `%%{wrap}%%` directive…) are not applied. Each one is a warning in `ParseResult::getWarnings()`, such as `Ignored setting look`, in strict and lenient mode alike. A directive that cannot be read is reported and skipped; an init directive that cannot be read drops the other init directives too, as in Mermaid. None of them fails the parse.

[Theming](../guides/theming.md#mermaid-themes) has the mapping, how Mermaid's `neutral` differs from `Theme::neutral()`, and the `Theme` methods that stand for `themeVariables`.

## Line breaks

`<br>`, `<br/>`, `<br />` and `</br>`, in any case, break a label as Mermaid breaks it. The model keeps the break as `"\n"`, the SVG draws one line per break and sizes the shape for them, and `toMermaid()` writes each one back as `<br/>`, except in a state note, written as a `note … end note` block with one line per break. A label built in PHP with `"\n"` is drawn and written the same way. The spaces around a break are not written, and a break at either end is an empty line.

| Grammar | Labels that break |
|---|---|
| flowchart | node, link and subgraph labels |
| sequence | messages, notes, participant and actor labels, block titles and their branches |
| state | state descriptions, composite labels, transition labels, notes |
| class | relation labels |
| ER | relationship labels |
| timeline | sections, periods and events, at the exact `<br>` only, written back as `<br>` |
| mindmap | node labels |
| kanban | card labels |
| block | block, group and link labels |
| C4 | element labels, technologies and descriptions, boundary labels, relationship labels and technologies |

Anywhere else, `<br>` is text: titles, journey sections and tasks, class members, and the pie, gantt, git graph, requirement and architecture grammars.

Long labels also wrap: flowchart nodes at `25 * spacingUnit` (200px on the default theme, as Mermaid wraps them) and diamonds at `16 * spacingUnit`, never more than 2.4 times as wide as tall, mindmap nodes at `25 * spacingUnit`, timeline events at `24 * spacingUnit`, and sequence messages at the distance between their lifelines, at most `24 * spacingUnit`.

## Lenient mode

A strict parse rejects any statement outside the grammar, presentation statements included. `strict: false` drops the presentation statements this package cannot draw, keeps everything else, and lists each dropped statement as a warning:

```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Parser\Support\ParserDiagnosticFormatter;

$result = Diagram::tryFromMermaid($source, strict: false);
foreach ($result->getWarnings() as $warning) {
    echo ParserDiagnosticFormatter::format($warning), "\n";
}
```

For `click A callback` in a flowchart, that prints:

```text
Ignored presentation statement [parser.ignored_statement] at line 3
3 | click A callback
  | ^^^^^^^^^^^^^^^^
```

| Grammar | Dropped in lenient mode |
|---|---|
| flowchart | `click`, `direction` inside a subgraph, and a `classDef`, `class`, `style` or `linkStyle` that a strict parse rejects |
| state, ER | a `classDef`, `class` or `style` that a strict parse rejects, and the `:::name` of such a statement |
| class | `click`, `link`, `callback`, a `classDef`, `cssClass` or `style` that a strict parse rejects, and the `:::name` of such a statement |
| block | a `classDef`, `class` or `style` that a strict parse rejects, and `accTitle` / `accDescr` |
| mindmap, kanban | an `accDescr { … }` block |
| sequence | `link`, `links`, `properties` |
| gantt | `click`, `topAxis`, and a `todayMarker` other than `off` |
| C4 | the `Update*()` macros |

To know whether lenient mode reads a source that a strict parse rejects, parse it again: `$result->isFailure() && Diagram::tryFromMermaid($source, strict: false)->isSuccess()`. The diagnostic code does not tell.

A grammar missing from the table drops nothing. The styles a grammar reads are drawn in both modes; a style statement is dropped whole, not property by property. A statement that would change the structure fails in either mode. See [Untrusted input](../guides/untrusted-input.md) for when to use which mode.

## Diagnostics

Every rejection throws `Exception\ParseException`. Nothing is skipped silently.

```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\ParseException;

try {
    Diagram::fromMermaid("gitGraph\n    commit\n    branch dev\n    cherry-pick\n");
} catch (ParseException $e) {
    $e->getMessage();                      // 'A cherry-pick names the commit it copies with id: "..." at line 4: "cherry-pick"'
    $e->getLineNumber();                   // 4
    $e->getSourceLine();                   // 'cherry-pick'
    $e->getDiagnostic()->code;             // 'parser.syntax_error'
    $e->getDiagnostic()->span->startLine;  // 4
}
```

Two kinds of error share this shape:

- **Syntax errors**: a line the grammar does not read.
- **Semantic errors**: a line the builder rejects, such as a `merge` of an unknown branch or a commit id used twice. The builder's exception is wrapped in a `ParseException` that carries the line, with the original as `getPrevious()`. A check at the end of the source names the most precise line it knows, such as an empty section, or the header line.

`Diagram::tryFromMermaid()` returns a `ParseResult` instead of throwing; [API](api.md#parsing) lists its methods.

A `ParserDiagnostic` holds the message without its location, a stable `code`, a 1-based end-exclusive `span`, and an excerpt of the source line. `ParserDiagnosticFormatter::format()` renders it as a code frame:

```text
Unsupported flowchart syntax: a link takes two dashes, as in "A --> B" [parser.unsupported_syntax] at line 2
2 | A -> B
  | ^^^^^^
```

Messages say what to write instead when they can: a common mistake names the fix, a Mermaid feature this package does not read is named as such, a rejected presentation statement ends with `parse with strict: false to drop it`, and an unknown header suggests the closest one. [Diagnostic codes](diagnostic-codes.md) lists every code with an example.

## Input limits

The parser checks the size of the input before reading it, by default at most 1,000,000 bytes and 16,384 bytes per line, and fails with `parser.source_too_large` or `parser.line_too_long` past them. [Untrusted input](../guides/untrusted-input.md#input-limits) shows how to set other limits.

## Round-trip guarantees

`toMermaid()` writes canonical Mermaid, and the parser reads it back:

- Reading the canonical form gives a model that draws the same SVG, except the git legend flag, which has no statement and is dropped.
- Writing it again gives the same text: the canonical form is stable.
- The canonical form is Mermaid that Mermaid reads: `tools/mermaid` parses every canonical fixture with Mermaid, and CI runs it.
- Equivalent spellings are normalised: `A : d` becomes `state "d" as A`, `switch` becomes `checkout`, `Animal <|-- Dog` becomes `Dog --|> Animal`, `A -- yes --> B` becomes `A -->|yes| B`, `A->>+B` becomes `A->>B` and `activate B`. The original formatting is not kept.
- Titles are written as a `title` statement where Mermaid has one (sequence, timeline, pie, gantt, journey, C4, architecture), and as frontmatter otherwise (flowchart, state, class, ER, requirement, kanban, git graph, block).
- Auto-generated git commit ids are left out, so they come back the same on every read.
- Nodes, participants and classes declared only by use are written explicitly.
- `accTitle` and `accDescr` are written back (not in block, mindmap and kanban, which Mermaid does not let have them), and so is a theme that names a preset.

A model built in PHP can hold what Mermaid cannot write, such as an id with a space. `toMermaid()` then throws an `InvalidArgumentException` naming the element. Venn diagrams have no Mermaid form: `toMermaid()` and `toMarkdown()` throw.
