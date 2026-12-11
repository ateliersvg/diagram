<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Sequence;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Layout\Sequence\SequenceLayoutEngine;
use Atelier\Diagram\Model\LineStyle;
use Atelier\Diagram\Renderer\Svg\SvgRenderer;
use Atelier\Diagram\Scene\LineNode;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Sequence\Message;
use Atelier\Diagram\Sequence\Participant;
use Atelier\Diagram\Sequence\SequenceBlockBranch;
use Atelier\Diagram\Sequence\SequenceBlockKind;
use Atelier\Diagram\Sequence\SequenceDiagram;
use Atelier\Diagram\Sequence\SequenceDiagramBuilder;
use Atelier\Diagram\Tests\ExampleFixtures;
use Atelier\Diagram\Theme\Theme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SequenceLayoutEngine::class)]
final class SequenceLayoutEngineTest extends TestCase
{
    use ExampleFixtures;

    public function testRendersParticipantTracksMessagesAndSelfMessage(): void
    {
        self::loadExample('sequence-workflow.php');

        $svg = (new SvgRenderer())->render((new SequenceLayoutEngine())->layout(buildSequenceWorkflow(), Theme::default()));

        $snapshot = file_get_contents(__DIR__.'/__snapshots__/sequence-workflow.svg');
        $this->assertNotFalse($snapshot);
        $this->assertSame(trim($snapshot), trim($svg));
    }

    public function testFragmentsActivationsBranchesAndSelfMessagesAreRenderableFeatures(): void
    {
        $diagram = (new SequenceDiagramBuilder())
            ->participant('User')
            ->participant('Api')
            ->message('User', 'Api', 'Start')
            ->activate('Api')
            ->message('Api', 'Api', 'Validate internally')
            ->message('Api', 'User', 'Done')
            ->deactivate('Api')
            ->block(SequenceBlockKind::Alt, 'happy path', 0, 2, [
                new SequenceBlockBranch('happy path', 0, 1),
                new SequenceBlockBranch('fallback', 2, 2),
            ])
            ->build();

        $scene = (new SequenceLayoutEngine())->layout($diagram, Theme::default());

        $paths = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode));
        $this->assertNotEmpty(array_filter($paths, static fn (PathNode $node): bool => str_contains($node->data, 'V')));

        $smallRects = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && $node->width < 12.0));
        $this->assertNotEmpty($smallRects);

        $wideRects = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && $node->width > 200.0));
        $this->assertNotEmpty($wideRects);

        $dashedSeparators = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof LineNode && LineStyle::Solid !== $node->style->lineStyle));
        $this->assertNotEmpty($dashedSeparators);

        $texts = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode));
        $this->assertNotEmpty(array_filter($texts, static fn (TextNode $node): bool => 'alt happy path' === $node->text));
        $this->assertNotEmpty(array_filter($texts, static fn (TextNode $node): bool => 'fallback' === $node->text));
        $this->assertNotEmpty(array_filter($texts, static fn (TextNode $node): bool => 'Validate internally' === $node->text));
    }

    public function testBlockFramesAreOutlinesWithoutBackgroundFill(): void
    {
        $theme = Theme::dark();
        $diagram = (new SequenceDiagramBuilder())
            ->participant('User')
            ->participant('Api')
            ->message('User', 'Api', 'Start')
            ->message('Api', 'User', 'Done')
            ->block(SequenceBlockKind::Alt, 'happy path', 0, 1)
            ->build();

        $scene = (new SequenceLayoutEngine())->layout($diagram, $theme);

        $rects = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode));
        $frames = array_values(array_filter($rects, static fn (RectNode $node): bool => $theme->mutedTextColor === $node->style->stroke));
        $this->assertNotEmpty($frames);
        foreach ($frames as $frame) {
            $this->assertNull($frame->style->fill);
        }
        $this->assertEmpty(array_filter($rects, static fn (RectNode $node): bool => '#f8fafc' === $node->style->fill));
    }

    public function testFragmentAndBranchLabelsReserveSpaceBeforeMessages(): void
    {
        self::loadExample('sequence-workflow.php');

        $scene = (new SequenceLayoutEngine())->layout(buildSequenceWorkflow(), Theme::default());
        $texts = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode));

        $byText = [];
        foreach ($texts as $text) {
            $byText[$text->text] = $text;
        }

        $this->assertArrayHasKey('manual review', $byText);
        $this->assertArrayHasKey('Review order', $byText);
        $this->assertGreaterThan(14.0, $byText['Review order']->y - $byText['manual review']->y);
        $this->assertArrayHasKey('loop status polling', $byText);
        $this->assertArrayHasKey('Show status', $byText);
        $this->assertGreaterThan(14.0, $byText['Show status']->y - $byText['loop status polling']->y);
    }

    public function testParticipantsKeyedOtherwiseThanByPositionKeepTheirLanes(): void
    {
        $diagram = new SequenceDiagram([1 => new Participant('a', 'Alice'), 2 => new Participant('b', 'Bob')], [new Message('a', 'b', 'hi')]);

        $headers = [];
        foreach ((new SequenceLayoutEngine())->layout($diagram, Theme::default())->nodes as $node) {
            if ($node instanceof TextNode && \in_array($node->text, ['Alice', 'Bob'], true)) {
                $headers[$node->text] = $node->x;
            }
        }
        $this->assertCount(2, $headers);
        $this->assertGreaterThan($headers['Alice'], $headers['Bob']);
    }

    public function testParticipantsMessagesAndNotesBreakAtNewlines(): void
    {
        $diagram = Diagram::fromMermaid("sequenceDiagram\n    actor U as The<br>user\n    participant F as Front<br/>End\n    U->>F: GET /orders<br>with cookie\n    Note over U,F: one<br>two")->getModel();
        $this->assertInstanceOf(SequenceDiagram::class, $diagram);
        $scene = (new SequenceLayoutEngine())->layout($diagram, Theme::default());
        $texts = array_values(array_map(static fn (TextNode $node): string => $node->text, array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode)));

        foreach (['The', 'user', 'Front', 'End', 'GET /orders', 'with cookie', 'one', 'two'] as $line) {
            $this->assertContains($line, $texts);
        }
    }

    public function testAMessageLabelWrapsToTheLanesItSpans(): void
    {
        $diagram = Diagram::fromMermaid("sequenceDiagram\n    participant A as API\n    participant D as Database\n    participant E as Elsewhere\n    A->>D: SELECT * FROM orders WHERE id = 42\n    A->>A: Validate the order against the business rules\n    A->>E: done")->getModel();
        $this->assertInstanceOf(SequenceDiagram::class, $diagram);
        $theme = Theme::default();
        $scene = (new SequenceLayoutEngine())->layout($diagram, $theme);

        $boxes = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && $theme->backgroundColor === $node->style->fill));
        $headers = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && $theme->nodeFillColor === $node->style->fill));
        $pitch = $headers[1]->x - $headers[0]->x;
        $this->assertCount(3, $boxes);
        $this->assertLessThanOrEqual($pitch, $boxes[0]->width);
        $this->assertLessThanOrEqual($pitch, $boxes[1]->width);
        $this->assertGreaterThan(2.0 * 1.16 * 0.88 * $theme->fontSize, $boxes[0]->height);
    }
}
