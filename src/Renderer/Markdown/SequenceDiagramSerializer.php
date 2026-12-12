<?php

declare(strict_types=1);

namespace Atelier\Diagram\Renderer\Markdown;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Sequence\Message;
use Atelier\Diagram\Sequence\Participant;
use Atelier\Diagram\Sequence\SequenceDiagram;
use Atelier\Diagram\Sequence\SequenceNote;

/**
 * Serializes SequenceDiagram to canonical Mermaid sequenceDiagram source.
 *
 * The canonical form emits all participants first, then messages in model
 * order. Auto-created participants are serialized explicitly so parse /
 * render / parse stays stable.
 *
 * @internal used by MarkdownRenderer
 */
final class SequenceDiagramSerializer
{
    public function serialize(SequenceDiagram $diagram): string
    {
        $lines = ['sequenceDiagram'];

        if (null !== $diagram->title) {
            $this->assertSerializableText($diagram->title->text, 'title');
            $lines[] = '    title '.$diagram->title->text;
        }

        $numbering = [];
        foreach ($diagram->numbering as $change) {
            $numbering[$change->beforeMessage][] = $change;
        }
        // Those before every message are written with the title.
        foreach ($numbering[0] ?? [] as $change) {
            $lines[] = '    '.$change->toMermaid();
        }
        unset($numbering[0]);

        foreach ($diagram->participants as $participant) {
            $lines[] = '    '.$this->participantLine($participant);
        }

        // Blocks are message ranges; at one message an outer block opens
        // before the blocks it contains and closes after them.
        $starts = [];
        $ends = [];
        $branches = [];
        foreach ($diagram->blocks as $order => $block) {
            $starts[$block->firstMessageIndex][] = [$block, $order];
            $ends[$block->lastMessageIndex][] = [$block, $order];
            foreach ($block->branches as $branch) {
                if ($branch->firstMessageIndex !== $block->firstMessageIndex) {
                    $branches[$branch->firstMessageIndex][] = [$block, $branch];
                }
            }
        }
        foreach ($starts as $index => $opening) {
            usort($opening, static fn (array $a, array $b): int => [$b[0]->lastMessageIndex, $b[1]] <=> [$a[0]->lastMessageIndex, $a[1]]);
            $starts[$index] = $opening;
        }
        foreach ($ends as $index => $closing) {
            usort($closing, static fn (array $a, array $b): int => [$b[0]->firstMessageIndex, $a[1]] <=> [$a[0]->firstMessageIndex, $b[1]]);
            $ends[$index] = $closing;
        }

        $activations = [];
        $deactivations = [];
        foreach ($diagram->activations as $activation) {
            $activations[$activation->firstMessageIndex][] = $activation->participant;
            $deactivations[$activation->lastMessageIndex][] = $activation->participant;
        }

        // Notes after a message go between the fragment boundaries that
        // follow it, where they were written.
        $notes = [];
        foreach ($diagram->notes as $note) {
            $notes[$note->afterMessageIndex][$note->boundaries][] = $note;
        }

        $count = \count($diagram->messages);
        for ($index = 0; $index <= $count; ++$index) {
            $boundaries = [];
            foreach ($ends[$index - 1] ?? [] as $_) {
                $boundaries[] = 'end';
            }
            foreach ($index < $count ? $branches[$index] ?? [] : [] as [$block, $branch]) {
                $keyword = $block->kind->branchKeyword() ?? throw new InvalidArgumentException(\sprintf('Cannot render sequence diagram to Mermaid: a %s block has a single branch.', $block->kind->value));
                $this->assertSerializableTitle($branch->label, \sprintf('label of %s branch', $block->kind->value));
                $boundaries[] = $keyword.' '.MermaidSerializable::lineBreaks($branch->label);
            }
            foreach ($index < $count ? $starts[$index] ?? [] : [] as [$block]) {
                $this->assertSerializableTitle($block->label, \sprintf('label of %s block', $block->kind->value));
                $boundaries[] = $block->kind->value.' '.MermaidSerializable::lineBreaks($block->label);
            }
            $gap = $notes[$index - 1] ?? [];
            ksort($gap);
            foreach ($boundaries as $at => $boundary) {
                foreach ($gap[$at] ?? [] as $note) {
                    $lines[] = '    '.$this->noteLine($note);
                }
                $lines[] = '    '.$boundary;
            }
            // A note past the last boundary of its gap follows them all.
            foreach ($gap as $at => $group) {
                foreach ($at >= \count($boundaries) ? $group : [] as $note) {
                    $lines[] = '    '.$this->noteLine($note);
                }
            }
            foreach ($numbering[$index] ?? [] as $change) {
                $lines[] = '    '.$change->toMermaid();
            }
            if ($index === $count) {
                break;
            }

            $message = $diagram->messages[$index];
            $lines[] = '    '.$this->messageLine($message);
            foreach ($activations[$index] ?? [] as $participant) {
                $this->assertSerializableId($participant, 'activation participant id');
                $lines[] = '    activate '.$participant;
            }
            foreach ($deactivations[$index] ?? [] as $participant) {
                $this->assertSerializableId($participant, 'deactivation participant id');
                $lines[] = '    deactivate '.$participant;
            }
        }

        return implode("\n", $lines)."\n";
    }

    private function noteLine(SequenceNote $note): string
    {
        foreach ($note->participants as $participant) {
            $this->assertSerializableId($participant, 'note participant id');
        }
        MermaidSerializable::nonEmpty($note->text, 'sequence diagram', 'note text');

        return \sprintf('Note %s %s: %s', $note->placement->value, implode(',', $note->participants), MermaidSerializable::lineBreaks($note->text));
    }

    private function participantLine(Participant $participant): string
    {
        $this->assertSerializableId($participant->id, 'participant id');
        MermaidSerializable::nonEmpty($participant->label, 'sequence diagram', \sprintf('label of participant "%s"', $participant->id));

        $keyword = $participant->actor ? 'actor' : 'participant';
        if ($participant->label === $participant->id) {
            return $keyword.' '.$participant->id;
        }

        return \sprintf('%s %s as %s', $keyword, $participant->id, MermaidSerializable::lineBreaks($participant->label));
    }

    private function messageLine(Message $message): string
    {
        $this->assertSerializableId($message->from, 'message source id');
        $this->assertSerializableId($message->to, 'message target id');
        MermaidSerializable::nonEmpty($message->label, 'sequence diagram', \sprintf('label of message "%s" to "%s"', $message->from, $message->to));

        return \sprintf('%s%s%s: %s', $message->from, $message->arrow->value, $message->to, MermaidSerializable::lineBreaks($message->label));
    }

    private function assertSerializableId(string $id, string $what): void
    {
        MermaidSerializable::strictId($id, 'sequence diagram', $what);
    }

    /**
     * A fragment title may break lines, written as `<br/>`.
     */
    private function assertSerializableTitle(string $text, string $what): void
    {
        MermaidSerializable::text($text, 'sequence diagram', $what, '/\r/', 'must not contain a carriage return');
    }

    private function assertSerializableText(string $text, string $what): void
    {
        MermaidSerializable::text($text, 'sequence diagram', $what, '/[\r\n]/', 'must not contain newlines');
    }
}
