---
order: 50
title: Git graph
---
# Git Graph Diagrams

A git graph is a commit history: branches in creation order, commits in operation order, and merge commits that join two parents.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/git-graph-dark.svg">
<img src="../images/git-graph.svg" alt="A git history: a feature branch with two commits, one tagged beta, cherry-picked onto main, then merged into main with the tag v1.0, followed by a reverse commit">
</picture>
<figcaption>The example below: a branch, tags, a cherry-pick, a highlighted merge and a reverse commit.</figcaption>
</figure>

- [Overview](#overview)
- [Format](#format)
- [Builder API](#builder-api)
- [Options](#options)
- [Themes](#themes)
- [Parse](#parse)
- [Debug](#debug)

## Overview

The model lives in `Atelier\Diagram\Git\`: `GitGraph`, `Commit` (`id`, `branch`, optional `tag` and message, parent ids), and `Branch` (`name`, creation point, optional `order`). All model classes are immutable.

Reach for it to show how work moves across branches over time: a release history, a feature branch merged back into `main`, a hotfix cut from a tag. Use it when the story is the branch topology and merge points, not the sequence of steps (see [flowchart](flowchart.md)) or the states of one subject (see [state diagram](state-diagram.md)).

## Format

Git graphs round-trip through a `gitGraph` subset:

<!-- example: ../examples/git-graph.mmd -->
```mermaid
---
title: Release history
---
gitGraph
    commit id: "init"
    branch feature
    commit id: "parser"
    commit id: "fix" tag: "beta"
    checkout main
    commit id: "docs"
    cherry-pick id: "fix"
    merge feature tag: "v1.0" type: HIGHLIGHT
    commit id: "revert" type: REVERSE
```

History starts on `main`. `branch` creates a branch at the current tip and checks it out; `checkout` switches branches; `merge` records a merge commit with two parents, and takes the same `id`, `tag` and `type` attributes as a commit. `type` is `NORMAL`, `REVERSE` (a crossed dot) or `HIGHLIGHT` (a square). `cherry-pick id: "x"` copies a commit of another branch onto the current one (a merge commit with `parent: "y"`). `branch dev order: 2` sorts the lanes, and `gitGraph BT:` runs the commits upwards. A title, and the `gitGraph` settings `mainBranchName`, `mainBranchOrder`, `showBranches` and `showCommitLabel`, are read from, and written to, a frontmatter block. Full grammar: [Mermaid support](../mermaid.md#git-graph-subset).

## Builder API

`GitGraphBuilder` (or `Diagram::git()`, which returns it) mirrors git semantics and is the one way to build the model:

<!-- example: ../examples/git-graph.php -->
```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Git\CommitType;

$diagram = Diagram::git()
    ->title('Release history')
    ->commit('init')
    ->branch('feature')
    ->commit('parser')
    ->commit('fix', tag: 'beta')
    ->checkout('main')
    ->commit('docs')
    ->cherryPick('fix')
    ->merge('feature', tag: 'v1.0', type: CommitType::Highlight)
    ->commit('revert', type: CommitType::Reverse)
    ->diagram();
```

`$diagram->toSvg()` returns the SVG of the figure above, `$diagram->toMermaid()` its Mermaid source.

`commit()`
: Records a commit on the current branch. Omitted ids become deterministic seven-character hashes; duplicate ids throw.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `?string` | Commit id; generated when omitted. |
  | `$tag` | `?string` | Optional tag. |
  | `$type` | `CommitType` | `Normal` by default, `Reverse` or `Highlight`. |
  | `$message` | `?string` | Commit message, kept and written back, not drawn (Mermaid draws none). |

`cherryPick()`
: Copies a commit of another branch onto the current branch. Unknown ids, a merge commit without `$parent`, a `$parent` that is not one of the commit's parents, and commits already on the current branch throw.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Id of the commit to copy. |
  | `$tag` | `?string` | Optional tag on the new commit. |
  | `$parent` | `?string` | The parent a merge commit is copied against. |

`branch()`
: Creates a branch at the current tip and checks it out. Existing names throw.

  | Argument | Type | Description |
  |---|---|---|
  | `$name` | `string` | New branch name. |
  | `$order` | `?int` | Sorts the lanes, as Mermaid's `order:`. |

`mainBranch()`
: Names the branch history starts on (`main` by default) and gives it an order, before any commit or branch.

  | Argument | Type | Description |
  |---|---|---|
  | `$name` | `string` | Branch name, without whitespace. |
  | `$order` | `?int` | Its order among the lanes. |

`checkout()`
: Switches the current branch. Unknown names throw.

  | Argument | Type | Description |
  |---|---|---|
  | `$name` | `string` | Existing branch name. |

`merge()`
: Records a two-parent merge commit on the current branch. Invalid or empty branch states throw.

  | Argument | Type | Description |
  |---|---|---|
  | `$name` | `string` | Existing branch to merge. |
  | `$id` | `?string` | Id of the merge commit; generated when omitted. |
  | `$tag` | `?string` | Optional tag. |
  | `$type` | `CommitType` | `Normal` by default, `Reverse` or `Highlight`. |

`direction()`
: Sets the commit axis direction.

  | Argument | Type | Description |
  |---|---|---|
  | `$direction` | `Direction` | `LeftToRight` by default, `TopToBottom` or `BottomToTop`. |

`title()`
: Sets a title, written to Mermaid as a frontmatter block.

  | Argument | Type | Description |
  |---|---|---|
  | `$title` | `string` | Non-empty title. |

`withLegend()` / `withoutLegend()`
: Adds a branch-to-colour legend below the graph, or leaves it out, which is the default: Mermaid draws none, and the names already sit beside their lanes.

`withoutBranchNames()` / `withoutCommitLabels()`
: Leaves the branch names, or the commit ids, out, as Mermaid's `showBranches: false` and `showCommitLabel: false`.

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Assembles the immutable `GitGraph`.

## Options

| Setting | Default | Effect |
|---|---|---|
| `direction(Direction)` | `LeftToRight` | commit axis; branches become rows, or columns in `TopToBottom` and `BottomToTop` (names below) |
| `title(string)` | none | heading above the graph |
| `mainBranch(string, ?int)` | `main` | name and order of the first branch |
| `withLegend()` | no legend | adds the branch-to-colour legend; not part of the grammar |
| `withoutBranchNames()` | names shown | `showBranches: false` |
| `withoutCommitLabels()` | ids shown | `showCommitLabel: false` |

- **Commit id and tag**: `commit($id, $tag)` renders the id as a muted caption under the dot and the tag as a labeled badge above it. Neighbouring ids or badges of one lane push their commits apart until both fit, and lanes move apart so a tag clears the ids of the lane above; top to bottom or bottom to top, each gap between two lanes is as wide as the ids of the one, the tags of the other and the halves of their names need.
- **Commit type**: a `Highlight` commit is a square, a `Reverse` commit a crossed dot, and a cherry-pick a dot with a hollow core and a `cherry-pick: <id>` badge, joined to the commit it copies as a merge is to the branch it takes in.

`Layout\Git\GitLayoutEngine` lays out one lane per branch, sorted by `order` as Mermaid sorts them (`order: 0` counts as no order, as in Mermaid), with commits on the axis in operation order. Edges are straight within a lane. Across lanes they run, as in Mermaid, along the parent's lane, turn over in the gap right after the parent when a branch starts (in the new branch's colour), or right before the merge commit for the merged branch (in that branch's colour), then along the child's lane: the gap widens until the crossing clears every dot, id and tag beside it. Regular commits are filled dots in their branch accent color; merge commits are hollow dots.

## Themes

Git graphs give each branch lane a color of its own: the `accentColors` first, then lighter and darker versions of them once the branches outnumber the accents, as Mermaid's eight git colors, repeating only past what the palette can keep apart. That color fills each branch's commit dots, its lane label, and its legend entry when one is asked for, so a palette with distinct hues reads best. Tag badges use `nodeFillColor` / `nodeStrokeColor`, commit ids use `mutedTextColor`.

All presets apply (`Theme::default()`, `dark()`, `blueprint()`, `mono()`, `neutral()`); `mono()` collapses the lanes to one hue. See [Theming](../theming.md).

## Parse

Header keyword: `gitGraph`.

```php
$diagram = Diagram::fromMermaid($source);        // throws ParseException
$result  = Diagram::tryFromMermaid($source);      // non-throwing ParseResult
```

`toMermaid()` / `toMarkdown()` serialize a built model back, with the title and the `gitGraph` settings in a frontmatter block; the legend flag is render-only and stays out of the Mermaid text. Full grammar and round-trip rules: [Mermaid support](../mermaid.md#git-graph-subset).

## Debug

On a rejected source, inspect `ParseResult::getDiagnostic()` (a `ParserDiagnostic` with a message, a stable `code`, and a source span) or catch `ParseException` (`getLineNumber()`, `getSourceLine()`). Render a code frame with `ParserDiagnosticFormatter`:

```php
$result = Diagram::tryFromMermaid($source);
if ($result->isFailure()) {
    echo \Atelier\Diagram\Parser\Support\ParserDiagnosticFormatter::format($result->getDiagnostic());
}
```

See [parser diagnostics](../mermaid.md#debugging).
