<?php

declare(strict_types=1);

namespace Atelier\Diagram\Gantt;

use Atelier\Diagram\Exception\InvalidArgumentException;

/**
 * The `axisFormat` of a gantt chart: how the axis writes a date, in the
 * d3-time-format directives Mermaid passes it to, in English. Supported:
 * `%Y %y %m %B %b %d %e %j %a %A %H %I %p %M %S %L %%`, each with an
 * optional `-` (no padding), `_` (spaces) or `0` (zeros) modifier. As in
 * d3, `%Y` writes the year modulo 10000.
 */
final readonly class GanttAxisFormat
{
    public const string DEFAULT = '%Y-%m-%d';

    private const array MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

    private const array DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    private const string DIRECTIVE = '/%([-_0]?)([YymBbdejaAHIpMSL%])/';

    public function __construct(public string $format = self::DEFAULT)
    {
        if ('' === trim($format) || $format !== trim($format) || 1 === preg_match('/[\r\n#;]/', $format) || str_contains((string) preg_replace(self::DIRECTIVE, '', $format), '%')) {
            throw new InvalidArgumentException(\sprintf('Gantt axis format "%s" is not supported: it takes the directives %%Y %%y %%m %%B %%b %%d %%e %%j %%a %%A %%H %%I %%p %%M %%S %%L and %%%%.', $format));
        }
    }

    public function format(int $milliseconds): string
    {
        [$year, $month, $day, $hour, $minute, $second, $millisecond] = GanttTime::fields($milliseconds);
        $time = GanttTime::fromMilliseconds($milliseconds);

        return (string) preg_replace_callback(self::DIRECTIVE, static function (array $match) use ($year, $month, $day, $hour, $minute, $second, $millisecond, $time): string {
            [$value, $width, $pad] = match ($match[2]) {
                'Y' => [$year % 10_000, 4, '0'],
                'y' => [$year % 100, 2, '0'],
                'm' => [$month, 2, '0'],
                'B' => [self::MONTHS[$month - 1], 0, ''],
                'b' => [substr(self::MONTHS[$month - 1], 0, 3), 0, ''],
                'd' => [$day, 2, '0'],
                'e' => [$day, 2, ' '],
                'j' => [(int) $time->format('z') + 1, 3, '0'],
                'a' => [substr(self::DAYS[(int) $time->format('w')], 0, 3), 0, ''],
                'A' => [self::DAYS[(int) $time->format('w')], 0, ''],
                'H' => [$hour, 2, '0'],
                'I' => [0 === $hour % 12 ? 12 : $hour % 12, 2, '0'],
                'p' => [$hour < 12 ? 'AM' : 'PM', 0, ''],
                'M' => [$minute, 2, '0'],
                'S' => [$second, 2, '0'],
                'L' => [$millisecond, 3, '0'],
                default => ['%', 0, ''],
            };
            $pad = match ($match[1]) {
                '-' => '',
                '_' => ' ',
                '0' => '0',
                default => $pad,
            };

            return '' === $pad ? (string) $value : str_pad((string) $value, $width, $pad, \STR_PAD_LEFT);
        }, $this->format);
    }
}
