<?php

declare(strict_types=1);

namespace Atelier\Diagram\Sequence;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Model\DiagramModel;
use Atelier\Diagram\Model\Title;

/**
 * Mermaid-like sequence diagram model.
 *
 * Participants are ordered lanes. Messages refer to participant ids and
 * are rendered in declaration order.
 */
final readonly class SequenceDiagram implements DiagramModel
{
    /**
     * The `autonumber` statements, in source order: one before the first
     * message when $autonumber is set.
     *
     * @var list<SequenceNumbering>
     */
    public array $numbering;

    /**
     * @param non-empty-list<Participant> $participants
     * @param list<Message>               $messages
     * @param list<SequenceBlock>         $blocks
     * @param list<SequenceActivation>    $activations
     * @param list<SequenceNote>          $notes
     * @param bool                        $autonumber   number every message from 1, as one `autonumber` before them all
     * @param list<SequenceNumbering>     $numbering    the `autonumber` statements, in source order, for any other numbering
     */
    public function __construct(
        public array $participants,
        public array $messages,
        public ?Title $title = null,
        public array $blocks = [],
        public array $activations = [],
        public array $notes = [],
        public bool $autonumber = false,
        array $numbering = [],
    ) {
        if ($autonumber && [] !== $numbering) {
            throw new InvalidArgumentException('Sequence diagram takes autonumber or a numbering, not both.');
        }
        $previous = 0;
        foreach ($numbering as $change) {
            if ($change->beforeMessage < $previous || $change->beforeMessage > \count($messages)) {
                throw new InvalidArgumentException('Sequence numbering must follow the messages in order, within the diagram.');
            }
            $previous = $change->beforeMessage;
        }
        // Numbers start hidden: an `autonumber off` before them all changes nothing.
        $numbering = array_values(array_filter($numbering, static fn (SequenceNumbering $change): bool => 0 !== $change->beforeMessage || $change->visible));
        $this->numbering = $autonumber ? [new SequenceNumbering(0)] : $numbering;

        if ([] === $participants) {
            throw new InvalidArgumentException('Sequence diagram must contain at least one participant.');
        }

        $known = [];
        foreach ($participants as $participant) {
            if (isset($known[$participant->id])) {
                throw new InvalidArgumentException(\sprintf('Duplicate sequence participant id "%s".', $participant->id));
            }
            $known[$participant->id] = true;
        }

        foreach ($messages as $message) {
            if (!isset($known[$message->from])) {
                throw new InvalidArgumentException(\sprintf('Sequence message references unknown participant "%s".', $message->from));
            }
            if (!isset($known[$message->to])) {
                throw new InvalidArgumentException(\sprintf('Sequence message references unknown participant "%s".', $message->to));
            }
        }

        foreach ($blocks as $block) {
            if (!isset($messages[$block->firstMessageIndex]) || !isset($messages[$block->lastMessageIndex])) {
                throw new InvalidArgumentException('Sequence block references a message range outside the diagram.');
            }
        }

        foreach ($activations as $activation) {
            if (!isset($known[$activation->participant])) {
                throw new InvalidArgumentException(\sprintf('Sequence activation references unknown participant "%s".', $activation->participant));
            }
            if (!isset($messages[$activation->firstMessageIndex]) || !isset($messages[$activation->lastMessageIndex])) {
                throw new InvalidArgumentException('Sequence activation references a message range outside the diagram.');
            }
        }

        foreach ($notes as $note) {
            foreach ($note->participants as $participant) {
                if (!isset($known[$participant])) {
                    throw new InvalidArgumentException(\sprintf('Sequence note references unknown participant "%s".', $participant));
                }
            }
            if ($note->afterMessageIndex >= \count($messages)) {
                throw new InvalidArgumentException('Sequence note references a message outside the diagram.');
            }
        }
    }

    /**
     * Whether $numbering is a plain `autonumber` before every message.
     */
    public static function isPlain(SequenceNumbering $numbering): bool
    {
        return 0 === $numbering->beforeMessage && $numbering->visible && null === $numbering->start;
    }
}
