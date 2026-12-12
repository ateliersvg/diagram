<?php

declare(strict_types=1);

namespace Atelier\Diagram\Sequence;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Model\Title;

/**
 * Fluent builder for sequence diagrams.
 */
final class SequenceDiagramBuilder
{
    /**
     * @var array<string, Participant>
     */
    private array $participants = [];

    /**
     * @var list<Message>
     */
    private array $messages = [];

    /**
     * @var list<SequenceBlock>
     */
    private array $blocks = [];

    /**
     * @var list<SequenceActivation>
     */
    private array $activations = [];

    /**
     * @var array<string, int>
     */
    private array $activeParticipants = [];

    /**
     * @var list<SequenceNote>
     */
    private array $notes = [];

    /** @var list<SequenceNumbering> */
    private array $numbering = [];

    private ?Title $title = null;

    /**
     * Fragment boundaries written since the last message, where a note goes.
     */
    private int $boundaries = 0;

    public function title(string $text): self
    {
        $this->title = new Title($text);

        return $this;
    }

    public function participant(string $id, ?string $label = null): self
    {
        return $this->declare($id, $label, false);
    }

    /**
     * Declares a participant drawn as a person.
     */
    public function actor(string $id, ?string $label = null): self
    {
        return $this->declare($id, $label, true);
    }

    /**
     * Shows message numbers from the next message on, or hides them with
     * false, as Mermaid's `autonumber` and `autonumber off`. Numbers count
     * every message, shown or not; $start restarts them and $step, 1 unless
     * given, sets what each message adds.
     */
    public function autonumber(bool $autonumber = true, ?float $start = null, ?float $step = null): self
    {
        $this->numbering[] = new SequenceNumbering(\count($this->messages), $autonumber, $start, $step);

        return $this;
    }

    public function message(string $from, string $to, string $label, MessageArrow $arrow = MessageArrow::Solid): self
    {
        $this->ensureParticipant($from);
        $this->ensureParticipant($to);
        $this->messages[] = new Message($from, $to, $label, $arrow);
        $this->boundaries = 0;

        return $this;
    }

    /**
     * Low-level form taking message indexes; the closure methods below
     * (loop(), alt(), par(), ...) compute them for you.
     *
     * @param list<SequenceBlockBranch> $branches
     */
    public function block(SequenceBlockKind $kind, string $label, int $firstMessageIndex, int $lastMessageIndex, array $branches = []): self
    {
        $this->blocks[] = new SequenceBlock($kind, $label, $firstMessageIndex, $lastMessageIndex, $branches);
        ++$this->boundaries;

        return $this;
    }

    /**
     * Marks a block opening or a branch keyword written since the last
     * message, so that a note added next stays after it; block() marks the
     * block's `end`. The closure methods mark their own.
     */
    public function boundary(): self
    {
        ++$this->boundaries;

        return $this;
    }

    /**
     * @param \Closure(self): mixed $content
     */
    public function loop(string $label, \Closure $content): self
    {
        return $this->fragment(SequenceBlockKind::Loop, [$label => $content]);
    }

    /**
     * @param \Closure(self): mixed $content
     */
    public function opt(string $label, \Closure $content): self
    {
        return $this->fragment(SequenceBlockKind::Opt, [$label => $content]);
    }

    /**
     * @param \Closure(self): mixed $content
     */
    public function break(string $label, \Closure $content): self
    {
        return $this->fragment(SequenceBlockKind::Break, [$label => $content]);
    }

    /**
     * Shades the background behind a run of messages.
     *
     * @param string                $color   a CSS colour such as `rgb(191, 223, 255)`
     * @param \Closure(self): mixed $content
     */
    public function highlight(string $color, \Closure $content): self
    {
        return $this->fragment(SequenceBlockKind::Rect, [$color => $content]);
    }

    /**
     * @param non-empty-array<string, \Closure(self): mixed> $branches label => content, one entry per alternative
     */
    public function alt(array $branches): self
    {
        return $this->fragment(SequenceBlockKind::Alt, $branches);
    }

    /**
     * @param non-empty-array<string, \Closure(self): mixed> $branches label => content, one entry per parallel branch
     */
    public function par(array $branches): self
    {
        return $this->fragment(SequenceBlockKind::Par, $branches);
    }

    /**
     * @param non-empty-array<string, \Closure(self): mixed> $branches label => content, the critical region then its options
     */
    public function critical(array $branches): self
    {
        return $this->fragment(SequenceBlockKind::Critical, $branches);
    }

