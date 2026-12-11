<?php

declare(strict_types=1);

namespace Atelier\Diagram\Pie;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Model\Title;

/**
 * Builds a PieChart:
 *
 *     Diagram::pie()
 *         ->title('Pets adopted by volunteers')
 *         ->slice('Dogs', 386)
 *         ->slice('Cats', 85)
 *         ->diagram()
 *         ->toSvg();
 */
final class PieChartBuilder
{
    private ?Title $title = null;

    private bool $showData = false;

    /**
     * @var list<PieSlice>
     */
    private array $slices = [];

    public function title(string $title): self
    {
        $this->title = new Title($title);

        return $this;
    }

    /**
     * Gives each value next to its label in the legend.
     */
    public function showData(bool $showData = true): self
    {
        $this->showData = $showData;

        return $this;
    }

    public function slice(string $label, float|int $value): self
    {
        foreach ($this->slices as $slice) {
            if ($slice->label === $label) {
                throw new InvalidArgumentException(\sprintf('Duplicate pie slice "%s".', $label));
            }
        }
        $this->slices[] = new PieSlice($label, (float) $value);

        return $this;
    }

    /**
     * Builds the model and wraps it, ready to render: `->diagram()->toSvg()`.
     */
    public function diagram(): Diagram
    {
        return Diagram::of($this->build());
    }

    public function build(): PieChart
    {
        if ([] === $this->slices) {
            throw new InvalidArgumentException('Pie chart must contain at least one slice.');
        }

        return new PieChart($this->slices, $this->title, $this->showData);
    }
}
