<?php

declare(strict_types=1);

namespace Atelier\Diagram\Gantt;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Model\Title;

/**
 * Builds a GanttChart:
 *
 *     Diagram::gantt()
 *         ->title('Release')
 *         ->section('Design')
 *         ->task('Research', '2026-01-05', '10d', id: 'research')
 *         ->task('Prototype', 'after research', '2w', tags: [GanttTag::Active])
 *         ->section('Build')
 *         ->task('API', null, '3w')
 *         ->diagram()
 *         ->toSvg();
 *
 * A start is a date, `after` other tasks, or null for the end of the task
 * before; an end is a date, a duration such as `3d`, or `until` other
 * tasks. Dates written as strings follow dateFormat(), so set it first.
 */
final class GanttChartBuilder
{
    private ?Title $title = null;
    private ?GanttDateFormat $dateFormat;
    private ?GanttAxisFormat $axisFormat = null;
    private ?GanttTickInterval $tickInterval = null;

    /**
     * @var list<array{string, list<GanttTask>}>
     */
    private array $sections = [];

    public function __construct()
    {
        $this->dateFormat = new GanttDateFormat();
    }

    public function title(string $title): self
    {
        $this->title = new Title($title);

        return $this;
    }

    /**
     * The dayjs format of the dates, `YYYY-MM-DD` by default. Null writes
     * none, as a Mermaid source without a dateFormat line: a start is then
     * read as `YYYY-MM-DD`, and an end cannot be a date.
     */
    public function dateFormat(?string $format): self
    {
        $this->dateFormat = null === $format ? null : new GanttDateFormat($format);

        return $this;
    }

    /**
     * How the axis writes a date, `%Y-%m-%d` by default.
     */
    public function axisFormat(string $format): self
    {
        $this->axisFormat = new GanttAxisFormat($format);

        return $this;
    }

    /**
     * One axis tick every interval, as `1week`; without it, about ten ticks.
     */
    public function tickInterval(string $interval): self
    {
        $this->tickInterval = GanttTickInterval::fromMermaid($interval);

        return $this;
    }

    public function section(string $title): self
    {
        if ('' === trim($title)) {
            throw new InvalidArgumentException('Gantt section title must be non-empty.');
        }
        $this->sections[] = [$title, []];

        return $this;
    }

    /**
     * @param list<GanttTag> $tags
     */
    public function task(
        string $label,
        GanttStart|\DateTimeInterface|string|null $start,
        GanttEnd|GanttDuration|\DateTimeInterface|string $end,
        ?string $id = null,
        array $tags = [],
    ): self {
        $start = match (true) {
            null === $start => GanttStart::previous(),
            $start instanceof \DateTimeInterface => GanttStart::at($start),
            \is_string($start) => GanttStart::read($start, $this->dateFormat),
            default => $start,
        };
        $end = match (true) {
            $end instanceof GanttDuration => GanttEnd::lasting($end),
            $end instanceof \DateTimeInterface => GanttEnd::at($end),
            \is_string($end) => GanttEnd::read($end, $this->dateFormat),
            default => $end,
        };

        if ([] === $this->sections) {
            $this->sections[] = ['', []];
        }
        $this->sections[array_key_last($this->sections)][1][] = new GanttTask($label, $start, $end, $id, $tags);

        return $this;
    }

    /**
     * Builds the model and wraps it, ready to render: `->diagram()->toSvg()`.
     */
    public function diagram(): Diagram
    {
        return Diagram::of($this->build());
    }

    public function build(): GanttChart
    {
        $sections = [];
        foreach ($this->sections as [$title, $tasks]) {
            if ([] === $tasks) {
                throw new InvalidArgumentException(\sprintf('Gantt section "%s" must contain at least one task.', $title));
            }
            $sections[] = new GanttSection($title, $tasks);
        }
        if ([] === $sections) {
            throw new InvalidArgumentException('Gantt chart must contain at least one task.');
        }

        return new GanttChart($sections, $this->title, $this->dateFormat, $this->axisFormat, $this->tickInterval);
    }
}
