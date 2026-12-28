---
metaTitle: 'SVG Git graph in PHP'
order: 50
title: Git graph
description: Branches, commits, merges and cherry-picks on lanes. Mermaid gitGraph syntax and settings, PHP builder, layout, themes and errors.
---
# Git graph diagrams

A git graph is a commit history: branches in creation order, commits in operation order, and merge commits that join two parents.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/git-graph-dark.svg">
<img src="../images/git-graph.svg" alt="A git history: a feature branch with two commits, one tagged beta, cherry-picked onto main, then merged into main with the tag v1.0, followed by a reverse commit">
</picture>
<figcaption>The example below: a branch, tags, a cherry-pick, a highlighted merge and a reverse commit.</figcaption>
</figure>

- [When to use](#when-to-use)
- [Example](#example)
- [Mermaid syntax](#mermaid-syntax)
- [Builder API](#builder-api)
- [Styling](#styling)
- [Layout and options](#layout-and-options)
- [Themes](#themes)
- [Round-trip](#round-trip)
- [Errors](#errors)
- [Model](#model)

## When to use

Use a git graph to show how work moves across branches: a release history, a feature branch merged back, a hotfix cherry-picked onto a release. The builder follows git: a branch starts at the current tip, a merge joins two tips.

Use a [flowchart](flowchart.md) instead for the steps of a process, and a [timeline](timeline-diagram.md) for dated events with no branches.

## Example

Building in PHP? Skip to [Builder API](#builder-api).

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

The same diagram, built in PHP:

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

Render either one with `$diagram->toSvg()`, or `Diagram::fromMermaid($source)->toSvg()` for the Mermaid text. Both give the figure above.

## Mermaid syntax

Header: `gitGraph` or `gitGraph:`, optionally followed by `LR:` (the default), `TB:` or `BT:` (the commits run upwards).

| Statement | Meaning |
|---|---|
| `commit` | commit on the current branch, with a generated id |
| `commit id: "x" tag: "v1" type: HIGHLIGHT msg: "Fix login"` | commit with an id, a tag, a type (`NORMAL`, `REVERSE` or `HIGHLIGHT`) and a message; each attribute is optional, at most once, in any order |
| `branch dev` / `branch "my feature"` | branch at the current tip, checked out; a name with more than letters, digits, `-`, `.`, `/` and `_`, one starting with a digit or with `title`, and a keyword (`commit`, `branch`, `merge`, `checkout`, `switch`, `cherry-pick`, `gitGraph`, `LR`, `TB`, `BT`, `NORMAL`, `REVERSE`, `HIGHLIGHT`) is quoted, in double or single quotes, here and in `checkout` and `merge`; Mermaid reads it bare otherwise |
| `branch dev order: 2` | the same, its lane sorted by `order` |
| `checkout dev` / `switch dev` | switches the current branch |
| `merge dev` | merge commit of `dev` into the current branch; it takes the `id`, `tag` and `type` of a commit |
| `cherry-pick id: "x"` | copy of a commit of another branch, with an optional `tag` |
| `cherry-pick id: "m" parent: "y"` | copy of a merge commit, against `y`, one of its parents |

- History starts on `main`, or the branch `mainBranchName` names.
- Branch names hold no line break, and not both a double and a single quote: a name with a double quote is written in single quotes. An empty id, `id: ""`, is a generated one, as in Mermaid. A commit id is used once: Mermaid replaces a commit whose id comes again, this parser rejects it.
- The message is kept and written back, not drawn, as in Mermaid.
- `<br>` is text in this grammar, not a line break.
- The title comes from the frontmatter.

`gitGraph` settings, from the frontmatter's `config:` or an init directive:

| Setting | Here |
|---|---|
| `mainBranchName` | read: the first branch |
| `mainBranchOrder` | read: the first branch's `order` |
| `showBranches` | read: `false` leaves the branch names out |
| `showCommitLabel` | read: `false` leaves the commit ids out |
| `rotateCommitLabel`, `parallelCommits` and the others | ignored, listed as warnings by `Diagram::tryFromMermaid()` |

**Not supported.** Mermaid's documentation has 35 git graph examples: 34 read as written (several with ignored settings), 1 is rejected, because it uses the commit id `Boston` twice.

| Mermaid feature | Here | Write instead |
|---|---|---|
| a commit id used twice | rejected | another id |
| `gitGraph RL:` | rejected; Mermaid has no `RL` either | `LR:`, `TB:` or `BT:` |
| `rotateCommitLabel`, `parallelCommits` | ignored | nothing: ids sit level under their dots, and each commit has a column of its own |
| `theme`, `themeVariables` | ignored | a [theme](#themes) |
| statements outside the grammar | rejected, in lenient mode too | leave them out |

## Builder API

`Diagram::git()` returns a `GitGraphBuilder`. Its methods return the builder, except `diagram()` and `build()`. Each call is checked at once, as git would: an unknown branch, a reused id or an impossible merge throws.

`commit()`
: Adds a commit on the current branch.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `?string` | Commit id, not empty; a seven-character hash, the same on every run, when null. |
  | `$tag` | `?string` | Tag, drawn in a badge. |
  | `$type` | `CommitType` | `Normal` by default, `Reverse` or `Highlight`. |
  | `$message` | `?string` | Message, kept and written back, not drawn. |

`merge()`
: Adds a merge commit on the current branch, with the tips of both branches as parents. An unknown branch, the current branch, a branch, or a current branch, with no commit, a branch whose head is the current head, and a branch the current head still sits on throw, as in Mermaid.

  | Argument | Type | Description |
  |---|---|---|
  | `$name` | `string` | Branch to merge. |
  | `$id` | `?string` | Commit id; generated when null. |
  | `$tag` | `?string` | Tag. |
  | `$type` | `CommitType` | `Normal` by default, `Reverse` or `Highlight`. |

`cherryPick()`
: Copies a commit of another branch onto the current one, with the badge `cherry-pick: <id>` unless it has a tag. An unknown commit, a commit already on the current branch, a merge commit without `$parent` and a `$parent` that is not one of its parents throw.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Commit to copy. |
  | `$tag` | `?string` | Tag of the copy. |
  | `$parent` | `?string` | For a merge commit, the parent it is copied against. |

`branch()`
: Starts a branch at the current tip and checks it out. An existing name throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$name` | `string` | Branch name. |
  | `$order` | `?int` | Lane order, as Mermaid's `order:`. |

`checkout()`
: Switches the current branch. An unknown name throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$name` | `string` | Branch name. |

`mainBranch()`
: Names the first branch, `main` by default. It must come before any commit or branch; a name with a double quote or a line break throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$name` | `string` | Branch name. |
  | `$order` | `?int` | Its lane order. |

`direction()`
: Sets the axis of the commits. `RightToLeft` throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$direction` | `Model\Direction` | `LeftToRight` by default, `TopToBottom` or `BottomToTop`. |

`withoutBranchNames()` / `withoutCommitLabels()`
: Leaves the branch names, or the commit ids, out, as `showBranches: false` and `showCommitLabel: false`.

`withLegend()` / `withoutLegend()`
: Adds a legend of the branch colours below the graph, or leaves it out, the default: Mermaid draws none.

`title()`
: Sets the title, drawn above the graph and written as frontmatter.

  | Argument | Type | Description |
  |---|---|---|
  | `$title` | `string` | Title; a blank one throws. |

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Returns the immutable `GitGraph`.

## Styling

No style statements: use a [theme](../guides/theming.md). Each branch takes a colour of its own.

[Styling](../guides/styling.md) compares the style statements of every type.

## Layout and options

| Setting | Default | Effect |
|---|---|---|
| `direction()` / `gitGraph TB:` | `LeftToRight` | the commit axis; branches are rows, or columns in `TB` and `BT` |
| `order` of a branch | creation order | lane order |
| `withoutBranchNames()` / `showBranches` | shown | the branch names |
| `withoutCommitLabels()` / `showCommitLabel` | shown | the commit ids |
| `withLegend()` | no legend | a legend of the branch colours; not in the Mermaid text |
| `title()` / frontmatter `title:` | none | title above the graph |

How it is drawn (`Layout\Git\GitLayoutEngine`):

- One lane per branch, sorted by `order` as Mermaid sorts them (`order: 0` counts as no order); one column per commit, in operation order.
- A commit is a dot, a merge a ring, a highlight a square, a reverse a crossed dot, a cherry-pick a dot with a hollow core. The id sits under the dot, the tag above it in a badge; columns and lanes move apart until they fit.
- An edge runs along the parent's lane and turns in the gap next to the parent when a branch starts, or next to the merge commit when one ends, as in Mermaid.

## Themes

| Theme field | Used for |
|---|---|
| `accentColors` | a colour per branch: dots, edges, the branch name and the legend; past the accents, lighter and darker versions of them |
| `backgroundColor` | the core of a ring or a cherry-pick, the cross of a reverse commit |
| `textColor` | a branch name whose colour reads at less than 4.5:1 on the background; tag text |
| `mutedTextColor` | commit ids, legend labels |
| `nodeFillColor`, `nodeStrokeColor` | tag badges |
| `fontFamily`, `fontSize`, `spacingUnit`, `strokeWidth` | text, gaps and lines |

`Theme::mono()` on the example: the lanes in two greys; the name of the light one, too faint to read as text, takes the text colour.

<img src="../images/gallery/git-graph-mono.svg" alt="The release history in the mono preset: a dark grey main lane, a light grey feature lane, tags in white badges">

See [Theming](../guides/theming.md).

## Round-trip

`$diagram->toMermaid()` on the example writes the example back, byte for byte.

- Settings and the title are written in the frontmatter: `mainBranchName` when the first branch is not `main`, `mainBranchOrder` when it has an order, `showBranches: false` and `showCommitLabel: false` when set.
- Attributes are written in the order `id`, `msg`, `tag`, `type`; `type: NORMAL` is left out.
- A `checkout` right after the `branch` that already checked it out is left out; `switch` is written `checkout`.
- A generated id is not written: `commit` alone generates the same one again.
- `toMermaid()` quotes a branch name as the table above says, and rejects what Mermaid cannot read: a branch name with a line break or both quotes, an id or a message with a double quote or a newline.
- Lost: `withLegend()`, and the ignored settings.

## Errors

| You write | Message | Write instead |
|---|---|---|
| `cherry-pick` | `A cherry-pick names the commit it copies with id: "..."` | `cherry-pick id: "fix"` |
| `commit id: "a"`, `a` used already | `Commit id "a" is already used by another commit` | another id |
| `merge develop`, never branched | `Cannot merge unknown branch "develop"` | `branch develop` first |
| `merge dev` with nothing new on either side | `Cannot merge branch "dev" into "main": both have commit "c1" as head` | a `commit` on one of them first |
| `cherry-pick id: "a"`, `a` on the current branch | `Cannot cherry-pick commit "a": it already sits on branch "main"` | `checkout` another branch first |
| `cherry-pick id: "m"`, `m` a merge commit | `Cannot cherry-pick merge commit "m" without naming the parent it is copied against, with parent: "..."` | `cherry-pick id: "m" parent: "c"` |


Errors common to every type are in [Troubleshooting](../guides/troubleshooting.md).

## Model

`Atelier\Diagram\Git\`, all `final readonly`:

- `GitGraph`: `direction`, `branches` (creation order), `commits` (operation order), `title`, `showLegend`, `showBranches`, `showCommitLabels`.
- `Branch`: `name`, `createdAt` (the commit it starts from, null for a branch that starts before any commit), `order`.
- `Commit`: `id`, `branch`, `tag`, `parents` (two for a merge), `type` (`CommitType`: `Normal`, `Reverse`, `Highlight`), `cherryPickOf`, `message`, `cherryPickParent`.
