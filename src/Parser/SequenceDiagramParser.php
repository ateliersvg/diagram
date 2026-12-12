<?php

declare(strict_types=1);

namespace Atelier\Diagram\Parser;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Parser\Support\BlockFrame;
use Atelier\Diagram\Parser\Support\BlockScanner;
use Atelier\Diagram\Parser\Support\HeaderMatch;
use Atelier\Diagram\Parser\Support\HeaderParser;
use Atelier\Diagram\Parser\Support\IdentifierPattern;
use Atelier\Diagram\Parser\Support\ParseErrors;
use Atelier\Diagram\Parser\Support\ParserDiagnosticCode;
use Atelier\Diagram\Parser\Support\ParserInputLimits;
use Atelier\Diagram\Parser\Support\ParserValues;
use Atelier\Diagram\Parser\Support\StatementMatcher;
use Atelier\Diagram\Parser\Support\StatementRule;
use Atelier\Diagram\Parser\Support\StatementRules;
use Atelier\Diagram\Sequence\MessageArrow;
use Atelier\Diagram\Sequence\NotePlacement;
use Atelier\Diagram\Sequence\SequenceBlock;
use Atelier\Diagram\Sequence\SequenceBlockBranch;
use Atelier\Diagram\Sequence\SequenceBlockKind;
use Atelier\Diagram\Sequence\SequenceDiagram;
use Atelier\Diagram\Sequence\SequenceDiagramBuilder;

/**
 * Parses Mermaid sequence diagrams:
 *
 *     sequenceDiagram
 *     autonumber
 *     actor U as User
 *     participant B as Backend
 *     U->>+B: Request
 *     Note over U,B: Signed with the session key
 *     B-->>-U: Response
 *
 * Participants and actors, the eight message arrows, activations, notes,
 * autonumber (with `off`, a start and a step), and loop, alt, opt, par,
 * critical, break and rect blocks at any nesting depth. Participant
 * creation and destruction and boxes fail with a ParseException.
 *
 * @implements MermaidDiagramParserInterface<SequenceDiagram>
 */
final class SequenceDiagramParser implements MermaidDiagramParserInterface
{
    private const string BLOCK = 'sequence.block';
    private const string BRANCH = 'sequence.branch';
    private const string TITLE = 'sequence.title';
    private const string PARTICIPANT = 'sequence.participant';
    private const string ACTIVATE = 'sequence.activate';
    private const string DEACTIVATE = 'sequence.deactivate';
    private const string MESSAGE = 'sequence.message';
    private const string NOTE = 'sequence.note';
    private const string AUTONUMBER = 'sequence.autonumber';

    /**
     * The block kind each branch keyword continues; the BRANCH rule matches
     * these keywords only.
     */
    private const array BRANCH_BLOCKS = [
        'else' => SequenceBlockKind::Alt->value,
        'and' => SequenceBlockKind::Par->value,
        'option' => SequenceBlockKind::Critical->value,
    ];

