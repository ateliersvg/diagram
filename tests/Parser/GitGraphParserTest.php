<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Parser;

use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Git\CommitType;
use Atelier\Diagram\Git\GitGraph;
use Atelier\Diagram\Layout\Git\GitLayoutEngine;
use Atelier\Diagram\Model\Direction;
use Atelier\Diagram\Parser\GitGraphParser;
use Atelier\Diagram\Parser\MermaidParser;
use Atelier\Diagram\Parser\Support\QuotedAttributeList;
use Atelier\Diagram\Renderer\Markdown\GitGraphSerializer;
use Atelier\Diagram\Renderer\Svg\SvgRenderer;
use Atelier\Diagram\Tests\ExampleFixtures;
use Atelier\Diagram\Theme\Theme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Section-2.3 parser/builder equivalence: the reference history parsed from
 * Mermaid renders byte-identical SVG to the hand-built graph. Parser error
 * cases are covered in part 3.3, not here.
 */
#[CoversClass(GitGraphParser::class)]
#[CoversClass(QuotedAttributeList::class)]
final class GitGraphParserTest extends TestCase
{
    use ExampleFixtures;

    public function testParsedMermaidRendersIdenticallyToHandBuiltGraph(): void
    {
        self::loadExample('git-history.php');

        $theme = Theme::default();
        $engine = new GitLayoutEngine();
        $renderer = new SvgRenderer();

        $built = $renderer->render($engine->layout(buildGitHistory(), $theme));
        $parsed = $renderer->render($engine->layout((new GitGraphParser())->parse(gitHistoryMermaid()), $theme));

        $this->assertSame($built, $parsed);
    }

    public function testParsesCommitAttributesInEitherOrder(): void
    {
        $graph = (new GitGraphParser())->parse(<<<'MERMAID'
            gitGraph
                commit tag: "v1" id: "a1"
            MERMAID);

        $this->assertSame('a1', $graph->commits[0]->id);
        $this->assertSame('v1', $graph->commits[0]->tag);
    }

    public function testParsesTopToBottomHeaderDirection(): void
    {
        $graph = (new GitGraphParser())->parse("gitGraph TB:\ncommit\n");

        $this->assertSame(Direction::TopToBottom, $graph->direction);
    }

