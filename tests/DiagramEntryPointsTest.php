<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests;

use Atelier\Diagram\Architecture\ArchitectureDiagramBuilder;
use Atelier\Diagram\Block\BlockDiagramBuilder;
use Atelier\Diagram\C4\C4DiagramBuilder;
use Atelier\Diagram\ClassDiagram\ClassDiagramBuilder;
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Er\ErDiagramBuilder;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Flow\FlowchartBuilder;
use Atelier\Diagram\Git\GitGraphBuilder;
use Atelier\Diagram\Journey\JourneyDiagramBuilder;
use Atelier\Diagram\Kanban\KanbanDiagramBuilder;
use Atelier\Diagram\Layout\Support\ArrowHeadFactory;
use Atelier\Diagram\Mindmap\MindmapDiagramBuilder;
use Atelier\Diagram\Model\ArrowHead;
use Atelier\Diagram\Model\DiagramModel;
use Atelier\Diagram\Parser\MermaidParser;
use Atelier\Diagram\Parser\Support\HeaderMatch;
use Atelier\Diagram\Parser\Support\HeaderParser;
use Atelier\Diagram\Parser\Support\ParseResult;
use Atelier\Diagram\Requirement\RequirementDiagramBuilder;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Sequence\SequenceDiagramBuilder;
use Atelier\Diagram\State\StateDiagramBuilder;
use Atelier\Diagram\Timeline\TimelineDiagramBuilder;
use Atelier\Diagram\Venn\VennDiagramBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Diagram::class)]
#[CoversClass(MermaidParser::class)]
#[CoversClass(ParseResult::class)]
#[CoversClass(HeaderParser::class)]
#[CoversClass(HeaderMatch::class)]
#[CoversClass(Scene::class)]
#[CoversClass(ArrowHeadFactory::class)]
#[CoversClass(ArchitectureDiagramBuilder::class)]
#[CoversClass(BlockDiagramBuilder::class)]
#[CoversClass(C4DiagramBuilder::class)]
#[CoversClass(ClassDiagramBuilder::class)]
#[CoversClass(ErDiagramBuilder::class)]
#[CoversClass(FlowchartBuilder::class)]
#[CoversClass(GitGraphBuilder::class)]
#[CoversClass(JourneyDiagramBuilder::class)]
#[CoversClass(KanbanDiagramBuilder::class)]
#[CoversClass(MindmapDiagramBuilder::class)]
#[CoversClass(RequirementDiagramBuilder::class)]
#[CoversClass(SequenceDiagramBuilder::class)]
#[CoversClass(StateDiagramBuilder::class)]
#[CoversClass(TimelineDiagramBuilder::class)]
#[CoversClass(VennDiagramBuilder::class)]
final class DiagramEntryPointsTest extends TestCase
{
    private const string STYLED = "flowchart LR\n    A[Build] --> B[Ship]\n    style A font-size:20px\n    click A \"https://example.com\"\n    linkStyle 0 interpolate basis\n";

    public function testStrictParsingRejectsPresentationStatements(): void
    {
        $result = Diagram::tryFromMermaid(self::STYLED);

        $this->assertTrue($result->isFailure());
        $this->assertSame(3, $result->getDiagnostic()?->lineNumber());
        $this->assertSame([], $result->getWarnings());

        $this->expectException(ParseException::class);
        Diagram::fromMermaid(self::STYLED);
    }

    public function testLenientParsingRendersTheStructureAndReportsWhatItLeftOut(): void
    {
        $result = Diagram::tryFromMermaid(self::STYLED, strict: false);

        $this->assertTrue($result->isSuccess());
        $this->assertInstanceOf(Diagram::class, $result->getModel());
        $this->assertSame([3, 4, 5], array_map(static fn ($warning): int => $warning->lineNumber(), $result->getWarnings()));
        $this->assertSame("flowchart LR\n    A[Build]\n    B[Ship]\n    A --> B\n", Diagram::fromMermaid(self::STYLED, strict: false)->toMermaid());
    }

