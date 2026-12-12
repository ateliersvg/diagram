<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Parser\Support\ParserDiagnostic;
use Atelier\Diagram\Theme\Theme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Diagram::class)]
final class DiagramThemeTest extends TestCase
{
    private const string DARK_SOURCE = "---\nconfig:\n  theme: dark\n---\nflowchart LR\n    A --> B\n";

    public function testTheSourceThemeAppliesWhenNoneIsGiven(): void
    {
        $diagram = Diagram::fromMermaid(self::DARK_SOURCE);
        $plain = Diagram::fromMermaid("flowchart LR\n    A --> B\n");

        $this->assertEquals(Theme::dark(), $diagram->getTheme());
        $this->assertSame($plain->toSvg(Theme::dark()), $diagram->toSvg());
        $this->assertSame($plain->toSvg(Theme::dark()), $diagram->toSvgDocument()->toString());
    }

    public function testAThemeGivenToTheRendererWinsOverTheSourceTheme(): void
    {
        $diagram = Diagram::fromMermaid("%%{init: {'theme': 'dark'}}%%\nflowchart LR\n    A --> B\n");
        $plain = Diagram::fromMermaid("flowchart LR\n    A --> B\n");
        $path = sys_get_temp_dir().'/atelier-diagram-theme-'.uniqid().'.svg';

        try {
            $diagram->saveSvg($path, Theme::blueprint());

            $this->assertSame($plain->toSvg(Theme::blueprint()), $diagram->toSvg(Theme::blueprint()));
            $this->assertSame($plain->toSvg(Theme::blueprint()), file_get_contents($path));
        } finally {
            @unlink($path);
        }
    }

    public function testADiagramWithoutAThemeRendersWithTheDefaultTheme(): void
    {
        $diagram = Diagram::fromMermaid("flowchart LR\n    A --> B\n");

        $this->assertNull($diagram->getTheme());
        $this->assertSame($diagram->toSvg(Theme::default()), $diagram->toSvg());
    }

    public function testWithThemeSetsTheThemeOfACopyAndNullDropsIt(): void
    {
        $plain = Diagram::of(Diagram::flowchart()->node('A')->build());
        $themed = $plain->withTheme(Theme::mono());

        $this->assertNull($plain->getTheme());
        $this->assertEquals(Theme::mono(), $themed->getTheme());
        $this->assertSame($plain->toSvg(Theme::mono()), $themed->toSvg());
        $this->assertNull($themed->withTheme(null)->getTheme());
        $this->assertEquals(Theme::mono(), $themed->describedAs('Flow')->getTheme());
    }

    public function testTryFromMermaidKeepsTheSourceThemeAndReportsWhatItIgnores(): void
    {
        $result = Diagram::tryFromMermaid("---\nconfig:\n  theme: neutral\n  look: handDrawn\n---\nflowchart LR\n    A --> B\n");
        $diagram = $result->getModel();

        $this->assertInstanceOf(Diagram::class, $diagram);
        $this->assertEquals(Theme::neutral(), $diagram->getTheme());
        $this->assertSame(['Ignored setting look'], array_map(static fn (ParserDiagnostic $warning): string => $warning->message, $result->getWarnings()));
    }

    #[DataProvider('mermaidThemes')]
    public function testToMermaidWritesAMermaidThemeInTheFrontmatter(Diagram $diagram, string $expected): void
    {
        $this->assertSame($expected, $diagram->toMermaid());
        $this->assertSame("```mermaid\n".$expected."```\n", $diagram->toMarkdown());
        $this->assertEquals($diagram->getTheme(), Diagram::fromMermaid($expected)->getTheme());
    }

    /**
     * @return iterable<string, array{Diagram, string}>
     */
    public static function mermaidThemes(): iterable
    {
        yield 'from the source' => [
            Diagram::fromMermaid(self::DARK_SOURCE),
            "---\nconfig:\n  theme: dark\n---\nflowchart LR\n    A[A]\n    B[B]\n    A --> B\n",
        ];
        yield 'after the title' => [
            Diagram::fromMermaid("---\ntitle: Flow\n---\n%%{init: {'theme': 'default'}}%%\nflowchart LR\n    A --> B\n"),
            "---\ntitle: Flow\nconfig:\n  theme: default\n---\nflowchart LR\n    A[A]\n    B[B]\n    A --> B\n",
        ];
        // One config map holds the theme and the git graph settings: two would be a duplicated key Mermaid rejects.
        yield 'beside git graph settings, from frontmatter' => [
            Diagram::fromMermaid("---\ntitle: Release\nconfig:\n  theme: dark\n  gitGraph:\n    mainBranchName: trunk\n---\ngitGraph\n    commit\n"),
            "---\ntitle: Release\nconfig:\n  theme: dark\n  gitGraph:\n    mainBranchName: \"trunk\"\n---\ngitGraph\n    commit\n",
        ];
        yield 'beside git graph settings, from an init directive' => [
            Diagram::fromMermaid("%%{init: {\"theme\": \"dark\", \"gitGraph\": {\"showBranches\": false}}}%%\ngitGraph\n    commit\n"),
            "---\nconfig:\n  theme: dark\n  gitGraph:\n    showBranches: false\n---\ngitGraph\n    commit\n",
        ];
        yield 'set from PHP, with an accessible title' => [
            Diagram::of(Diagram::flowchart()->node('A')->build())->withTheme(Theme::neutral())->describedAs('Flow'),
            "---\nconfig:\n  theme: neutral\n---\nflowchart TD\n    accTitle: Flow\n    A[A]\n",
        ];
    }

    public function testToMermaidLeavesOutAThemeMermaidDoesNotKnow(): void
    {
        $diagram = Diagram::fromMermaid("flowchart LR\n    A --> B\n");

        $this->assertSame($diagram->toMermaid(), $diagram->withTheme(Theme::blueprint())->toMermaid());
        $this->assertSame($diagram->toMarkdown(), $diagram->withTheme(Theme::dark()->withFont('Inter, sans-serif'))->toMarkdown());
    }
}