    public function testRejectsUnexpectedHeaderWithStableDiagnostic(): void
    {
        try {
            (new GitGraphParser())->parse("flowchart TD\ncommit\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Expected "gitGraph" header at line 1: "flowchart TD"', $exception->getMessage());
            $this->assertSame('parser.expected_header', $exception->getDiagnostic()->code);
            $this->assertSame('flowchart TD', $exception->getDiagnostic()->source?->content);
            $this->assertSame(1, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(1, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testRejectsUnsupportedStatementWithStableDiagnostic(): void
    {
        try {
            (new GitGraphParser())->parse("gitGraph\nrevert id: \"a1\"\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Unsupported gitGraph syntax at line 2: "revert id: "a1""', $exception->getMessage());
            $this->assertSame('parser.unsupported_syntax', $exception->getDiagnostic()->code);
            $this->assertSame('revert id: "a1"', $exception->getDiagnostic()->source?->content);
            $this->assertSame(2, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(2, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testRejectsInvalidCommitAttributeWithStableDiagnostic(): void
    {
        try {
            (new GitGraphParser())->parse("gitGraph\ncommit type: \"NORMAL\"\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Invalid commit attribute, expected id: "...", tag: "..." or type: NORMAL, REVERSE or HIGHLIGHT at line 2: "commit type: "NORMAL""', $exception->getMessage());
            $this->assertSame('parser.syntax_error', $exception->getDiagnostic()->code);
            $this->assertSame('commit type: "NORMAL"', $exception->getDiagnostic()->source?->content);
            $this->assertSame(2, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(2, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testRejectsDuplicateCommitAttributeWithStableDiagnostic(): void
    {
        try {
            (new GitGraphParser())->parse("gitGraph\ncommit id: \"a1\" id: \"a2\"\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Duplicate commit attribute "id" at line 2: "commit id: "a1" id: "a2""', $exception->getMessage());
            $this->assertSame('parser.syntax_error', $exception->getDiagnostic()->code);
            $this->assertSame(2, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(2, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testRejectsDuplicateBranchWithStableDiagnostic(): void
    {
        try {
            (new GitGraphParser())->parse("gitGraph\nbranch feature\nbranch feature\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Branch "feature" already exists at line 3: "branch feature"', $exception->getMessage());
            $this->assertSame('parser.semantic_error', $exception->getDiagnostic()->code);
            $this->assertSame('branch feature', $exception->getDiagnostic()->source?->content);
            $this->assertSame(3, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(3, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testRejectsDuplicateCommitIdWithStableDiagnostic(): void
    {
        try {
            (new GitGraphParser())->parse("gitGraph\ncommit id: \"a1\"\ncommit id: \"a1\"\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Commit id "a1" is already used by another commit at line 3: "commit id: "a1""', $exception->getMessage());
            $this->assertSame('parser.semantic_error', $exception->getDiagnostic()->code);
            $this->assertSame('commit id: "a1"', $exception->getDiagnostic()->source?->content);
            $this->assertSame(3, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(3, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testRejectsUnknownBranchCheckoutWithStableDiagnostic(): void
    {
        try {
            (new GitGraphParser())->parse("gitGraph\ncheckout feature\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Cannot checkout unknown branch "feature" at line 2: "checkout feature"', $exception->getMessage());
            $this->assertSame('parser.semantic_error', $exception->getDiagnostic()->code);
            $this->assertSame('checkout feature', $exception->getDiagnostic()->source?->content);
            $this->assertSame(2, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(2, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testReadsCommitTypesTaggedMergesAndCherryPicks(): void
    {
        $source = <<<'MERMAID'
            ---
            title: Release train
            ---
            gitGraph
                commit id: "init"
                commit tag: "v1.0" type: HIGHLIGHT
                branch develop
                commit id: "feat"
                commit type: REVERSE
                checkout main
                cherry-pick id: "feat"
                merge develop id: "rel" tag: "v1.1" type: HIGHLIGHT
            MERMAID;

        $graph = (new MermaidParser())->parse($source."\n");
        $this->assertInstanceOf(GitGraph::class, $graph);
        $this->assertSame('Release train', $graph->title?->text);
        $this->assertSame(CommitType::Highlight, $graph->commits[1]->type);
        $this->assertSame(CommitType::Reverse, $graph->commits[3]->type);
        $this->assertSame('feat', $graph->commits[4]->cherryPickOf);
        $this->assertSame(['rel', 'v1.1', CommitType::Highlight], [$graph->commits[5]->id, $graph->commits[5]->tag, $graph->commits[5]->type]);

        // The canonical form is the source itself, and it draws.
        $this->assertSame($source."\n", (new GitGraphSerializer())->serialize($graph));
        $this->assertStringContainsString('cherry-pick: feat', (new SvgRenderer())->render((new GitLayoutEngine())->layout($graph, Theme::default())));
    }

    public function testATypeInsideAQuotedValueIsPartOfTheValue(): void
    {
        $graph = (new GitGraphParser())->parse("gitGraph\ncommit tag: \"type: REVERSE\"\n");

        $this->assertSame('type: REVERSE', $graph->commits[0]->tag);
        $this->assertSame(CommitType::Normal, $graph->commits[0]->type);
    }

    public function testRejectsACherryPickWithoutItsSource(): void
    {
        try {
            (new GitGraphParser())->parse("gitGraph\ncommit\ncherry-pick tag: \"x\"\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('A cherry-pick names the commit it copies with id: "..." at line 3: "cherry-pick tag: "x""', $exception->getMessage());
        }
    }

    public function testRejectsARepeatedType(): void
    {
        try {
            (new GitGraphParser())->parse("gitGraph\ncommit type: REVERSE type: NORMAL\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Duplicate commit attribute "type" at line 2: "commit type: REVERSE type: NORMAL"', $exception->getMessage());
        }
    }
}