    public function testTheParserOffersTheSameLenientMode(): void
    {
        $parser = new MermaidParser();

        $this->assertCount(3, $parser->tryParse(self::STYLED, strict: false)->getWarnings());
        $this->assertTrue($parser->tryParse(self::STYLED)->isFailure());
        $this->assertInstanceOf(DiagramModel::class, $parser->parse(self::STYLED, strict: false));
    }

    public function testLenientParsingStillRejectsUnknownStructure(): void
    {
        $result = Diagram::tryFromMermaid("flowchart LR\n    A --> B\n    A>Flag]\n", strict: false);

        $this->assertTrue($result->isFailure());
        $this->assertSame(3, $result->getDiagnostic()?->lineNumber());
    }

    public function testAccessibilityStatementsReachTheSvgAndTheMermaidOutput(): void
    {
        $diagram = Diagram::fromMermaid("---\ntitle: Pipeline\n---\nflowchart LR\n    accTitle: Deploy pipeline\n    accDescr: Build, then ship\n    A --> B\n");

        $svg = $diagram->toSvg();
        $this->assertStringContainsString('role="img"><title>Deploy pipeline</title><desc>Build, then ship</desc>', $svg);
        $this->assertSame(
            "---\ntitle: Pipeline\n---\nflowchart LR\n    accTitle: Deploy pipeline\n    accDescr: Build, then ship\n    A[A]\n    B[B]\n    A --> B\n",
            $diagram->toMermaid(),
        );
        $this->assertSame("```mermaid\n".$diagram->toMermaid()."```\n", $diagram->toMarkdown());
        $this->assertSame($diagram->toMermaid(), Diagram::fromMermaid($diagram->toMermaid())->toMermaid());
    }

    public function testDescribedAsSetsTheAccessibleNameOfABuiltDiagram(): void
    {
        $plain = Diagram::flowchart()->title('Pipeline')->edge('A', 'B')->diagram();
        $described = $plain->describedAs(description: 'Build, then ship');

        $this->assertStringContainsString('<title>Pipeline</title>', $plain->toSvg());
        $this->assertStringNotContainsString('<desc>', $plain->toSvg());
        $this->assertStringContainsString('<title>Pipeline</title><desc>Build, then ship</desc>', $described->toSvg());
        $this->assertStringContainsString('<title>Deploy</title>', $described->describedAs('Deploy')->toSvg());
        $this->assertStringContainsString("flowchart TD\n    accDescr: Build, then ship\n", $described->toMermaid());
    }

    /**
     * @param \Closure(): Diagram $diagram
     */
    #[DataProvider('builders')]
    public function testEveryBuilderEndsWithDiagram(\Closure $diagram, string $_name): void
    {
        $this->assertStringStartsWith('<?xml', $diagram()->toSvg());
    }

