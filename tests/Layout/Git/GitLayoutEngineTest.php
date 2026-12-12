<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Git;

use Atelier\Diagram\Exception\InvalidDiagramException;
use Atelier\Diagram\Git\Branch;
use Atelier\Diagram\Git\Commit;
use Atelier\Diagram\Git\GitGraph;
use Atelier\Diagram\Git\GitGraphBuilder;
use Atelier\Diagram\Layout\Git\GitLayoutEngine;
use Atelier\Diagram\Layout\Support\ThemeTextMeasurer;
use Atelier\Diagram\Model\Direction;
use Atelier\Diagram\Renderer\Svg\SvgRenderer;
use Atelier\Diagram\Scene\CircleNode;
use Atelier\Diagram\Scene\NodeInterface;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\Style\TextAnchor;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Tests\ExampleFixtures;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Text\FontWeight;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Section-2.3 end-to-end snapshot: builder -> layout -> SvgRenderer against
 * a frozen fixture. Builder validation and layout edge cases are covered in
 * part 3.3, not here.
 */
#[CoversClass(GitLayoutEngine::class)]
final class GitLayoutEngineTest extends TestCase
{
    use ExampleFixtures;

    public function testGitHistoryRenderingMatchesFrozenSnapshot(): void
    {
        self::loadExample('git-history.php');

        $scene = (new GitLayoutEngine())->layout(buildGitHistory('Release history'), Theme::default());
        $svg = (new SvgRenderer())->render($scene);

        $snapshot = file_get_contents(__DIR__.'/__snapshots__/git-graph.svg');
        $this->assertNotFalse($snapshot);
        $this->assertSame(trim($snapshot), trim($svg));
    }

