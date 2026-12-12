<?php

declare(strict_types=1);

namespace Atelier\Diagram\Git;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\InvalidDiagramException;
use Atelier\Diagram\Model\Direction;
use Atelier\Diagram\Model\Title;

/**
 * Fluent builder mirroring git semantics.
 *
 * History starts on the `main` branch, or the one `mainBranch()` names.
 * `branch()` creates a new branch at
 * the current tip and checks it out (like `git checkout -b`); `merge()`
 * records a merge commit with two parents. Auto-generated commit ids are
 * deterministic, so identical operation sequences build identical graphs.
 *
 * ```php
 * $graph = (new GitGraphBuilder())
 *     ->commit()
 *     ->branch('feature')
 *     ->commit(tag: 'v0.1')
 *     ->checkout('main')
 *     ->merge('feature')
 *     ->build();
 * ```
 */
final class GitGraphBuilder
{
    public const string INITIAL_BRANCH = 'main';

    /**
     * @var array<string, Branch> branches keyed by name, in creation order
     */
    private array $branches;

    /**
     * @var list<Commit> commits in operation order
     */
    private array $commits = [];

    /**
     * @var array<string, string|null> tip commit id per branch, null when
     *                                 the branch has no commit yet
     */
    private array $tips;

    private string $currentBranch = self::INITIAL_BRANCH;

    private Direction $direction = Direction::LeftToRight;

    private ?Title $title = null;

    private bool $showLegend = false;

    private bool $showBranches = true;

    private bool $showCommitLabels = true;

    private int $autoIdSequence = 0;

    public function __construct()
    {
        $this->branches = [self::INITIAL_BRANCH => new Branch(self::INITIAL_BRANCH)];
        $this->tips = [self::INITIAL_BRANCH => null];
    }

    /**
     * Sets the flow direction of the commit axis: left to right, top to
     * bottom or bottom to top, as Mermaid's `LR:`, `TB:` and `BT:`.
     */
    public function direction(Direction $direction): self
    {
        if (Direction::RightToLeft === $direction) {
            throw new InvalidDiagramException('Git graphs flow left to right, top to bottom or bottom to top.');
        }

        $this->direction = $direction;

        return $this;
    }

    /**
     * Sets the diagram title.
     */
    public function title(string $title): self
    {
        $this->title = new Title($title);

        return $this;
    }

    /**
     * Names the branch history starts on, and sorts it among the others
     * (Mermaid's `mainBranchName` and `mainBranchOrder`). Only before
     * anything else happens.
     */
    public function mainBranch(string $name, ?int $order = null): self
    {
        if ([] !== $this->commits || 1 !== \count($this->branches)) {
            throw new InvalidDiagramException('The main branch is named before any commit or branch.');
        }
        self::assertBranchName($name);

        $this->branches = [$name => new Branch($name, order: $order)];
        $this->tips = [$name => null];
        $this->currentBranch = $name;

        return $this;
    }

    /**
     * Adds a branch -> color legend below the graph. Mermaid draws none,
     * and the branch names already sit beside their lanes.
     */
    public function withLegend(): self
    {
        $this->showLegend = true;

        return $this;
    }

    /**
     * Leaves the legend out, which is the default.
     */
    public function withoutLegend(): self
    {
        $this->showLegend = false;

        return $this;
    }

    /**
     * Leaves the branch names out, as Mermaid's `showBranches: false`.
     */
    public function withoutBranchNames(): self
    {
        $this->showBranches = false;

        return $this;
    }

    /**
     * Leaves the commit ids out, as Mermaid's `showCommitLabel: false`.
     */
    public function withoutCommitLabels(): self
    {
        $this->showCommitLabels = false;

        return $this;
    }

    /**
     * Records a commit on the current branch.
     *
     * @param string|null $id      commit id, auto-generated (deterministic short
     *                             hash) when omitted
     * @param string|null $tag     tag to attach to the commit
     * @param CommitType  $type    how the commit is drawn
     * @param string|null $message commit message, kept and written back, not drawn
     */
    public function commit(?string $id = null, ?string $tag = null, CommitType $type = CommitType::Normal, ?string $message = null): self
    {
        self::assertId($id);
        $id ??= $this->nextAutoId();

        if ($this->hasCommit($id)) {
            throw new InvalidDiagramException(\sprintf('Commit id "%s" is already used by another commit.', $id));
        }

        $parent = $this->tips[$this->currentBranch];
        $this->commits[] = new Commit($id, $this->currentBranch, $tag, null === $parent ? [] : [$parent], $type, message: $message);
        $this->tips[$this->currentBranch] = $id;

        return $this;
    }

    /**
     * Copies a commit of another branch onto the current branch.
     *
     * @param string      $id     id of the commit to copy
     * @param string|null $tag    tag to attach to the new commit
     * @param string|null $parent the parent a merge commit is copied against, required for one, as in Mermaid
     */
    public function cherryPick(string $id, ?string $tag = null, ?string $parent = null): self
    {
        $source = null;
        foreach ($this->commits as $commit) {
            if ($commit->id === $id) {
                $source = $commit;
            }
        }

        if (null === $source) {
            throw new InvalidDiagramException(\sprintf('Cannot cherry-pick unknown commit "%s".', $id));
        }
        if (null !== $parent && !\in_array($parent, $source->parents, true)) {
            throw new InvalidDiagramException(\sprintf('Cannot cherry-pick commit "%s" against "%s": it is not one of its parents.', $id, $parent));
        }
        if ($source->isMerge() && null === $parent) {
            throw new InvalidDiagramException(\sprintf('Cannot cherry-pick merge commit "%s" without naming the parent it is copied against, with parent: "...".', $id));
        }
        if ($source->branch === $this->currentBranch) {
            throw new InvalidDiagramException(\sprintf('Cannot cherry-pick commit "%s": it already sits on branch "%s".', $id, $this->currentBranch));
        }

        $tip = $this->tips[$this->currentBranch];
        if (null === $tip) {
            throw new InvalidDiagramException(\sprintf('Cannot cherry-pick onto branch "%s": it has no commits.', $this->currentBranch));
        }

        $pick = $this->nextAutoId();
        $this->commits[] = new Commit($pick, $this->currentBranch, $tag, [$tip], cherryPickOf: $id, cherryPickParent: $parent);
        $this->tips[$this->currentBranch] = $pick;

        return $this;
    }

