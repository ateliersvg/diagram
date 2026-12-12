<?php

declare(strict_types=1);

namespace Atelier\Diagram\Parser;

use Atelier\Diagram\Exception\InvalidDiagramException;
use Atelier\Diagram\Git\CommitType;
use Atelier\Diagram\Git\GitGraph;
use Atelier\Diagram\Git\GitGraphBuilder;
use Atelier\Diagram\Model\Direction;
use Atelier\Diagram\Parser\Support\HeaderMatch;
use Atelier\Diagram\Parser\Support\HeaderParser;
use Atelier\Diagram\Parser\Support\ParseErrors;
use Atelier\Diagram\Parser\Support\ParserInputLimits;
use Atelier\Diagram\Parser\Support\QuotedAttributeList;
use Atelier\Diagram\Parser\Support\StatementMatcher;
use Atelier\Diagram\Parser\Support\StatementRule;
use Atelier\Diagram\Parser\Support\StatementRules;

/**
 * Minimal line-based parser for the Mermaid `gitGraph` grammar.
 *
 * Supported subset:
 *
 * - header: `gitGraph` or `gitGraph:`, optionally suffixed `LR:`, `TB:` or `BT:`
 * - `commit`, with optional `id: "x"`, `msg: "..."`, `tag: "v1"` and `type:`, in any order
 * - `branch <name>` with an optional `order: <n>`, `checkout <name>` /
 *   `switch <name>`, `merge <name>`, `cherry-pick id: "x"` with an optional
 *   `parent: "y"`
 * - the `gitGraph` settings `mainBranchName`, `mainBranchOrder`,
 *   `showBranches` and `showCommitLabel`, from the frontmatter or an init
 *   directive
 *
 * Anything else throws a ParseException carrying the line number -- never
 * a silent skip. Semantic
 * builder errors (merge of an unknown branch, duplicate commit id, ...)
 * are wrapped in a ParseException carrying the offending line, with the
 * original InvalidDiagramException as previous. The parser is a facade
 * over GitGraphBuilder and only calls its public API.
 *
 * @implements MermaidDiagramParserInterface<GitGraph>
 */
final class GitGraphParser implements MermaidDiagramParserInterface
{
    private const string HEADER = 'git.header';
    private const string COMMIT = 'git.commit';
    private const string BRANCH = 'git.branch';
    private const string OPERATION = 'git.operation';
    private const string MERGE = 'git.merge';
    private const string CHERRY_PICK = 'git.cherry_pick';

    /** A branch name: bare, or quoted as Mermaid allows. */
    private const string NAME = '("[^"]*"|\'[^\']*\'|\S+)';

    public function parse(string $source, ?ParserInputLimits $limits = null, ?HeaderMatch $header = null): GitGraph
    {
        $builder = new GitGraphBuilder();
        if (null !== $header?->title) {
            $builder->title($header->title);
        }

        [$source, $header] = HeaderParser::resolve($source, $limits, $header);
        if (null === $header) {
            throw ParseErrors::cannotDetectDiagramType();
        }
        if (null !== $header->title) {
            $builder->title($header->title);
        }
        $headerLine = $header->line;
        $this->parseHeader($headerLine, $builder);
        $this->applySettings($header->settings['gitGraph'] ?? [], $builder);

        foreach (new LineStream($source, $limits, $header->nextOffset, $headerLine->number + 1) as $line) {
            try {
                $this->parseStatement($line, $builder);
            } catch (InvalidDiagramException $exception) {
                throw ParseErrors::wrap($line, $exception);
            }
        }

        return $builder->build();
    }

    private function parseHeader(Line $line, GitGraphBuilder $builder): void
    {
        $match = StatementMatcher::for($line)->matchRule(self::rule(self::HEADER, '/^gitGraph(?:\s*:|\s+(LR|TB|BT)\s*:)?$/'));
        if (null === $match) {
            throw ParseErrors::expectedHeader($line, '"gitGraph", "gitGraph:", "gitGraph LR:", "gitGraph TB:" or "gitGraph BT:"');
        }

        match ($match->optional(1)) {
            'TB' => $builder->direction(Direction::TopToBottom),
            'BT' => $builder->direction(Direction::BottomToTop),
            default => null,
        };
    }

    /**
     * The settings Preamble read for gitGraph, already checked there.
     *
     * @param array<string, string|int|bool> $settings
     */
    private function applySettings(array $settings, GitGraphBuilder $builder): void
    {
        if (isset($settings['mainBranchName']) || isset($settings['mainBranchOrder'])) {
            $builder->mainBranch((string) ($settings['mainBranchName'] ?? GitGraphBuilder::INITIAL_BRANCH), isset($settings['mainBranchOrder']) ? (int) $settings['mainBranchOrder'] : null);
        }
        if (false === ($settings['showBranches'] ?? true)) {
            $builder->withoutBranchNames();
        }
        if (false === ($settings['showCommitLabel'] ?? true)) {
            $builder->withoutCommitLabels();
        }
    }

