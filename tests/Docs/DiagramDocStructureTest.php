<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Docs;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Enforces the structure of the per-type documentation pages, described in
 * docs/_template/diagram-type.md: the ten H2 sections of template v2 in
 * order and no other, and a complete table of contents.
 */
#[CoversNothing]
final class DiagramDocStructureTest extends TestCase
{
    /**
     * Template v2: H2 section title => its GitHub heading anchor, in order.
     */
    private const array SECTIONS = [
        'When to use' => 'when-to-use',
        'Example' => 'example',
        'Mermaid syntax' => 'mermaid-syntax',
        'Builder API' => 'builder-api',
        'Styling' => 'styling',
        'Layout and options' => 'layout-and-options',
        'Themes' => 'themes',
        'Round-trip' => 'round-trip',
        'Errors' => 'errors',
        'Model' => 'model',
    ];

    /**
     * The per-type documentation pages, in the canonical order.
     *
     * @return iterable<string, array{string}>
     */
    public static function typePages(): iterable
    {
        yield 'flowchart' => ['diagrams/flowchart.md'];
        yield 'state' => ['diagrams/state-diagram.md'];
        yield 'sequence' => ['diagrams/sequence-diagram.md'];
        yield 'class' => ['diagrams/class-diagram.md'];
        yield 'er' => ['diagrams/er-diagram.md'];
        yield 'requirement' => ['diagrams/requirement-diagram.md'];
        yield 'c4' => ['diagrams/c4-diagram.md'];
        yield 'architecture' => ['diagrams/architecture-diagram.md'];
        yield 'block' => ['diagrams/block-diagram.md'];
        yield 'gantt' => ['diagrams/gantt-chart.md'];
        yield 'timeline' => ['diagrams/timeline-diagram.md'];
        yield 'git' => ['diagrams/git-graph.md'];
        yield 'journey' => ['diagrams/journey-diagram.md'];
        yield 'pie' => ['diagrams/pie-chart.md'];
        yield 'venn' => ['diagrams/venn-diagram.md'];
        yield 'mindmap' => ['diagrams/mindmap-diagram.md'];
        yield 'kanban' => ['diagrams/kanban-diagram.md'];
    }

    public function testEveryTypePageIsListed(): void
    {
        $listed = array_map(static fn (array $page): string => $page[0], iterator_to_array(self::typePages()));
        $pages = array_map(static fn (string $file): string => 'diagrams/'.basename($file), glob(\dirname(__DIR__, 2).'/docs/diagrams/*.md') ?: []);

        $this->assertEqualsCanonicalizing(array_values(array_diff($pages, ['diagrams/overview.md'])), array_values($listed));
    }

    #[DataProvider('typePages')]
    public function testPageHasAllRequiredSectionsInOrder(string $docFile): void
    {
        $content = $this->readDoc($docFile);

        $lastPosition = -1;
        foreach (array_keys(self::SECTIONS) as $section) {
            $position = strpos($content, "\n## {$section}\n");
            $this->assertNotFalse($position, "docs/{$docFile} is missing section: ## {$section}");
            $this->assertGreaterThan($lastPosition, $position, "docs/{$docFile} section out of order: ## {$section}");
            $lastPosition = $position;
        }
    }

    #[DataProvider('typePages')]
    public function testPageHasCompleteTableOfContents(string $docFile): void
    {
        $content = $this->readDoc($docFile);

        foreach (self::SECTIONS as $section => $anchor) {
            $this->assertStringContainsString("(#{$anchor})", $content, "docs/{$docFile} table of contents is missing a link to: ## {$section}");
        }
    }

    #[DataProvider('typePages')]
    public function testPageHasNoOtherSection(string $docFile): void
    {
        preg_match_all('/^## (.+)$/m', $this->readDoc($docFile), $matches);
        $this->assertSame(array_keys(self::SECTIONS), $matches[1], "docs/{$docFile} has H2 sections outside template v2");
    }

    private function readDoc(string $docFile): string
    {
        $path = \dirname(__DIR__, 2).'/docs/'.$docFile;
        $content = file_get_contents($path);
        $this->assertNotFalse($content, "cannot read docs/{$docFile}");

        return $content;
    }
}