    /**
     * Creates a branch at the current tip and checks it out.
     *
     * @param int|null $order sorts the lanes, as Mermaid's `order:`; a branch without one keeps its creation order
     */
    public function branch(string $name, ?int $order = null): self
    {
        self::assertBranchName($name);
        if (isset($this->branches[$name])) {
            throw new InvalidDiagramException(\sprintf('Branch "%s" already exists.', $name));
        }

        $this->branches[$name] = new Branch($name, $this->tips[$this->currentBranch], $order);
        $this->tips[$name] = $this->tips[$this->currentBranch];
        $this->currentBranch = $name;

        return $this;
    }

    /**
     * Switches the current branch.
     */
    public function checkout(string $name): self
    {
        if (!isset($this->branches[$name])) {
            throw new InvalidDiagramException(\sprintf('Cannot checkout unknown branch "%s".', $name));
        }

        $this->currentBranch = $name;

        return $this;
    }

    /**
     * Merges the named branch into the current branch.
     *
     * Records a merge commit on the current branch with two parents: the
     * current tip and the tip of the merged branch.
     *
     * @param string|null $id   id of the merge commit, auto-generated when omitted
     * @param string|null $tag  tag to attach to the merge commit
     * @param CommitType  $type how the merge commit is drawn
     */
    public function merge(string $name, ?string $id = null, ?string $tag = null, CommitType $type = CommitType::Normal): self
    {
        if (!isset($this->branches[$name])) {
            throw new InvalidDiagramException(\sprintf('Cannot merge unknown branch "%s".', $name));
        }
        if ($name === $this->currentBranch) {
            throw new InvalidDiagramException(\sprintf('Cannot merge branch "%s" into itself.', $name));
        }

        $theirs = $this->tips[$name];
        if (null === $theirs) {
            throw new InvalidDiagramException(\sprintf('Cannot merge branch "%s": it has no commits.', $name));
        }

        $ours = $this->tips[$this->currentBranch];
        if (null === $ours) {
            throw new InvalidDiagramException(\sprintf('Cannot merge into branch "%s": it has no commits.', $this->currentBranch));
        }
        // Mermaid refuses a merge with nothing to merge.
        if ($ours === $theirs) {
            throw new InvalidDiagramException(\sprintf('Cannot merge branch "%s" into "%s": both have commit "%s" as head.', $name, $this->currentBranch, $ours));
        }
        foreach ($this->commits as $commit) {
            if ($commit->id === $ours && $commit->branch === $name) {
                throw new InvalidDiagramException(\sprintf('Cannot merge branch "%s" into "%s": the head of "%s" is still commit "%s" of "%s", so Mermaid reads it as a merge of "%s" into itself; commit on "%s" first.', $name, $this->currentBranch, $this->currentBranch, $ours, $name, $name, $this->currentBranch));
            }
        }

        self::assertId($id);
        $id ??= $this->nextAutoId();
        if ($this->hasCommit($id)) {
            throw new InvalidDiagramException(\sprintf('Commit id "%s" is already used by another commit.', $id));
        }
        $this->commits[] = new Commit($id, $this->currentBranch, $tag, [$ours, $theirs], $type);
        $this->tips[$this->currentBranch] = $id;

        return $this;
    }

    /**
     * Builds the model and wraps it, ready to render: `->diagram()->toSvg()`.
     */
    public function diagram(): Diagram
    {
        return Diagram::of($this->build());
    }

    /**
     * Builds the immutable graph.
     */
    public function build(): GitGraph
    {
        return new GitGraph($this->direction, array_values($this->branches), $this->commits, $this->title, $this->showLegend, $this->showBranches, $this->showCommitLabels);
    }

    /**
     * Checks that Mermaid can read the branch name: non-empty, on one line,
     * and quotable, so with no double quote and single quote both.
     */
    private static function assertBranchName(string $name): void
    {
        if ('' === $name || 1 === preg_match('/[\r\n]/', $name) || (str_contains($name, '"') && str_contains($name, "'"))) {
            throw new InvalidDiagramException(\sprintf('Branch name "%s" must be non-empty, on one line, and hold no double quote and single quote both.', $name));
        }
    }

    private static function assertId(?string $id): void
    {
        if ('' === $id) {
            throw new InvalidDiagramException('A commit id must be non-empty: leave it out for a generated one.');
        }
    }

    /**
     * Generates a deterministic 7-character hex commit id.
     */
    private function nextAutoId(): string
    {
        return substr(md5('atelier-diagram-commit-'.++$this->autoIdSequence), 0, 7);
    }

    private function hasCommit(string $id): bool
    {
        foreach ($this->commits as $commit) {
            if ($commit->id === $id) {
                return true;
            }
        }

        return false;
    }
}
