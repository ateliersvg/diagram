<?php

declare(strict_types=1);

namespace Atelier\Diagram\Renderer\Markdown;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Git\Branch;
use Atelier\Diagram\Git\Commit;
use Atelier\Diagram\Git\CommitType;
use Atelier\Diagram\Git\GitGraph;
use Atelier\Diagram\Git\GitGraphBuilder;
use Atelier\Diagram\Model\Direction;

/**
 * Serializes a GitGraph to canonical Mermaid gitGraph source.
 *
 * The model stores branches and commits, not the original statement
 * sequence, so the serializer reconstructs one: it replays the commits in
 * operation order, simulating branch tips, and emits `branch` statements
 * as soon as a branch's creation point (its createdAt commit) has been
 * replayed, plus `checkout` statements whenever the current branch must
 * change. The emitted sequence is canonical, not the user's original --
 * equivalence is by round-trip: parsing it back yields the same model
 * (same branches, commits, parents, tips).
 *
 * Commit ids equal to the GitGraphBuilder auto-id sequence are omitted so
 * that re-parsing regenerates them; this also keeps the ids of merge
 * commits stable, since the `merge` statement cannot carry an explicit id.
 *
 * The title goes in a frontmatter block, with the settings Mermaid reads
 * from its `config:` block: the name and order of the initial branch
 * when they are not the defaults, and `showBranches` / `showCommitLabel`
 * when they are off. The legend flag is not serialized: Mermaid has no
 * legend. A graph that cannot be expressed in the parser subset (initial
 * branch created from a commit, parents inconsistent with replay tips,
 * ...) throws an InvalidArgumentException.
 *
 * @internal used by MarkdownRenderer
 */
final class GitGraphSerializer
{
    /**
     * Words Mermaid's git graph lexer reads as keywords wherever they
     * stand, so not as a bare branch name.
     */
    private const array BRANCH_KEYWORDS = ['branch', 'checkout', 'cherry-pick', 'commit', 'gitGraph', 'merge', 'switch', 'BT', 'HIGHLIGHT', 'LR', 'NORMAL', 'REVERSE', 'TB'];

    /**
     * @var list<string>
     */
    private array $lines = [];

    /**
     * Simulated tip commit id per created branch, null when commitless.
     *
     * @var array<string, string|null>
     */
    private array $tips = [];

    /**
     * Branches not yet created in the replay, in creation order.
     *
     * @var list<Branch>
     */
    private array $pending = [];

    /**
     * @var array<string, Commit>
     */
    private array $commitsById = [];

    /**
     * @var array<string, true>
     */
    private array $emitted = [];

    private string $current = GitGraphBuilder::INITIAL_BRANCH;

    private int $autoIdCount = 0;

    public function serialize(GitGraph $graph): string
    {
        $initial = $graph->branches[0] ?? null;
        if (null === $initial || null !== $initial->createdAt) {
            throw new InvalidArgumentException('Cannot render git graph to Mermaid: the first branch must be the initial one, created from no commit.');
        }
        foreach ($graph->branches as $branch) {
            $this->assertSerializableBranch($branch);
        }

        $this->lines = [...$this->frontmatter($graph, $initial), match ($graph->direction) {
            Direction::TopToBottom => 'gitGraph TB:',
            Direction::BottomToTop => 'gitGraph BT:',
            default => 'gitGraph',
        }];
        $this->tips = [$initial->name => null];
        $this->pending = \array_slice($graph->branches, 1);
        $this->commitsById = [];
        $this->emitted = [];
        $this->current = $initial->name;
        $this->autoIdCount = 0;

        foreach ($graph->commits as $commit) {
            $this->commitsById[$commit->id] = $commit;
        }

        $this->createReadyBranches();

        foreach ($graph->commits as $commit) {
            if (isset($this->emitted[$commit->id])) {
                throw new InvalidArgumentException(\sprintf('Cannot render git graph to Mermaid: commit id "%s" is used by two commits.', $commit->id));
            }
            if (!\array_key_exists($commit->branch, $this->tips)) {
                throw new InvalidArgumentException(\sprintf('Cannot render git graph to Mermaid: commit "%s" sits on branch "%s", which is not created at that point of the history.', $commit->id, $commit->branch));
            }

            $this->checkout($commit->branch);

            if ($commit->isMerge()) {
                $this->emitMerge($commit);
            } else {
                $this->emitCommit($commit);
            }

            $this->tips[$commit->branch] = $commit->id;
            $this->emitted[$commit->id] = true;
            $this->createReadyBranches();
        }

        if ([] !== $this->pending) {
            throw new InvalidArgumentException(\sprintf('Cannot render git graph to Mermaid: branch "%s" is created from commit "%s", which does not exist.', $this->pending[0]->name, (string) $this->pending[0]->createdAt));
        }

        return implode("\n", $this->lines)."\n";
    }