    public function parse(string $source, ?ParserInputLimits $limits = null, ?HeaderMatch $header = null): SequenceDiagram
    {
        $builder = new SequenceDiagramBuilder();
        $blocks = new BlockScanner();
        $branchStarts = [];
        $branchLabels = [];
        $branchLines = [];
        $blockIndex = 0;

        [$source, $header] = HeaderParser::resolve($source, $limits, $header);
        if (null === $header) {
            throw ParseErrors::cannotDetectDiagramType();
        }
        $headerLine = $header->line;
        HeaderParser::exact($headerLine, ['sequenceDiagram'], '"sequenceDiagram"');
        if (null !== $header->title) {
            $builder->title($header->title);
        }

        foreach (new LineStream($source, $limits, $header->nextOffset, $headerLine->number + 1) as $line) {
            $blocks->observe($line);

            if (null !== $match = StatementMatcher::for($line)->matchRule(self::rule(self::BLOCK, '/^(loop|alt|opt|par|critical|break|rect)\s+(.+)$/'))) {
                // A title breaks at `<br>`, as Mermaid draws it; a rect's colour does not.
                $label = SequenceBlockKind::Rect->value === $match->get(1)
                    ? ParserValues::nonEmptyLabel($line, $match->get(2), 'Sequence block')
                    : ParserValues::multilineLabel($line, $match->get(2), 'Sequence block');
                if (SequenceBlockKind::Rect->value === $match->get(1) && 1 !== preg_match(SequenceBlock::COLOR_PATTERN, $label)) {
                    throw ParseErrors::syntax($line, 'Sequence rect expects a colour such as rgb(191, 223, 255)');
                }
                $frame = $blocks->begin($match->get(1), 'block'.(++$blockIndex), $label, $line, $builder->messageCount());
                $builder->boundary();
                $branchStarts[$frame->id] = [$builder->messageCount()];
                $branchLabels[$frame->id] = [$label];
                $branchLines[$frame->id] = [$line];
                continue;
            }

            if (null !== $match = StatementMatcher::for($line)->matchRule(self::rule(self::BRANCH, '/^(else|and|option)\s+(.+)$/'))) {
                $frame = $this->branchFrame($blocks, $line, $match->get(1));
                $label = ParserValues::multilineLabel($line, $match->get(2), 'Sequence branch');
                $this->assertCurrentBranchHasMessages($frame->id, $branchStarts, $builder->messageCount(), $frame->startLine);
                $branchStarts[$frame->id][] = $builder->messageCount();
                $branchLabels[$frame->id][] = $label;
                $branchLines[$frame->id][] = $line;
                $builder->boundary();
                continue;
            }

            if ('end' === $line->content) {
                $frame = $blocks->current();
                $span = null !== $frame ? $blocks->endExpected($line, 'sequence', $frame->kind) : $blocks->end($line, 'sequence');
                $last = $builder->messageCount() - 1;
                if (null === $span->startIndex || $last < $span->startIndex) {
                    throw ParseErrors::syntax($span->startLine, 'Sequence block must contain at least one message', ParserDiagnosticCode::EmptyBlock);
                }
                $branches = $this->branches($span->id, $branchLabels, $branchStarts, $branchLines, $last, $span->startLine);
                $builder->block(SequenceBlockKind::from($span->kind), $span->label, $span->startIndex, $last, $branches);
                continue;
            }

            try {
                $this->parseLine($builder, $line);
            } catch (InvalidArgumentException $exception) {
                throw ParseErrors::wrap($line, $exception);
            }
        }

        $blocks->assertClosed('sequence');

        try {
            return $builder->build();
        } catch (InvalidArgumentException $exception) {
            throw ParseErrors::wrap($headerLine, $exception);
        }
    }

