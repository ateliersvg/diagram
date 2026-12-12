<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Git;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Exception\InvalidDiagramException;
use Atelier\Diagram\Git\Branch;
use Atelier\Diagram\Git\Commit;
use Atelier\Diagram\Git\GitGraph;
use Atelier\Diagram\Git\GitGraphBuilder;
use Atelier\Diagram\Layout\Git\GitLayoutEngine;
use Atelier\Diagram\Model\Direction;
use Atelier\Diagram\Parser\GitGraphParser;
use Atelier\Diagram\Renderer\Markdown\GitGraphSerializer;
use Atelier\Diagram\Scene\CircleNode;
use Atelier\Diagram\Scene\GroupNode;
use Atelier\Diagram\Scene\LineNode;
use Atelier\Diagram\Scene\NodeInterface;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Theme\Theme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(GitGraphBuilder::class)]
#[CoversClass(GitGraphSerializer::class)]
#[CoversClass(GitLayoutEngine::class)]
final class GitGraphFidelityTest extends TestCase
{
    private const string TYPES = <<<'MERMAID'
        gitGraph
            commit id: "a" tag: "v1.0.0"
            commit id: "b" tag: "v1.1.0" type: HIGHLIGHT
            branch dev
            commit id: "c" type: REVERSE
            checkout main
            cherry-pick id: "c"

        MERMAID;

    public function testCommitTypesAndCherryPicksRoundTrip(): void
    {
        $graph = (new GitGraphParser())->parse(self::TYPES);

        $this->assertSame(self::TYPES, (new GitGraphSerializer())->serialize($graph));
    }

    public function testABranchQueuedBehindALaterForkChecksOutABranchAtItsForkPoint(): void
    {
        $graph = (new GitGraphBuilder())
            ->commit('c1')
            ->branch('side')
            ->commit('c2')
            ->branch('next')
            ->checkout('main')
            ->branch('hotfix')
            ->build();

        $mermaid = (new GitGraphSerializer())->serialize($graph);

        $this->assertSame(<<<'MERMAID'
            gitGraph
                commit id: "c1"
                branch side
                commit id: "c2"
                branch next
                checkout main
                branch hotfix

            MERMAID, $mermaid);
        $this->assertEquals($graph, (new GitGraphParser())->parse($mermaid));
    }

    public function testMergingABranchWithoutCommitsOfItsOwnNamesThatBranch(): void
    {
        $graph = (new GitGraphBuilder())
            ->commit('c1')
            ->branch('feat')
            ->checkout('main')
            ->commit('c2')
            ->merge('feat')
            ->build();

        $mermaid = (new GitGraphSerializer())->serialize($graph);

        $this->assertSame(<<<'MERMAID'
            gitGraph
                commit id: "c1"
                branch feat
                checkout main
                commit id: "c2"
                merge feat

            MERMAID, $mermaid);
        $this->assertEquals($graph, (new GitGraphParser())->parse($mermaid));
    }

    public function testEachCommitTypeHasItsOwnMark(): void
    {
        $scene = (new GitLayoutEngine())->layout((new GitGraphParser())->parse(self::TYPES), Theme::default());
        $nodes = $this->flatten($scene);

        $radius = array_values(array_filter($nodes, static fn (NodeInterface $node): bool => $node instanceof CircleNode))[0]->r;

        // The highlighted commit is the one square the size of a dot.
        $squares = array_filter($nodes, static fn (NodeInterface $node): bool => $node instanceof RectNode && $node->width === 2.0 * $radius && $node->height === 2.0 * $radius);
        $this->assertCount(1, $squares);

        // The reverted commit is crossed by two short strokes.
        $strokes = array_filter($nodes, static fn (NodeInterface $node): bool => $node instanceof LineNode && abs($node->x2 - $node->x1) === abs($node->y2 - $node->y1) && abs($node->x2 - $node->x1) < 2.0 * $radius);
        $this->assertCount(2, $strokes);

        // The cherry-pick carries a hollow core: a smaller dot drawn over its own.
        $radii = array_map(static fn (CircleNode $circle): float => $circle->r, array_values(array_filter($nodes, static fn (NodeInterface $node): bool => $node instanceof CircleNode)));
        $this->assertLessThan(max($radii), min($radii));
    }

    public function testNeighbouringTagsMoveTheirCommitsApart(): void
    {
        $short = (new GitLayoutEngine())->layout((new GitGraphBuilder())->commit('c1', 'a')->commit('c2', 'b')->build(), Theme::default());
        $long = (new GitLayoutEngine())->layout((new GitGraphBuilder())->commit('c1', 'release-2026.01.01-final')->commit('c2', 'release-2026.02.01-final')->build(), Theme::default());

        $this->assertGreaterThan($this->commitGap($short), $this->commitGap($long));
    }

    public function testATopToBottomBadgeKeepsClearOfTheLaneToItsLeft(): void
    {
        $graph = (new GitGraphBuilder())
            ->direction(Direction::TopToBottom)
            ->commit('a1')
            ->branch('develop')
            ->commit('d1')
            ->checkout('main')
            ->commit('a2')
            ->checkout('develop')
            ->cherryPick('a2')
            ->build();
        $nodes = $this->flatten((new GitLayoutEngine())->layout($graph, Theme::default()));

        $dots = array_values(array_filter($nodes, static fn (NodeInterface $node): bool => $node instanceof CircleNode));
        $mainLane = $dots[0]->cx;
        usort($dots, static fn (CircleNode $a, CircleNode $b): int => $b->cy <=> $a->cy);
        $pick = $dots[0];
        $badge = array_values(array_filter($nodes, static fn (NodeInterface $node): bool => $node instanceof RectNode && $node->x < $pick->cx && $node->y < $pick->cy && $node->y + $node->height > $pick->cy))[0];
        $this->assertGreaterThan($mainLane + $pick->r, $badge->x);
    }