    /**
     * Creates pending branches, in creation order, as soon as their
     * creation point has been replayed (immediately for branches created
     * before any commit).
     */
    private function createReadyBranches(): void
    {
        while ([] !== $this->pending) {
            $branch = $this->pending[0];
            if (null !== $branch->createdAt && !isset($this->emitted[$branch->createdAt])) {
                return;
            }

            // `branch` forks from the current tip: stand on a branch whose
            // tip is the creation point.
            if ($this->tips[$this->current] !== $branch->createdAt) {
                $this->checkout($this->findBranchWithTip($branch->createdAt, $branch->name));
            }

            $this->lines[] = '    branch '.self::name($branch->name).(null === $branch->order ? '' : ' order: '.$branch->order);
            $this->tips[$branch->name] = $branch->createdAt;
            $this->current = $branch->name;
            array_shift($this->pending);
        }
    }

    private function emitCommit(Commit $commit): void
    {
        $parent = $commit->parents[0] ?? null;
        if (\count($commit->parents) > 1 || $this->tips[$commit->branch] !== $parent) {
            throw new InvalidArgumentException(\sprintf('Cannot render git graph to Mermaid: the parents of commit "%s" do not match the tip of branch "%s" at that point of the history.', $commit->id, $commit->branch));
        }

        if (null !== $commit->cherryPickOf) {
            if ($commit->id !== $this->nextAutoId()) {
                throw new InvalidArgumentException(\sprintf('Cannot render git graph to Mermaid: the id of cherry-pick commit "%s" cannot be expressed -- the cherry-pick statement only carries auto-generated ids.', $commit->id));
            }
            $this->assertSerializableValue($commit->cherryPickOf, \sprintf('source of cherry-pick commit "%s"', $commit->id));
            ++$this->autoIdCount;
            $parent = '';
            if (null !== $commit->cherryPickParent) {
                $this->assertSerializableValue($commit->cherryPickParent, \sprintf('parent of cherry-pick commit "%s"', $commit->id));
                $parent = \sprintf(' parent: "%s"', $commit->cherryPickParent);
            }
            $this->lines[] = \sprintf('    cherry-pick id: "%s"', $commit->cherryPickOf).$parent.$this->tagAndType($commit);

            return;
        }

        $message = '';
        if (null !== $commit->message) {
            $this->assertSerializableValue($commit->message, \sprintf('message of commit "%s"', $commit->id));
            $message = \sprintf(' msg: "%s"', $commit->message);
        }
        $this->lines[] = '    commit'.$this->id($commit).$message.$this->tagAndType($commit);
    }

    /**
     * The title, and the settings that read back the same graph: the
     * name and order of the initial branch, and the labels left out.
     *
     * @return list<string>
     */
    private function frontmatter(GitGraph $graph, Branch $initial): array
    {
        $settings = [];
        if (GitGraphBuilder::INITIAL_BRANCH !== $initial->name) {
            $settings[] = '    mainBranchName: "'.$initial->name.'"';
        }
        if (null !== $initial->order) {
            $settings[] = '    mainBranchOrder: '.$initial->order;
        }
        if (!$graph->showBranches) {
            $settings[] = '    showBranches: false';
        }
        if (!$graph->showCommitLabels) {
            $settings[] = '    showCommitLabel: false';
        }

        $lines = MermaidSerializable::frontmatter($graph->title, 'git graph');
        if ([] === $settings) {
            return $lines;
        }

        // Opened by the title's block, or on its own; closed after the settings.
        $head = [] === $lines ? ['---'] : \array_slice($lines, 0, -1);

        return [...$head, 'config:', '  gitGraph:', ...$settings, '---'];
    }

