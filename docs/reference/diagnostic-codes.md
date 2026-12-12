---
order: 62
title: Diagnostic codes
description: Every parser diagnostic code, when it is raised, with a source that raises it and the message it prints.
---
# Diagnostic codes

Every parse failure and warning carries a stable code, in `ParserDiagnostic::$code`. The codes are the cases of `Parser\Support\ParserDiagnosticCode`; messages may change between releases, codes do not.

```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Parser\Support\ParserDiagnosticCode;

$result = Diagram::tryFromMermaid($source);
if ($result->isFailure() && ParserDiagnosticCode::SourceTooLarge->value === $result->getDiagnostic()?->code) {
    // ask for a shorter text
}
```

A code does not say whether lenient mode would read the source: `parser.unsupported_syntax` is raised for statements both modes reject. To know, try it:

```php
use Atelier\Diagram\Diagram;

$result = Diagram::tryFromMermaid($source);
if ($result->isFailure() && Diagram::tryFromMermaid($source, strict: false)->isSuccess()) {
    // offer lenient mode
}
```

Each code below has a source that raises it, and what `ParserDiagnosticFormatter::format()` prints for it. `tests/Docs/DiagnosticCodesTest` runs every example.

| Code | Raised for |
|---|---|
| [`parser.branch_context`](#parserbranch_context) | A branch keyword (`else`, `and`, `option`) inside a block that does not take it |
| [`parser.empty_block`](#parserempty_block) | A block with nothing in it: a sequence `loop` without a message, a flowchart `subgraph` without a node |
| [`parser.empty_branch`](#parserempty_branch) | A branch of a sequence `alt`, `par` or `critical` without a message |
| [`parser.empty_input`](#parserempty_input) | No diagram: only blank lines, comments or frontmatter |
| [`parser.empty_label`](#parserempty_label) | An empty label where one is needed, such as a flowchart node or a pie slice |
| [`parser.empty_list_item`](#parserempty_list_item) | An empty item in a comma-separated list, such as the actors of a journey task |
| [`parser.empty_value`](#parserempty_value) | A value that must not be empty, such as a kanban column label |
| [`parser.expected_header`](#parserexpected_header) | A grammar parser given another grammar's header |
| [`parser.ignored_statement`](#parserignored_statement) | A warning, never an error: a statement a lenient parse dropped, or a Mermaid setting that is not applied |
| [`parser.indentation_tabs`](#parserindentation_tabs) | A tab in the indentation of a mindmap or kanban board, where indentation is the structure |
| [`parser.invalid_enum`](#parserinvalid_enum) | A keyword outside its list, such as a direction |
| [`parser.line_too_long`](#parserline_too_long) | A line longer than `ParserInputLimits::$maxLineBytes` |
| [`parser.missing_header`](#parsermissing_header) | A grammar parser given a source without a header |
| [`parser.nested_block`](#parsernested_block) | A group inside a group, in an architecture or block diagram |
| [`parser.semantic_error`](#parsersemantic_error) | A line that reads well but that the diagram rejects: an unknown branch, an id used twice, a link to nothing |
| [`parser.source_too_large`](#parsersource_too_large) | A source larger than `ParserInputLimits::$maxSourceBytes` |
| [`parser.syntax_error`](#parsersyntax_error) | A statement with a part missing or misplaced |
| [`parser.unclosed_block`](#parserunclosed_block) | A block opened and never closed: `{` without `}`, `subgraph` or `loop` without `end` |
| [`parser.unexpected_block_end`](#parserunexpected_block_end) | An `end` or `}` with no block open |
| [`parser.unexpected_branch`](#parserunexpected_branch) | A branch keyword (`else`, `and`, `option`) outside any block |
| [`parser.unknown_header`](#parserunknown_header) | A first line that names no grammar |
| [`parser.unsupported_syntax`](#parserunsupported_syntax) | A statement outside the grammar |
| `parser.expected_block_kind`, `parser.expected_open_block`, `parser.indentation_expected`, `parser.indentation_skip`, `parser.indentation_step`, `parser.unsupported_branch`, `parser.unsupported_model` | [not raised by the parsers](#codes-not-raised) |

## Codes

### `parser.branch_context`

A branch keyword (`else`, `and`, `option`) inside a block that does not take it.

```text
sequenceDiagram
    loop Retry
        A->>B: try
    else Give up
        A->>B: stop
    end
```

```text
Sequence "else" is only supported inside alt blocks [parser.branch_context] at line 4
4 | else Give up
  | ^^^^^^^^^^^^
```

### `parser.empty_block`

A block with nothing in it: a sequence `loop` without a message, a flowchart `subgraph` without a node.

```text
sequenceDiagram
    A->>B: hello
    loop Retry
    end
```

```text
Sequence block must contain at least one message [parser.empty_block] at line 3
3 | loop Retry
  | ^^^^^^^^^^
```

### `parser.empty_branch`

A branch of a sequence `alt`, `par` or `critical` without a message.

```text
sequenceDiagram
    alt Paid
    else Declined
        A->>B: retry
    end
```

```text
Sequence branch must contain at least one message [parser.empty_branch] at line 2
2 | alt Paid
  | ^^^^^^^^
```

### `parser.empty_input`

No diagram: only blank lines, comments or frontmatter.

```text
%% nothing yet
```

```text
Cannot detect the diagram type of empty input [parser.empty_input] at line 1
1 |
  | ^
```

### `parser.empty_label`

An empty label where one is needed, such as a flowchart node or a pie slice.

```text
flowchart LR
    A[""] --> B
```

```text
Flow node label must not be empty [parser.empty_label] at line 2
2 | A[""] --> B
  | ^^^^^^^^^^^
```

### `parser.empty_list_item`

An empty item in a comma-separated list, such as the actors of a journey task.

```text
journey
    section Browse
        Open product page: 5: Customer,
```

```text
Journey actors must not contain empty items [parser.empty_list_item] at line 3
3 | Open product page: 5: Customer,
  | ^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^
```

### `parser.empty_value`

A value that must not be empty, such as a kanban column label.

```text
kanban
    todo[   ]
```

```text
Kanban column label must not be empty [parser.empty_value] at line 2
2 |     todo[   ]
  | ^^^^^^^^^^^^^
```

### `parser.expected_header`

A grammar parser given another grammar's header. Only a parser used on its own raises it; `Diagram::fromMermaid()` picks the grammar from the header. The example is `(new Parser\FlowchartParser())->parse($source)`.

```text
sequenceDiagram
    A->>B: hello
```

```text
Expected "flowchart" or "graph", then TD, TB, LR, BT or RL header [parser.expected_header] at line 1
1 | sequenceDiagram
  | ^^^^^^^^^^^^^^^
```

### `parser.ignored_statement`

A warning, never an error: a statement a lenient parse dropped, or a Mermaid setting that is not applied. The example is a lenient parse; it is the first of `ParseResult::getWarnings()`.

```text
flowchart LR
    A --> B
    click A callback
```

```text
Ignored presentation statement [parser.ignored_statement] at line 3
3 | click A callback
  | ^^^^^^^^^^^^^^^^
```

### `parser.indentation_tabs`

A tab in the indentation of a mindmap or kanban board, where indentation is the structure.

```text
mindmap
	root
```

```text
Mindmap indentation must use spaces only [parser.indentation_tabs] at line 2
2 | 	root
  | ^^^^^
```

### `parser.invalid_enum`

A keyword outside its list, such as a direction.

```text
stateDiagram-v2
    direction XX
    A --> B
```

```text
Unsupported direction "XX", expected TB, BT, LR or RL [parser.invalid_enum] at line 2
2 | direction XX
  | ^^^^^^^^^^^^
```

### `parser.line_too_long`

A line longer than `ParserInputLimits::$maxLineBytes`. The example uses `new ParserInputLimits(maxLineBytes: 12)`.

```text
flowchart LR
    Start --> Finish
```

```text
Parser source line exceeds maximum length of 12 bytes [parser.line_too_long] at line 2
2 | Start --> Finish
  | ^^^^^^^^^^^^^^^^
```

### `parser.missing_header`

A grammar parser given a source without a header. Only a parser used on its own raises it. The example is `(new Parser\StateDiagramParser())->parse($source)`.

```text
%% a comment
```

```text
Missing "stateDiagram-v2" header [parser.missing_header] at line 1
1 |
  | ^
```

### `parser.nested_block`

A group inside a group, in an architecture or block diagram.

```text
architecture-beta
    group cloud(cloud)[Cloud]
    group db(database)[Data] in cloud
```

```text
Nested architecture groups are not supported [parser.nested_block] at line 3
3 | group db(database)[Data] in cloud
  | ^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^
```

### `parser.semantic_error`

A line that reads well but that the diagram rejects: an unknown branch, an id used twice, a link to nothing. The builder's exception is `getPrevious()`.

```text
gitGraph
    commit
    checkout dev
```

```text
Cannot checkout unknown branch "dev" [parser.semantic_error] at line 3
3 | checkout dev
  | ^^^^^^^^^^^^
```

### `parser.source_too_large`

A source larger than `ParserInputLimits::$maxSourceBytes`. The example uses `new ParserInputLimits(maxSourceBytes: 10)`.

```text
flowchart LR
    A --> B
```

```text
Parser source exceeds maximum size of 10 bytes, got 25 bytes [parser.source_too_large] at line 1
1 |
  | ^
```

### `parser.syntax_error`

A statement with a part missing or misplaced.

```text
gitGraph
    commit
    branch dev
    cherry-pick
```

```text
A cherry-pick names the commit it copies with id: "..." [parser.syntax_error] at line 4
4 | cherry-pick
  | ^^^^^^^^^^^
```

### `parser.unclosed_block`

A block opened and never closed: `{` without `}`, `subgraph` or `loop` without `end`.

```text
classDiagram
    class Animal {
        +String name
```

```text
Unclosed class "Animal" [parser.unclosed_block] at line 2
2 | class Animal {
  | ^^^^^^^^^^^^^^
```

### `parser.unexpected_block_end`

An `end` or `}` with no block open.

```text
flowchart LR
    A --> B
    end
```

```text
Unexpected flowchart block end [parser.unexpected_block_end] at line 3
3 | end
  | ^^^
```

### `parser.unexpected_branch`

A branch keyword (`else`, `and`, `option`) outside any block.

```text
sequenceDiagram
    A->>B: hello
    else Declined
```

```text
Unexpected sequence "else" [parser.unexpected_branch] at line 3
3 | else Declined
  | ^^^^^^^^^^^^^
```

### `parser.unknown_header`

A first line that names no grammar. A near miss names the closest header; a Mermaid type this package does not read is named as such.

```text
sequence
    A->>B: hello
```

```text
Unknown diagram header "sequence", did you mean "sequenceDiagram"? [parser.unknown_header] at line 1
1 | sequence
  | ^^^^^^^^
```

### `parser.unsupported_syntax`

A statement outside the grammar. The message names the Mermaid feature, or what to write instead, when it can; it ends with `parse with strict: false to drop it` when the statement only changes the look.

```text
flowchart LR
    A -> B
```

```text
Unsupported flowchart syntax: a link takes two dashes, as in "A --> B" [parser.unsupported_syntax] at line 2
2 | A -> B
  | ^^^^^^
```

## Codes not raised

These codes are part of the enum, so they stay valid values, but no parser of this release raises them through `Diagram::fromMermaid()`:

- `parser.expected_block_kind` and `parser.expected_open_block`: raised by `Parser\Support\BlockScanner` when a caller closes a block of another kind, or closes one with none open. The grammars check the block first, and raise `parser.unexpected_block_end`, `parser.unexpected_branch` or `parser.branch_context` instead.
- `parser.indentation_expected`, `parser.indentation_skip`, `parser.indentation_step`: reserved for indentation errors. Mindmaps and kanban boards accept any indentation in spaces and raise only `parser.indentation_tabs`.
- `parser.unsupported_branch` and `parser.unsupported_model`: never raised.