    /**
     * @return iterable<string, array{\Closure(): Diagram, string}>
     */
    public static function builders(): iterable
    {
        yield 'state' => [static fn (): Diagram => Diagram::state()->transition('A', 'B')->diagram(), 'state'];
        yield 'venn' => [static fn (): Diagram => Diagram::venn()->set('A')->set('B')->diagram(), 'venn'];
        yield 'git' => [static fn (): Diagram => Diagram::git()->commit()->diagram(), 'git'];
        yield 'sequence' => [static fn (): Diagram => Diagram::sequence()->message('A', 'B', 'x')->diagram(), 'sequence'];
        yield 'flowchart' => [static fn (): Diagram => Diagram::flowchart()->edge('A', 'B')->diagram(), 'flowchart'];
        yield 'class' => [static fn (): Diagram => Diagram::classDiagram()->class('A')->diagram(), 'class'];
        yield 'er' => [static fn (): Diagram => Diagram::er()->entity('A')->diagram(), 'er'];
        yield 'timeline' => [static fn (): Diagram => Diagram::timeline()->event('x', '2026')->diagram(), 'timeline'];
        yield 'pie' => [static fn (): Diagram => Diagram::pie()->slice('A', 1)->diagram(), 'pie'];
        yield 'gantt' => [static fn (): Diagram => Diagram::gantt()->task('A', '2026-01-05', '1d')->diagram(), 'gantt'];
        yield 'journey' => [static fn (): Diagram => Diagram::journey()->section('S')->task('T', 3, ['Me'])->diagram(), 'journey'];
        yield 'mindmap' => [static fn (): Diagram => Diagram::mindmap()->root('R')->diagram(), 'mindmap'];
        yield 'requirement' => [static fn (): Diagram => Diagram::requirement()->requirement('r', ['id' => '1'])->diagram(), 'requirement'];
        yield 'kanban' => [static fn (): Diagram => Diagram::kanban()->column('todo', 'Todo')->diagram(), 'kanban'];
        yield 'block' => [static fn (): Diagram => Diagram::block()->block('A')->diagram(), 'block'];
        yield 'architecture' => [static fn (): Diagram => Diagram::architecture()->component('A')->diagram(), 'architecture'];
        yield 'c4' => [static fn (): Diagram => Diagram::c4()->person('a', 'A')->diagram(), 'c4'];
    }

    /**
     * Mermaid has no accTitle or accDescr in a block diagram, a mindmap or a
     * kanban board: it rejects them in the first, and reads them as a node
     * or a card in the other two. toMermaid() leaves them out; the SVG
     * keeps them.
     *
     * @param \Closure(): Diagram $diagram
     */
    #[DataProvider('builders')]
    public function testToMermaidWritesAccessibilityOnlyWhereMermaidReadsIt(\Closure $diagram, string $name): void
    {
        if ('venn' === $name) {
            $this->expectNotToPerformAssertions();

            return;
        }
        $described = $diagram()->describedAs('Overview', 'What it shows');
        $mermaid = $described->toMermaid();

        $this->assertStringContainsString('<title>Overview</title><desc>What it shows</desc>', $described->toSvg());
        if (\in_array($name, ['block', 'mindmap', 'kanban'], true)) {
            $this->assertStringNotContainsString('acc', $mermaid);
            $this->assertSame($diagram()->toMermaid(), $mermaid);
        } else {
            $this->assertStringContainsString("    accTitle: Overview\n    accDescr: What it shows\n", $mermaid);
        }
        $this->assertSame($mermaid, Diagram::fromMermaid($mermaid)->toMermaid());
    }

    /**
     * As in Mermaid, a one-line accTitle in a mindmap is a node, and in a
     * kanban board a card, written back as such.
     */
    public function testAMindmapOrKanbanReadsAnAccessibilityLineAsText(): void
    {
        $mindmap = Diagram::fromMermaid("mindmap\n  root\n    accTitle: Hello\n");
        $this->assertSame("mindmap\n  root\n    accTitle: Hello\n", $mindmap->toMermaid());
        $this->assertStringContainsString('>accTitle: Hello</text>', $mindmap->toSvg());
        $this->assertStringNotContainsString('<title>', $mindmap->toSvg());

        $kanban = Diagram::fromMermaid("kanban\n  todo[Todo]\n    accDescr: Hello\n");
        $this->assertSame("kanban\n    todo[Todo]\n        card1[accDescr: Hello]\n", $kanban->toMermaid());
    }

    public function testHeaderResolutionReadsThePreambleWhenNoHeaderIsGiven(): void
    {
        [$source, $header] = HeaderParser::resolve("---\ntitle: T\n---\nflowchart LR\n", null, null);
        $this->assertSame(4, $header->line->number);
        $this->assertSame('T', $header->title);
        $this->assertStringEndsWith('flowchart LR', $source);

        $given = new HeaderMatch($header->line, $header->nextOffset);
        $this->assertSame(['raw', $given], HeaderParser::resolve('raw', null, $given));
    }