    private function parseStatement(Line $line, GitGraphBuilder $builder): void
    {
        $matcher = new StatementMatcher($line);

        if (null !== $match = $matcher->matchRule(self::rule(self::COMMIT, '/^commit(\s+\S.*)?$/'))) {
            $this->parseCommit($line, trim($match->optional(1) ?? ''), $builder);

            return;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::BRANCH, '/^branch\s+'.self::NAME.'(?:\s+order:\s*(\d+))?$/'))) {
            $order = $match->optional(2);
            $builder->branch(self::name($match->get(1)), null === $order ? null : (int) $order);

            return;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::OPERATION, '/^(?:checkout|switch)\s+'.self::NAME.'$/'))) {
            $builder->checkout(self::name($match->get(1)));

            return;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::MERGE, '/^merge\s+'.self::NAME.'(\s+\S.*)?$/'))) {
            [$parsed, $type] = $this->attributes($line, trim($match->optional(2) ?? ''), 'merge');
            $builder->merge(self::name($match->get(1)), self::id($parsed['id'] ?? null), $parsed['tag'] ?? null, $type);

            return;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::CHERRY_PICK, '/^cherry-pick(\s+\S.*)?$/'))) {
            $parsed = QuotedAttributeList::parse(
                $line,
                trim($match->optional(1) ?? ''),
                ['id', 'tag', 'parent'],
                'Invalid cherry-pick attribute, expected id: "...", tag: "..." or parent: "..."',
                'Duplicate cherry-pick attribute',
            );
            if (!isset($parsed['id'])) {
                throw ParseErrors::syntax($line, 'A cherry-pick names the commit it copies with id: "..."');
            }
            $builder->cherryPick($parsed['id'], $parsed['tag'] ?? null, $parsed['parent'] ?? null);

            return;
        }

        throw ParseErrors::unsupported($line, 'gitGraph');
    }

    private function parseCommit(Line $line, string $attributes, GitGraphBuilder $builder): void
    {
        [$parsed, $type] = $this->attributes($line, $attributes, 'commit');
        $builder->commit(self::id($parsed['id'] ?? null), $parsed['tag'] ?? null, $type, $parsed['msg'] ?? null);
    }

    /**
     * Parses the attribute list of a commit or merge statement: zero or more
     * of `id: "..."`, `tag: "..."`, `type: NORMAL|REVERSE|HIGHLIGHT` and, on a
     * commit, `msg: "..."`, each at most once, in any order.
     *
     * @return array{0: array<string, string>, 1: CommitType}
     */
    private function attributes(Line $line, string $attributes, string $statement): array
    {
        // The type is a bare keyword; it is lifted out before the quoted
        // attributes are read, and left alone inside a quoted value.
        $type = CommitType::Normal;
        $types = preg_match_all('/"[^"]*"(*SKIP)(*F)|(?<!\S)type:\s*(NORMAL|REVERSE|HIGHLIGHT)(?!\S)/', $attributes, $matches);
        if ($types > 1) {
            throw ParseErrors::syntax($line, \sprintf('Duplicate %s attribute "type"', $statement));
        }
        if (1 === $types) {
            $type = CommitType::from($matches[1][0]);
            $attributes = trim((string) preg_replace('/"[^"]*"(*SKIP)(*F)|(?<!\S)type:\s*(?:NORMAL|REVERSE|HIGHLIGHT)(?!\S)/', '', $attributes));
        }

        $parsed = QuotedAttributeList::parse(
            $line,
            $attributes,
            'commit' === $statement ? ['id', 'msg', 'tag'] : ['id', 'tag'],
            \sprintf('Invalid %s attribute, expected id: "...", %stag: "..." or type: NORMAL, REVERSE or HIGHLIGHT', $statement, 'commit' === $statement ? 'msg: "...", ' : ''),
            \sprintf('Duplicate %s attribute', $statement),
        );

        return [$parsed, $type];
    }

    /**
     * A branch name without the quotes around it.
     */
    private static function name(string $written): string
    {
        return 1 === preg_match('/^(["\'])(.*)\1$/', $written, $match) ? $match[2] : $written;
    }

    /**
     * A commit id; Mermaid generates one for an empty id, as for none.
     */
    private static function id(?string $id): ?string
    {
        return '' === $id ? null : $id;
    }

    private static function rule(string $name, string $pattern): StatementRule
    {
        return StatementRules::get($name, $pattern);
    }
}