    /**
     * Note over one participant, or spanning two.
     */
    public function noteOver(string $participant, string $text, ?string $through = null): self
    {
        return $this->note($text, null === $through ? [$participant] : [$participant, $through], NotePlacement::Over);
    }

    public function noteLeftOf(string $participant, string $text): self
    {
        return $this->note($text, [$participant], NotePlacement::LeftOf);
    }

    public function noteRightOf(string $participant, string $text): self
    {
        return $this->note($text, [$participant], NotePlacement::RightOf);
    }

    public function activate(string $participant): self
    {
        $this->ensureParticipant($participant);
        if (isset($this->activeParticipants[$participant])) {
            throw new InvalidArgumentException(\sprintf('Sequence participant "%s" is already active.', $participant));
        }
        if ([] === $this->messages) {
            throw new InvalidArgumentException('Sequence activation must follow a message.');
        }

        $this->activeParticipants[$participant] = \count($this->messages) - 1;

        return $this;
    }

    public function deactivate(string $participant): self
    {
        $this->ensureParticipant($participant);
        if (!isset($this->activeParticipants[$participant])) {
            throw new InvalidArgumentException(\sprintf('Sequence participant "%s" is not active.', $participant));
        }

        $this->activations[] = new SequenceActivation($participant, $this->activeParticipants[$participant], max(0, \count($this->messages) - 1));
        unset($this->activeParticipants[$participant]);

        return $this;
    }

    public function messageCount(): int
    {
        return \count($this->messages);
    }

    public function build(): SequenceDiagram
    {
        if ([] === $this->participants) {
            throw new InvalidArgumentException('Sequence diagram must contain at least one participant.');
        }

        foreach ($this->activeParticipants as $participant => $firstMessageIndex) {
            $this->activations[] = new SequenceActivation($participant, $firstMessageIndex, max(0, \count($this->messages) - 1));
        }
        $this->activeParticipants = [];

        // One plain autonumber before every message is the usual numbering.
        $plain = 1 === \count($this->numbering) && SequenceDiagram::isPlain($this->numbering[0]);
        $numbering = $plain ? [] : $this->numbering;

        return new SequenceDiagram(array_values($this->participants), $this->messages, $this->title, $this->blocks, $this->activations, $this->notes, $plain, $numbering);
    }

    /**
     * Builds the model and wraps it, ready to render: `->diagram()->toSvg()`.
     */
    public function diagram(): Diagram
    {
        return Diagram::of($this->build());
    }

    /**
     * As in Mermaid, a participant declared again, or after a message
     * used it, keeps its place; with a label it takes the new label and
     * kind, without one it stays as it was.
     */
    private function declare(string $id, ?string $label, bool $actor): self
    {
        if (isset($this->participants[$id]) && null === $label) {
            return $this;
        }

        $this->participants[$id] = new Participant($id, $label ?? $id, $actor);

        return $this;
    }

    /**
     * @param non-empty-list<string> $participants
     */
    private function note(string $text, array $participants, NotePlacement $placement): self
    {
        foreach ($participants as $participant) {
            $this->ensureParticipant($participant);
        }
        $this->notes[] = new SequenceNote($text, $participants, $placement, \count($this->messages) - 1, $this->boundaries);

        return $this;
    }

    /**
     * @param array<string, \Closure(self): mixed> $branches
     */
    private function fragment(SequenceBlockKind $kind, array $branches): self
    {
        if ([] === $branches) {
            throw new InvalidArgumentException(\sprintf('Sequence %s block must have at least one branch.', $kind->value));
        }

        $first = \count($this->messages);
        $spans = [];
        foreach ($branches as $label => $content) {
            $start = \count($this->messages);
            ++$this->boundaries;
            $content($this);
            $end = \count($this->messages) - 1;
            if ($end < $start) {
                throw new InvalidArgumentException(\sprintf('Sequence %s branch "%s" must contain at least one message.', $kind->value, $label));
            }
            $spans[] = new SequenceBlockBranch((string) $label, $start, $end);
        }

        $this->blocks[] = new SequenceBlock($kind, $spans[0]->label, $first, \count($this->messages) - 1, $spans);
        ++$this->boundaries;

        return $this;
    }

    private function ensureParticipant(string $id): void
    {
        if (!isset($this->participants[$id])) {
            $this->participants[$id] = new Participant($id, $id);
        }
    }
}