    public function testADescriptionThatSpansLinesIsWrittenAsABlockAndReadBack(): void
    {
        $diagram = Diagram::fromMermaid("flowchart LR\n    A --> B\n")->describedAs('Pipeline', "Build first,\nthen ship.");

        $this->assertSame(
            "flowchart LR\n    accTitle: Pipeline\n    accDescr {\n        Build first,\n        then ship.\n    }\n    A[A]\n    B[B]\n    A --> B\n",
            $diagram->toMermaid(),
        );
        $this->assertSame($diagram->toMermaid(), Diagram::fromMermaid($diagram->toMermaid())->toMermaid());
    }

    #[DataProvider('unwritableAccessibility')]
    public function testAccessibilityMermaidCannotHoldIsRejected(?string $title, ?string $description, string $message): void
    {
        $diagram = Diagram::fromMermaid("flowchart LR\n    A --> B\n")->describedAs($title, $description);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        $diagram->toMermaid();
    }

    /**
     * @return iterable<string, array{string|null, string|null, string}>
     */
    public static function unwritableAccessibility(): iterable
    {
        yield 'title on two lines' => ["Deploy\npipeline", null, 'accTitle holds one line'];
        yield 'brace in a description on two lines' => [null, "Build {fast},\nthen ship.", 'cannot hold "}"'];
    }

    public function testAccessibilityKeepsNonAsciiTextOnOneLine(): void
    {
        $diagram = Diagram::fromMermaid("flowchart LR\n    A --> B\n")->describedAs('Ålandą', "Łódź ąę\n");

        $this->assertStringContainsString("    accTitle: Ålandą\n    accDescr: Łódź ąę\n", $diagram->toMermaid());
    }

    public function testBlankLinesOfADescriptionAreFoldedAsMermaidDoes(): void
    {
        $diagram = Diagram::fromMermaid("flowchart LR\n    A --> B\n")->describedAs(description: "Intro\n\nDetails");
        $back = Diagram::fromMermaid($diagram->toMermaid());

        $this->assertSame($diagram->toMermaid(), $back->toMermaid());
        $this->assertStringContainsString("    accDescr {\n        Intro\n        Details\n    }\n", $back->toMermaid());
    }

    #[DataProvider('blankAccessibility')]
    public function testDescribedAsRejectsBlankText(?string $title, ?string $description): void
    {
        $this->expectException(InvalidArgumentException::class);

        Diagram::fromMermaid("flowchart LR\n    A --> B\n")->describedAs($title, $description);
    }

    /**
     * @return iterable<string, array{string|null, string|null}>
     */
    public static function blankAccessibility(): iterable
    {
        yield 'blank title' => [' ', null];
        yield 'empty description' => [null, ''];
    }

    public function testSceneAccessibilityKeepsWhatItIsNotGiven(): void
    {
        $scene = (new Scene(10.0, 10.0, title: 'Title'))->withAccessibility(null, 'Description');

        $this->assertSame(['Title', 'Description'], [$scene->title, $scene->description]);
        $this->assertSame('Other', $scene->withAccessibility('Other', null)->title);
    }

    public function testACrossHeadIsTwoStrokesBehindTheTip(): void
    {
        $factory = new ArrowHeadFactory();
        $cross = $factory->node(ArrowHead::Cross, 100.0, 50.0, 1.0, 0.0, 10.0, 4.0, '#111111', 1.5);

        $this->assertNotNull($cross);
        $this->assertSame('M 90 54 L 98 46 M 90 46 L 98 54', $cross->data);
        $this->assertSame('#111111', $cross->style->stroke);
        $this->assertNull($cross->style->fill);
        $this->assertNull($factory->node(ArrowHead::None, 0.0, 0.0, 1.0, 0.0, 10.0, 4.0, '#111111'));
    }
}
