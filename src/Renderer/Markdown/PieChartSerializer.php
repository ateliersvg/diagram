<?php

declare(strict_types=1);

namespace Atelier\Diagram\Renderer\Markdown;

use Atelier\Diagram\Pie\PieChart;
use Atelier\Diagram\Support\Decimal;

/**
 * Serializes PieChart to canonical Mermaid pie source.
 *
 * @internal used by MarkdownRenderer
 */
final class PieChartSerializer
{
    public function serialize(PieChart $chart): string
    {
        $lines = [$chart->showData ? 'pie showData' : 'pie'];

        if (null !== $chart->title) {
            MermaidSerializable::text($chart->title->text, 'pie chart', 'title', '/[\r\n]/', 'contains a line break');
            $lines[] = '    title '.$chart->title->text;
        }

        foreach ($chart->slices as $slice) {
            MermaidSerializable::text($slice->label, 'pie chart', \sprintf('label of slice "%s"', $slice->label), '/[\r\n"]/', 'contains a line break or a double quote');
            $lines[] = '    "'.$slice->label.'" : '.Decimal::exact($slice->value);
        }

        return implode("\n", $lines)."\n";
    }
}