    /**
     * The id attribute, left out when a re-parse generates the same id.
     */
    private function id(Commit $commit): string
    {
        if ($commit->id === $this->nextAutoId()) {
            ++$this->autoIdCount;

            return '';
        }

        $this->assertSerializableValue($commit->id, \sprintf('id of commit "%s"', $commit->id));

        return \sprintf(' id: "%s"', $commit->id);
    }

    private function tagAndType(Commit $commit): string
    {
        $attributes = '';
        if (null !== $commit->tag) {
            $this->assertSerializableValue($commit->tag, \sprintf('tag of commit "%s"', $commit->id));
            $attributes .= \sprintf(' tag: "%s"', $commit->tag);
        }

        return CommitType::Normal === $commit->type ? $attributes : $attributes.' type: '.$commit->type->value;
    }

    private function emitMerge(Commit $commit): void
    {
        if (2 !== \count($commit->parents)) {
            throw new InvalidArgumentException(\sprintf('Cannot render git graph to Mermaid: merge commit "%s" must have exactly two parents.', $commit->id));
        }
        if ($this->tips[$commit->branch] !== $commit->parents[0]) {
            throw new InvalidArgumentException(\sprintf('Cannot render git graph to Mermaid: the first parent of merge commit "%s" is not the tip of branch "%s" at that point of the history.', $commit->id, $commit->branch));
        }
        $this->lines[] = '    merge '.self::name($this->findBranchWithTip($commit->parents[1], $commit->branch)).$this->id($commit).$this->tagAndType($commit);
    }

    /**
     * Finds a created branch (other than $exclude) whose simulated tip is
     * $tip, preferring the branch the tip commit was made on.
     */
    private function findBranchWithTip(?string $tip, string $exclude): string
    {
        if (null !== $tip) {
            $owner = ($this->commitsById[$tip] ?? null)?->branch;
            if (null !== $owner && $owner !== $exclude && ($this->tips[$owner] ?? false) === $tip) {
                return $owner;
            }
        }

        foreach ($this->tips as $name => $candidate) {
            if ($candidate === $tip && $name !== $exclude) {
                return $name;
            }
        }

        throw new InvalidArgumentException(\sprintf('Cannot render git graph to Mermaid: no branch has commit "%s" as tip when it is needed as a fork or merge point.', $tip ?? '(none)'));
    }

    private function checkout(string $branch): void
    {
        if ($branch !== $this->current) {
            $this->lines[] = '    checkout '.self::name($branch);
            $this->current = $branch;
        }
    }

    /**
     * The next id GitGraphBuilder::nextAutoId() would generate on re-parse.
     * Must mirror that (private, deterministic) sequence exactly.
     */
    private function nextAutoId(): string
    {
        return substr(md5('atelier-diagram-commit-'.($this->autoIdCount + 1)), 0, 7);
    }

    private function assertSerializableBranch(Branch $branch): void
    {
        if ('' === $branch->name || 1 === preg_match('/[\r\n]/', $branch->name) || (str_contains($branch->name, '"') && str_contains($branch->name, "'"))) {
            throw new InvalidArgumentException(\sprintf('Cannot render git graph to Mermaid: branch name "%s" must be non-empty, on one line, and hold no double quote and single quote both.', $branch->name));
        }
    }

    /**
     * A branch name as Mermaid reads it: bare when it is a plain reference
     * Mermaid's lexer does not take for something else (a keyword, a
     * number, a title), quoted otherwise, in single quotes when it holds a
     * double quote.
     */
    private static function name(string $name): string
    {
        if (1 === preg_match('/^[a-zA-Z_](?:[-.\/\w]*[-\w])?$/', $name) && !\in_array($name, self::BRANCH_KEYWORDS, true) && !str_starts_with($name, 'title')) {
            return $name;
        }

        return str_contains($name, '"') ? "'".$name."'" : '"'.$name.'"';
    }

    private function assertSerializableValue(string $value, string $what): void
    {
        if (str_contains($value, '"') || 1 === preg_match('/[\r\n]/', $value)) {
            throw new InvalidArgumentException(\sprintf('Cannot render git graph to Mermaid: the %s must not contain quotes or newlines.', $what));
        }
    }
}