    public function testADirectionThatKeepsTheAxisIsAccepted(): void
    {
        $graph = (new GitGraphBuilder())->direction(Direction::TopToBottom)->commit()->build();

        $this->assertSame(Direction::TopToBottom, $graph->direction);
    }

    public function testAMergeNeedsExactlyTwoParentsToBeWritten(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('merge commit "m" must have exactly two parents');

        (new GitGraphSerializer())->serialize(new GitGraph(
            branches: [new Branch('main'), new Branch('a', 'c1'), new Branch('b', 'c1')],
            commits: [
                new Commit('c1', 'main'),
                new Commit('c2', 'a', parents: ['c1']),
                new Commit('c3', 'b', parents: ['c1']),
                new Commit('m', 'main', parents: ['c1', 'c2', 'c3']),
            ],
        ));
    }

    /**
     * @return list<NodeInterface>
     */
    private function flatten(Scene $scene): array
    {
        $nodes = [];
        $walk = static function (array $children) use (&$walk, &$nodes): void {
            foreach ($children as $node) {
                $nodes[] = $node;
                if ($node instanceof GroupNode) {
                    $walk($node->children);
                }
            }
        };
        $walk($scene->nodes);

        return $nodes;
    }

    private function commitGap(Scene $scene): float
    {
        $dots = array_values(array_filter($this->flatten($scene), static fn (NodeInterface $node): bool => $node instanceof CircleNode));
        $this->assertGreaterThanOrEqual(2, \count($dots));

        return $dots[1]->cx - $dots[0]->cx;
    }

    public function testMermaidsBranchOrdersMessagesParentsAndSettingsRoundTrip(): void
    {
        $settings = <<<'MERMAID'
            ---
            title: Releases
            config:
              gitGraph:
                mainBranchName: "trunk"
                mainBranchOrder: 2
                showBranches: false
                showCommitLabel: false
            ---
            gitGraph BT:
                commit id: "a" msg: "first: a commit"
                branch dev order: 1
                commit id: "b"
                checkout trunk
                merge dev id: "m"
                branch fix
                cherry-pick id: "m" parent: "b"

            MERMAID;
        $graph = (new GitGraphParser())->parse($settings);
        $this->assertSame($settings, (new GitGraphSerializer())->serialize($graph));

        $alone = (new GitGraphBuilder())->withoutCommitLabels()->commit('a')->build();
        $this->assertStringStartsWith("---\nconfig:\n  gitGraph:\n    showCommitLabel: false\n---\ngitGraph\n", (new GitGraphSerializer())->serialize($alone));
    }

    public function testAMessageOrCherryPickParentWithADoubleQuoteCannotBeWritten(): void
    {
        foreach ([
            'message of commit "a"' => new GitGraph(branches: [new Branch('main')], commits: [new Commit('a', 'main', message: 'say "hi"')]),
            'parent of cherry-pick commit' => self::withCherryPickParent((new GitGraphBuilder())->commit('a')->branch('dev')->commit('b')->checkout('main')->cherryPick('b')->build(), 'x"y'),
        ] as $what => $graph) {
            try {
                (new GitGraphSerializer())->serialize($graph);
                $this->fail('Expected an InvalidArgumentException.');
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString($what, $exception->getMessage());
            }
        }
    }

    public function testABranchNameWithBothQuotesCannotBeWritten(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('branch name "a"b\'c" must be non-empty, on one line, and hold no double quote and single quote both');

        (new GitGraphSerializer())->serialize(new GitGraph(branches: [new Branch('a"b\'c')], commits: []));
    }

    /**
     * Mermaid's lexer takes a keyword, a name starting with a digit and one
     * starting with "title" for something else: they are quoted, in single
     * quotes when they hold a double quote, and read back the same.
     */
    public function testABranchNameMermaidWouldMisreadIsQuoted(): void
    {
        $builder = (new GitGraphBuilder())->commit();
        foreach (['commit', 'cherry-pick', 'HIGHLIGHT', 'TB', 'gitGraph', '2024-fix', '1.0', 'titles', 'a"b', 'commitment', 'tb', 'a1'] as $name) {
            $builder->branch($name)->commit()->checkout('main')->merge($name);
        }
        $mermaid = $builder->diagram()->toMermaid();

        foreach (['"commit"', '"cherry-pick"', '"HIGHLIGHT"', '"TB"', '"gitGraph"', '"2024-fix"', '"1.0"', '"titles"', "'a\"b'"] as $quoted) {
            $this->assertStringContainsString('    branch '.$quoted."\n", $mermaid);
            $this->assertStringContainsString('    merge '.$quoted."\n", $mermaid);
        }
        foreach (['commitment', 'tb', 'a1'] as $bare) {
            $this->assertStringContainsString('    branch '.$bare."\n", $mermaid);
        }
        $this->assertSame($mermaid, Diagram::fromMermaid($mermaid)->toMermaid());
    }

    public function testAGitGraphDoesNotRunRightToLeft(): void
    {
        $this->expectException(InvalidDiagramException::class);

        (new GitGraphBuilder())->direction(Direction::RightToLeft);
    }

    private static function withCherryPickParent(GitGraph $graph, string $parent): GitGraph
    {
        $commits = array_map(static fn (Commit $commit): Commit => null === $commit->cherryPickOf ? $commit : new Commit($commit->id, $commit->branch, $commit->tag, $commit->parents, $commit->type, $commit->cherryPickOf, cherryPickParent: $parent), $graph->commits);

        return new GitGraph($graph->direction, $graph->branches, $commits);
    }
}