    private function parseLine(SequenceDiagramBuilder $builder, Line $line): void
    {
        $matcher = new StatementMatcher($line);
        $id = IdentifierPattern::STRICT;

        if (null !== $match = $matcher->matchRule(self::rule(self::TITLE, '/^title\s+(.+)$/'))) {
            $builder->title(ParserValues::nonEmpty($line, $match->get(1), 'Sequence title'));

            return;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::PARTICIPANT, '/^(participant|actor)\s+('.$id.')(?:\s+as\s+(.+))?$/'))) {
            $label = ParserValues::optionalMultilineLabel($line, $match->optional(3), 'Participant');
            'actor' === $match->get(1) ? $builder->actor($match->get(2), $label) : $builder->participant($match->get(2), $label);

            return;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::AUTONUMBER, '/^autonumber(?: +(off)| +(\d+(?:\.\d{1,2})?|\.\d{1,2})(?: +(\d+(?:\.\d{1,2})?|\.\d{1,2}))?)?$/'))) {
            [$start, $step] = [(string) $match->optional(2), (string) $match->optional(3)];
            $builder->autonumber('off' !== $match->optional(1), '' !== $start ? (float) $start : null, '' !== $step ? (float) $step : null);

            return;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::NOTE, '/^[Nn]ote\s+(right of|left of|over)\s+('.$id.')(?:\s*,\s*('.$id.'))?\s*:\s*(.*)$/'))) {
            $text = ParserValues::multilineLabel($line, $match->get(4), 'Sequence note');
            $through = $match->optional(3);
            if ('' !== $through && 'over' !== $match->get(1)) {
                throw ParseErrors::syntax($line, 'A sequence note beside a lifeline names one participant');
            }
            match (NotePlacement::from($match->get(1))) {
                NotePlacement::Over => $builder->noteOver($match->get(2), $text, '' !== $through ? $through : null),
                NotePlacement::LeftOf => $builder->noteLeftOf($match->get(2), $text),
                NotePlacement::RightOf => $builder->noteRightOf($match->get(2), $text),
            };

            return;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::ACTIVATE, '/^activate\s+('.$id.')$/'))) {
            $builder->activate($match->get(1));

            return;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::DEACTIVATE, '/^deactivate\s+('.$id.')$/'))) {
            $builder->deactivate($match->get(1));

            return;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::MESSAGE, '/^('.$id.')\s*(-->>|->>|--x|-x|--\)|-\)|-->|->)\s*([+-]?)\s*('.$id.')\s*:\s*(.*)$/'))) {
            $label = ParserValues::multilineLabel($line, $match->get(5), 'Sequence message');
            $builder->message($match->get(1), $match->get(4), $label, MessageArrow::from($match->get(2)));

            // `+` opens an activation on the receiver, `-` closes the sender's.
            match ($match->get(3)) {
                '+' => $builder->activate($match->get(4)),
                '-' => $builder->deactivate($match->get(1)),
                default => null,
            };

            return;
        }

        throw ParseErrors::unsupported($line, 'sequence diagram');
    }

    private function branchFrame(BlockScanner $blocks, Line $line, string $branch): BlockFrame
    {
        $expected = self::BRANCH_BLOCKS[$branch];

        try {
            return $blocks->assertCurrentKind($line, 'sequence', $expected);
        } catch (ParseException) {
            if (null === $blocks->current()) {
                throw ParseErrors::syntax($line, \sprintf('Unexpected sequence "%s"', $branch), ParserDiagnosticCode::UnexpectedBranch);
            }

            throw ParseErrors::syntax($line, \sprintf('Sequence "%s" is only supported inside %s blocks', $branch, $expected), ParserDiagnosticCode::BranchContext);
        }
    }

    /**
     * @param array<string, list<int>> $branchStarts
     */
    private function assertCurrentBranchHasMessages(string $blockId, array $branchStarts, int $messageCount, Line $line): void
    {
        $starts = $branchStarts[$blockId] ?? [];
        $key = array_key_last($starts);
        $start = null !== $key ? $starts[$key] : null;
        if (null === $start || $messageCount <= $start) {
            throw ParseErrors::syntax($line, 'Sequence branch must contain at least one message', ParserDiagnosticCode::EmptyBranch);
        }
    }

    /**
     * @param array<string, list<string>> $branchLabels
     * @param array<string, list<int>>    $branchStarts
     * @param array<string, list<Line>>   $branchLines
     *
     * @return list<SequenceBlockBranch>
     */
    private function branches(string $blockId, array $branchLabels, array $branchStarts, array $branchLines, int $lastMessageIndex, Line $line): array
    {
        $labels = $branchLabels[$blockId] ?? [];
        $starts = $branchStarts[$blockId] ?? [];
        $lines = $branchLines[$blockId] ?? [];
        $branches = [];
        foreach ($starts as $index => $start) {
            $end = ($starts[$index + 1] ?? ($lastMessageIndex + 1)) - 1;
            if ($end < $start) {
                throw ParseErrors::syntax($lines[$index] ?? $line, 'Sequence branch must contain at least one message', ParserDiagnosticCode::EmptyBranch);
            }
            $branches[] = new SequenceBlockBranch($labels[$index] ?? '', $start, $end);
        }

        return $branches;
    }

    private static function rule(string $name, string $pattern): StatementRule
    {
        return StatementRules::get($name, $pattern);
    }
}