    public function testCrossLaneEdgesUseRoundedOrthogonalPaths(): void
    {
        self::loadExample('git-history.php');

        $scene = (new GitLayoutEngine())->layout(buildGitHistory('Release history'), Theme::default());
        $paths = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode));

        $this->assertCount(4, $paths);
        foreach ($paths as $path) {
            self::assertStringContainsString(' Q ', $path->data);
            self::assertStringNotContainsString(' C ', $path->data);
        }
    }

    public function testTopToBottomCrossLaneEdgesUseRoundedOrthogonalPaths(): void
    {
        self::loadExample('git-history.php');

        $history = buildGitHistory('Release history');
        $graph = new GitGraph(Direction::TopToBottom, $history->branches, $history->commits, $history->title, $history->showLegend);

        $scene = (new GitLayoutEngine())->layout($graph, Theme::default());
        $paths = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode));

        $this->assertCount(4, $paths);
        foreach ($paths as $path) {
            self::assertStringContainsString(' Q ', $path->data);
            self::assertStringContainsString(' L ', $path->data);
            self::assertStringNotContainsString(' C ', $path->data);
        }
    }

    public function testRejectsCommitOnUnknownBranch(): void
    {
        $graph = new GitGraph(branches: [new Branch('main')], commits: [new Commit('c1', 'ghost')]);

        $this->expectException(InvalidDiagramException::class);
        $this->expectExceptionMessage('Commit "c1" references unknown branch "ghost".');

        (new GitLayoutEngine())->layout($graph, Theme::default());
    }

    public function testRejectsCommitWithUnknownParent(): void
    {
        $graph = new GitGraph(branches: [new Branch('main')], commits: [new Commit('c1', 'main', parents: ['missing'])]);

        $this->expectException(InvalidDiagramException::class);
        $this->expectExceptionMessage('Commit "c1" references unknown parent "missing".');

        (new GitLayoutEngine())->layout($graph, Theme::default());
    }

    public function testALineAcrossLanesPassesNoOtherCommit(): void
    {
        // dev and feat both start at A: the line to feat crosses dev's lane
        // beside B, not through it, and the merge of feat into dev turns
        // after C rather than through it.
        $graph = (new GitGraphBuilder())
            ->commit(id: 'A')
            ->branch('dev')->commit(id: 'B')
            ->checkout('main')->branch('feat')
            ->checkout('dev')->commit(id: 'C')
            ->checkout('feat')->commit(id: 'D')
            ->checkout('main')->commit(id: 'E')
            ->checkout('dev')->merge('feat', id: 'F')
            ->checkout('main')->merge('dev', id: 'G')
            ->build();
        $scene = (new GitLayoutEngine())->layout($graph, Theme::default());

        $dots = array_values(array_filter($scene->nodes, static fn (NodeInterface $node): bool => $node instanceof CircleNode && $node->r > 2.0));
        $this->assertCount(7, $dots);
        $paths = array_values(array_filter($scene->nodes, static fn (NodeInterface $node): bool => $node instanceof PathNode));
        $this->assertCount(4, $paths);
        foreach ($paths as $path) {
            $points = self::points($path);
            [$start, $end] = [$points[0], $points[\count($points) - 1]];
            foreach ($dots as $dot) {
                if (self::near([$dot->cx, $dot->cy], $start) || self::near([$dot->cx, $dot->cy], $end)) {
                    continue;
                }
                for ($i = 1; $i < \count($points); ++$i) {
                    self::assertGreaterThan($dot->r, self::distance([$dot->cx, $dot->cy], $points[$i - 1], $points[$i]), \sprintf('"%s" passes the commit at %s, %s.', $path->data, $dot->cx, $dot->cy));
                }
            }
        }
    }

    public function testLongIdsOfOneLaneStayApart(): void
    {
        $graph = (new GitGraphBuilder())
            ->commit(id: 'feat: add login page')
            ->commit(id: 'fix: null pointer in auth')
            ->commit(id: 'docs')
            ->commit(id: 'chore: bump every dependency')
            ->build();
        $scene = (new GitLayoutEngine())->layout($graph, Theme::default());

        $boxes = self::idBoxes($scene);
        $this->assertCount(4, $boxes);
        for ($i = 1; $i < \count($boxes); ++$i) {
            $this->assertGreaterThan($boxes[$i - 1][2], $boxes[$i][0], 'Two ids of one lane overlap.');
        }
        $this->assertLessThanOrEqual($scene->width, max(array_column($boxes, 2)));
        $this->assertGreaterThanOrEqual(0.0, min(array_column($boxes, 0)));
    }

    public function testTagsOfALowerLaneClearTheIdsAbove(): void
    {
        $graph = (new GitGraphBuilder())
            ->commit(id: 'feat: add login page')
            ->commit(id: 'fix: null pointer in auth')
            ->branch('hotfix')
            ->commit(id: 'hotfix 1', tag: 'v1.0.1-rc.1+build.5')
            ->commit(id: 'hotfix 2', tag: 'v1.0.1')
            ->checkout('main')->merge('hotfix')
            ->build();
        $scene = (new GitLayoutEngine())->layout($graph, Theme::default());

        $lowerLane = max(array_map(static fn (CircleNode $dot): float => $dot->cy, array_filter($scene->nodes, static fn (NodeInterface $node): bool => $node instanceof CircleNode)));
        $idBottom = max(array_map(static fn (array $box): float => $box[3], array_filter(self::idBoxes($scene), static fn (array $box): bool => $box[4] < $lowerLane)));
        $badges = array_values(array_filter($scene->nodes, static fn (NodeInterface $node): bool => $node instanceof RectNode && $node->cornerRadius > 0.0 && $node->height > 10.0));
        $this->assertCount(2, $badges);
        foreach ($badges as $badge) {
            $this->assertGreaterThan($idBottom, $badge->y, 'A tag of the lower lane runs into the ids of the lane above.');
        }
    }

    public function testShowsALegendOnlyWhenAsked(): void
    {
        $builder = (new GitGraphBuilder())->commit()->branch('dev')->commit();
        $names = static fn (Scene $scene): array => array_values(array_map(static fn (TextNode $node): string => $node->text, array_filter($scene->nodes, static fn (NodeInterface $node): bool => $node instanceof TextNode && \in_array($node->text, ['main', 'dev'], true))));

        $this->assertSame(['main', 'dev'], $names((new GitLayoutEngine())->layout($builder->build(), Theme::default())));
        $this->assertSame(['main', 'dev', 'main', 'dev'], $names((new GitLayoutEngine())->layout($builder->withLegend()->build(), Theme::default())));
    }

    public function testLeavesOutBranchNamesAndIdsWhenAsked(): void
    {
        $graph = (new GitGraphBuilder())->commit(id: 'a1')->branch('dev')->commit(id: 'b2')->withoutBranchNames()->withoutCommitLabels()->build();
        $scene = (new GitLayoutEngine())->layout($graph, Theme::default());

        $this->assertSame([], array_filter($scene->nodes, static fn (NodeInterface $node): bool => $node instanceof TextNode));
        $this->assertCount(2, array_filter($scene->nodes, static fn (NodeInterface $node): bool => $node instanceof CircleNode));
    }

    public function testBottomToTopRunsUpwardsWithBranchNamesBelow(): void
    {
        $graph = (new GitGraphBuilder())->direction(Direction::BottomToTop)->commit(id: 'a1')->commit(id: 'a2')->branch('dev')->commit(id: 'b1')->build();
        $scene = (new GitLayoutEngine())->layout($graph, Theme::default());

        $dots = array_values(array_filter($scene->nodes, static fn (NodeInterface $node): bool => $node instanceof CircleNode));
        $this->assertCount(3, $dots);
        $this->assertGreaterThan($dots[1]->cy, $dots[0]->cy);
        $this->assertGreaterThan($dots[2]->cy, $dots[1]->cy);
        $this->assertGreaterThan($dots[0]->cx, $dots[2]->cx);
        foreach (self::branchNames($scene) as $name) {
            $this->assertGreaterThan($dots[0]->cy + $dots[0]->r, $name->y);
            $this->assertLessThanOrEqual($scene->height, $name->y);
        }
    }

    public function testLanesFollowTheBranchOrder(): void
    {
        $graph = (new GitGraphBuilder())
            ->mainBranch('main', 2)
            ->commit()
            ->branch('first', 1)->commit()
            ->branch('unordered')->commit()
            ->build();
        $scene = (new GitLayoutEngine())->layout($graph, Theme::default());

        $byY = self::branchNames($scene);
        usort($byY, static fn (TextNode $a, TextNode $b): int => $a->y <=> $b->y);
        $this->assertSame(['unordered', 'first', 'main'], array_map(static fn (TextNode $node): string => $node->text, $byY));
    }

    public function testAnOrderOfZeroTiesWithTheUnorderedBranchesAsInMermaid(): void
    {
        $graph = (new GitGraphBuilder())
            ->commit()
            ->branch('unordered')->commit()
            ->branch('zero', 0)->commit()
            ->branch('later')->commit()
            ->build();
        $scene = (new GitLayoutEngine())->layout($graph, Theme::default());

        $byY = self::branchNames($scene);
        usort($byY, static fn (TextNode $a, TextNode $b): int => $a->y <=> $b->y);
        $this->assertSame(['main', 'unordered', 'zero', 'later'], array_map(static fn (TextNode $node): string => $node->text, $byY));
    }

    public function testEightBranchesTakeEightColors(): void
    {
        $builder = (new GitGraphBuilder())->commit();
        foreach (range(1, 7) as $n) {
            $builder->checkout('main')->branch('b'.$n)->commit();
        }
        $scene = (new GitLayoutEngine())->layout($builder->build(), Theme::default());

        $colors = array_unique(array_map(static fn (CircleNode $dot): ?string => $dot->style->fill, array_values(array_filter($scene->nodes, static fn (NodeInterface $node): bool => $node instanceof CircleNode))));
        $this->assertCount(8, $colors);
    }

    public function testACherryPickIsJoinedToTheCommitItCopies(): void
    {
        $graph = (new GitGraphBuilder())
            ->commit(id: 'a')
            ->branch('dev')->commit(id: 'd1')->commit(id: 'd2')
            ->checkout('main')->commit(id: 'b')->cherryPick('d1')
            ->build();
        $scene = (new GitLayoutEngine())->layout($graph, Theme::default());

        $dots = [];
        foreach ($scene->nodes as $node) {
            if ($node instanceof CircleNode && null !== $node->style->fill) {
                $dots[] = [$node->cx, $node->cy];
            }
        }
        // a, d1, d2, b, and the pick, which also draws its hollow core.
        [$a, $d1, $d2, $b, $pick] = $dots;
        $paths = array_values(array_filter($scene->nodes, static fn (NodeInterface $node): bool => $node instanceof PathNode));
        $joins = array_filter($paths, static function (PathNode $path) use ($d1, $pick): bool {
            $points = self::points($path);
            $first = $points[0];
            $last = $points[\count($points) - 1];

            return abs($first[0] - $d1[0]) < 0.01 && abs($first[1] - $d1[1]) < 0.01 && abs($last[0] - $pick[0]) < 0.01 && abs($last[1] - $pick[1]) < 0.01;
        });
        $this->assertCount(1, $joins);
        // Coloured as the branch it comes from.
        $this->assertSame(array_values($joins)[0]->style->stroke, array_values(array_filter($scene->nodes, static fn (NodeInterface $node): bool => $node instanceof CircleNode && $node->cx === $d1[0] && $node->cy === $d1[1]))[0]->style->fill);
    }

    public function testTopToBottomLanesStandAsFarApartAsTheirOwnNamesAndLabelsNeed(): void
    {
        $graph = (new GitGraphBuilder())
            ->direction(Direction::TopToBottom)
            ->commit(id: 'a')
            ->branch('x')->commit(id: 'x1')
            ->checkout('main')->branch('a-rather-long-branch-name')->commit(id: 'l1')
            ->checkout('main')->branch('y')->commit(id: 'y1')
            ->checkout('main')->branch('z')->commit(id: 'z1')
            ->build();
        $scene = (new GitLayoutEngine())->layout($graph, Theme::default());

        $names = self::branchNames($scene);
        usort($names, static fn (TextNode $a, TextNode $b): int => $a->x <=> $b->x);
        $gaps = [];
        for ($i = 1; $i < \count($names); ++$i) {
            $gaps[] = $names[$i]->x - $names[$i - 1]->x;
        }
        // The long name widens only the two gaps beside it.
        $this->assertGreaterThan($gaps[0], $gaps[1]);
        $this->assertGreaterThan($gaps[0], $gaps[2]);
        $this->assertEqualsWithDelta($gaps[0], $gaps[3], 0.01);
        $measurer = new ThemeTextMeasurer();
        for ($i = 1; $i < \count($names); ++$i) {
            $room = ($measurer->measureLine($names[$i - 1]->text, $names[$i - 1]->style->fontSize, FontWeight::Bold)->width + $measurer->measureLine($names[$i]->text, $names[$i]->style->fontSize, FontWeight::Bold)->width) / 2.0;
            $this->assertGreaterThan($room, $gaps[$i - 1]);
        }
    }

    /**
     * Eight branches with names side by side over their lanes, a long id
     * on main and tags: the names stand three spacing units apart, and no
     * name, id or tag touches another.
     */
    public function testBranchNamesOverVerticalLanesStandApartAndClearOfIdsAndTags(): void
    {
        foreach ([Direction::TopToBottom, Direction::BottomToTop] as $direction) {
            $builder = (new GitGraphBuilder())->direction($direction)
                ->commit(id: 'init-2026-repository-bootstrap')
                ->branch('develop')->commit(id: 'd1')
                ->branch('feature/auth')->commit(id: 'a1')
                ->checkout('develop')->branch('feature/billing')->commit(id: 'b1')
                ->checkout('develop')->branch('feature/search')->commit(id: 's1')
                ->checkout('main')->branch('hotfix')->commit(id: 'h1', tag: 'v1.0.1')
                ->checkout('main')->merge('hotfix', id: 'm1')
                ->branch('release')->commit(id: 'r1', tag: 'v1.1.0-rc1')
                ->checkout('develop')->branch('experiment')->commit(id: 'e1')
                ->checkout('main')->commit(id: 'm2');
            $theme = Theme::default();
            $scene = (new GitLayoutEngine())->layout($builder->build(), $theme);
            $measurer = new ThemeTextMeasurer();

            $names = self::branchNames($scene);
            usort($names, static fn (TextNode $a, TextNode $b): int => $a->x <=> $b->x);
            $this->assertCount(8, $names);
            for ($i = 1; $i < \count($names); ++$i) {
                $room = ($measurer->measureLine($names[$i - 1]->text, $names[$i - 1]->style->fontSize, FontWeight::Bold)->width + $measurer->measureLine($names[$i]->text, $names[$i]->style->fontSize, FontWeight::Bold)->width) / 2.0;
                $this->assertGreaterThanOrEqual($room + 3.0 * $theme->spacingUnit - 0.01, $names[$i]->x - $names[$i - 1]->x, $names[$i - 1]->text.' and '.$names[$i]->text.' crowd each other.');
            }

            $boxes = [];
            $badges = array_values(array_filter($scene->nodes, static fn (NodeInterface $node): bool => $node instanceof RectNode && $node->width > 2.0 * $theme->spacingUnit));
            foreach ($badges as $badge) {
                $boxes[] = ['tag', $badge->x, $badge->y, $badge->x + $badge->width, $badge->y + $badge->height];
            }
            foreach ($scene->nodes as $node) {
                if (!$node instanceof TextNode) {
                    continue;
                }
                $metrics = $measurer->measureLine($node->text, $node->style->fontSize, $node->style->fontWeight);
                $left = match ($node->style->anchor) {
                    TextAnchor::Middle => $node->x - $metrics->width / 2.0,
                    TextAnchor::End => $node->x - $metrics->width,
                    default => $node->x,
                };
                $box = [$node->text, $left, $node->y - $metrics->ascent, $left + $metrics->width, $node->y - $metrics->ascent + $metrics->height];
                $inBadge = [] !== array_filter($badges, static fn (RectNode $badge): bool => $box[1] >= $badge->x && $box[3] <= $badge->x + $badge->width && $box[2] >= $badge->y && $box[4] <= $badge->y + $badge->height);
                if (!$inBadge) {
                    $boxes[] = $box;
                }
            }
            foreach ($boxes as $i => $a) {
                foreach (\array_slice($boxes, $i + 1) as $b) {
                    $apart = $a[3] <= $b[1] || $b[3] <= $a[1] || $a[4] <= $b[2] || $b[4] <= $a[2];
                    $this->assertTrue($apart, \sprintf('%s and %s overlap (%s).', $a[0], $b[0], $direction->keyword()));
                }
            }
        }
    }

    /**
     * @return list<TextNode>
     */
    private static function branchNames(Scene $scene): array
    {
        return array_values(array_filter($scene->nodes, static fn (NodeInterface $node): bool => $node instanceof TextNode && FontWeight::Bold === $node->style->fontWeight && $node->style->fontSize < 15.0));
    }

    /**
     * Commit ids as boxes: left, top, right, bottom and baseline, left to right.
     *
     * @return list<array{float, float, float, float, float}>
     */
    private static function idBoxes(Scene $scene): array
    {
        $theme = Theme::default();
        $measurer = new ThemeTextMeasurer();
        $boxes = [];
        foreach ($scene->nodes as $node) {
            if ($node instanceof TextNode && $theme->mutedTextColor === $node->style->fill) {
                $metrics = $measurer->measureLine($node->text, $node->style->fontSize);
                $boxes[] = [$node->x - $metrics->width / 2.0, $node->y - $metrics->ascent, $node->x + $metrics->width / 2.0, $node->y - $metrics->ascent + $metrics->height, $node->y];
            }
        }
        usort($boxes, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return $boxes;
    }

    /**
     * The points of a path, control points included.
     *
     * @return list<array{float, float}>
     */
    private static function points(PathNode $path): array
    {
        preg_match_all('/(-?\d+(?:\.\d+)?) (-?\d+(?:\.\d+)?)/', $path->data, $matches, \PREG_SET_ORDER);

        return array_map(static fn (array $match): array => [(float) $match[1], (float) $match[2]], $matches);
    }

    /**
     * @param array{float, float} $a
     * @param array{float, float} $b
     */
    private static function near(array $a, array $b): bool
    {
        return abs($a[0] - $b[0]) < 0.01 && abs($a[1] - $b[1]) < 0.01;
    }

    /**
     * From $point to the segment $a $b.
     *
     * @param array{float, float} $point
     * @param array{float, float} $a
     * @param array{float, float} $b
     */
    private static function distance(array $point, array $a, array $b): float
    {
        [$dx, $dy] = [$b[0] - $a[0], $b[1] - $a[1]];
        $length = $dx * $dx + $dy * $dy;
        $t = 0.0 === $length ? 0.0 : max(0.0, min(1.0, (($point[0] - $a[0]) * $dx + ($point[1] - $a[1]) * $dy) / $length));

        return hypot($point[0] - $a[0] - $t * $dx, $point[1] - $a[1] - $t * $dy);
    }
}
