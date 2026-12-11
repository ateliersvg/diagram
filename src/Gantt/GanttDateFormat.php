<?php

declare(strict_types=1);

namespace Atelier\Diagram\Gantt;

use Atelier\Diagram\Exception\InvalidArgumentException;

/**
 * The `dateFormat` of a gantt chart: the dayjs tokens a date is written
 * with, read as dayjs reads it in strict mode: each token in turn, a single
 * letter taking two digits when it can, anything else skipped by its
 * length, then the date written back must be the text read. A format names
 * the year, the month and the day; the time of day is optional. Years run
 * from 0100, since dayjs reads an earlier one as 19xx.
 */
final readonly class GanttDateFormat
{
    public const string DEFAULT = 'YYYY-MM-DD';

    /**
     * Token => the digits dayjs reads for it.
     */
    private const array TOKENS = [
        'YYYY' => '\d{4}',
        'MM' => '\d\d',
        'M' => '\d\d?',
        'DD' => '\d\d',
        'D' => '\d\d?',
        'HH' => '\d\d',
        'H' => '\d\d?',
        'mm' => '\d\d',
        'm' => '\d\d?',
        'ss' => '\d\d',
        's' => '\d\d?',
        'SSS' => '\d{3}',
    ];

    /** @var list<string> tokens and separators, in order */
    private array $parts;

    public function __construct(public string $format = self::DEFAULT)
    {
        preg_match_all('/YYYY|SSS|MM?|DD?|HH?|mm?|ss?|T|[^A-Za-z\[\]\r\n,#;]/', $format, $matches);
        if (implode('', $matches[0]) !== $format || $format !== trim($format)) {
            throw new InvalidArgumentException(\sprintf('Gantt date format "%s" is not supported: it takes the tokens YYYY, MM, M, DD, D, HH, H, mm, m, ss, s and SSS, and between them T or characters other than letters, brackets, commas, "#" and ";".', $format));
        }
        $parts = $matches[0];
        $kinds = array_map(static fn (string $token): string => $token[0], array_values(array_filter($parts, static fn (string $part): bool => isset(self::TOKENS[$part]))));
        if (\count($kinds) !== \count(array_unique($kinds)) || [] !== array_diff(['Y', 'M', 'D'], $kinds)) {
            throw new InvalidArgumentException(\sprintf('Gantt date format "%s" must name the year, the month and the day, each once.', $format));
        }

        $this->parts = $parts;
    }

    /**
     * The date $text names in this format, or null when it names none.
     */
    public function parse(string $text): ?\DateTimeImmutable
    {
        $values = ['Y' => 0, 'M' => 0, 'D' => 0, 'H' => 0, 'm' => 0, 's' => 0, 'S' => 0];
        $offset = 0;
        foreach ($this->parts as $part) {
            if (!isset(self::TOKENS[$part])) {
                $offset += \strlen($part);
                continue;
            }
            if (1 !== preg_match('/\G'.self::TOKENS[$part].'/', $text, $match, 0, $offset)) {
                return null;
            }
            $values[$part[0]] = (int) $match[0];
            $offset += \strlen($match[0]);
        }

        if ($values['Y'] < 100 || !checkdate($values['M'], $values['D'], $values['Y']) || $values['H'] > 23 || $values['m'] > 59 || $values['s'] > 59) {
            return null;
        }
        $date = GanttTime::fromMilliseconds(GanttTime::of($values['Y'], $values['M'], $values['D'], $values['H'], $values['m'], $values['s'], $values['S']));

        return $this->format($date) === $text ? $date : null;
    }

    public function format(\DateTimeImmutable $date): string
    {
        [$year, $month, $day, $hour, $minute, $second, $millisecond] = GanttTime::fields(GanttTime::toMilliseconds($date));
        $text = '';
        foreach ($this->parts as $part) {
            $text .= match ($part) {
                'YYYY' => \sprintf('%04d', $year),
                'MM' => \sprintf('%02d', $month),
                'M' => (string) $month,
                'DD' => \sprintf('%02d', $day),
                'D' => (string) $day,
                'HH' => \sprintf('%02d', $hour),
                'H' => (string) $hour,
                'mm' => \sprintf('%02d', $minute),
                'm' => (string) $minute,
                'ss' => \sprintf('%02d', $second),
                's' => (string) $second,
                'SSS' => \sprintf('%03d', $millisecond),
                default => $part,
            };
        }

        return $text;
    }

    /**
     * Whether $date is written in this format without losing a part of it.
     */
    public function holds(\DateTimeImmutable $date): bool
    {
        $read = $this->parse($this->format($date));

        return null !== $read && GanttTime::toMilliseconds($read) === GanttTime::toMilliseconds($date);
    }
}
