<?php

declare(strict_types=1);

namespace Atelier\Diagram\Parser;

use Atelier\Diagram\Architecture\ArchitectureDiagram;
use Atelier\Diagram\Architecture\ArchitectureDiagramBuilder;
use Atelier\Diagram\Architecture\ArchitectureNodeKind;
use Atelier\Diagram\Architecture\ArchitectureSide;
use Atelier\Diagram\Parser\Support\HeaderMatch;
use Atelier\Diagram\Parser\Support\HeaderParser;
use Atelier\Diagram\Parser\Support\IdentifierPattern;
use Atelier\Diagram\Parser\Support\LineParserRunner;
use Atelier\Diagram\Parser\Support\ParseErrors;
use Atelier\Diagram\Parser\Support\ParserDiagnosticCode;
use Atelier\Diagram\Parser\Support\ParserInputLimits;
use Atelier\Diagram\Parser\Support\ParserValues;
use Atelier\Diagram\Parser\Support\StatementMatcher;
use Atelier\Diagram\Parser\Support\StatementRule;
use Atelier\Diagram\Parser\Support\StatementRules;

/**
 * Parses two spellings of an architecture diagram.
 *
 * `architecture-beta` is the Mermaid grammar and the form toMermaid()
 * writes, also read under the bare `architecture` header when the source
 * declares a `service`:
 *
 *     architecture-beta
 *         group api(cloud)[API]
 *         service db(database)[Database] in api
 *         service server(server)[Server] in api
 *         db:L -- R:server
 *
 * Icons choose the node kind. An edge keeps the sides it is written with,
 * which place the services as Mermaid places them, and its arrowheads:
 * none for `--`, at either end for `<--` and `-->`, both for `<-->`. Nested groups and
 * junctions are rejected.
 *
 * `architecture` is the Atelier dialect of earlier releases, still read: node
 * kinds by name (`person`, `system`, `database`, ...), group membership by
 * position, and `A -> B : label` relationships.
 *
 * @implements MermaidDiagramParserInterface<ArchitectureDiagram>
 */
final class ArchitectureDiagramParser implements MermaidDiagramParserInterface
{
    private const string TITLE = 'architecture.title';
    private const string GROUP = 'architecture.group';
    private const string NODE = 'architecture.node';
    private const string RELATIONSHIP = 'architecture.relationship';
    private const string BETA_GROUP = 'architecture.beta_group';
    private const string BETA_SERVICE = 'architecture.beta_service';
    private const string BETA_EDGE = 'architecture.beta_edge';

    public function parse(string $source, ?ParserInputLimits $limits = null, ?HeaderMatch $header = null): ArchitectureDiagram
    {
        [$source, $header] = HeaderParser::resolve($source, $limits, $header);
        $builder = new ArchitectureDiagramBuilder();
        if (null !== $header?->title) {
            $builder->title($header->title);
        }
        $currentGroup = null;
        $runner = LineParserRunner::exact(['architecture', 'architecture-beta'], '"architecture" or "architecture-beta"', '"architecture"');

        // Recent Mermaid versions read the bare `architecture` header as their
        // own grammar too, so a `service` or `junction` statement settles it.
        $beta = 'architecture-beta' === $header?->line->content || 1 === preg_match('/^[ \t]*(?:service|junction)[ \t]/m', $source);

        $statement = function (ArchitectureDiagramBuilder $builder, Line $line) use (&$currentGroup, $beta): void {
            if ($beta) {
                $this->parseBetaLine($builder, $line);

                return;
            }
            $currentGroup = $this->parseLine($builder, $line, $currentGroup);
        };
        $build = static fn (ArchitectureDiagramBuilder $builder): ArchitectureDiagram => $builder->build();

        return $runner->parseWithHeader($source, $builder, $statement, $build, $header, null, $limits);
    }

    private function parseBetaLine(ArchitectureDiagramBuilder $builder, Line $line): void
    {
        $matcher = new StatementMatcher($line);
        $id = IdentifierPattern::STRICT;
        // An icon in parentheses, then a label in brackets, bare or quoted.
        $shape = '(?:\(([A-Za-z0-9_:-]+)\))?(?:\[\s*("(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'|[^\]]*?)\s*\])?';

        if (null !== $match = $matcher->matchRule(self::rule(self::TITLE, '/^title\s+(.+)$/'))) {
            $builder->title(ParserValues::nonEmpty($line, $match->get(1), 'Architecture title'));

            return;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::BETA_GROUP, '/^group\s+('.$id.')'.$shape.'(\s+in\s+'.$id.')?$/'))) {
            if (null !== $match->optional(4)) {
                throw ParseErrors::syntax($line, 'Nested architecture groups are not supported', ParserDiagnosticCode::NestedBlock);
            }
            $label = $match->optional(3);
            $builder->group(self::betaId($match->get(1)), self::betaLabel($line, $label, 'Architecture group'));

            return;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::BETA_SERVICE, '/^service\s+('.$id.')'.$shape.'(?:\s+in\s+('.$id.'))?$/'))) {
            $label = $match->optional(3);
            $group = $match->optional(4);
            $kind = match ($match->optional(2)) {
                'database', 'disk' => ArchitectureNodeKind::Database,
                'server', 'container' => ArchitectureNodeKind::Container,
                'cloud', 'system' => ArchitectureNodeKind::System,
                'internet', 'external' => ArchitectureNodeKind::External,
                'queue' => ArchitectureNodeKind::Queue,
                'user', 'person' => ArchitectureNodeKind::Person,
                default => ArchitectureNodeKind::Component,
            };
            $builder->node(
                $kind,
                self::betaId($match->get(1)),
                self::betaLabel($line, $label, 'Architecture service'),
                null !== $group && '' !== $group ? self::betaId($group) : null,
            );

            return;
        }

        // db:L -- R:server, with optional arrowheads, a `{group}` suffix and a `-[label]-` title.
        $side = '[LRTB]';
        if (null !== $match = $matcher->matchRule(self::rule(self::BETA_EDGE, '/^('.$id.')(?:\{group\})?\s*:\s*('.$side.')\s*(<)?-(?:-|\[\s*("(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'|[^\]]*?)\s*\]-)(>)?\s*('.$side.')\s*:\s*('.$id.')(?:\{group\})?$/'))) {
            $builder->relationship(
                self::betaId($match->get(1)),
                self::betaId($match->get(7)),
                self::betaLabel($line, $match->optional(4), 'Architecture edge'),
                ArchitectureSide::from($match->get(2)),
                ArchitectureSide::from($match->get(6)),
                '<' === $match->optional(3),
                '>' === $match->optional(5),
            );

            return;
        }

        throw ParseErrors::unsupported($line, 'architecture diagram');
    }

    private function parseLine(ArchitectureDiagramBuilder $builder, Line $line, ?string $currentGroup): ?string
    {
        $matcher = new StatementMatcher($line);
        $id = IdentifierPattern::STRICT;
        $kind = 'person|system|container|component|database|queue|external';

        if (null !== $match = $matcher->matchRule(self::rule(self::TITLE, '/^title\s+(.+)$/'))) {
            $builder->title(ParserValues::nonEmpty($line, $match->get(1), 'Architecture title'));

            return $currentGroup;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::GROUP, '/^group\s+('.$id.')(?:\s+\[([^\]]*)\])?$/'))) {
            $builder->group($match->get(1), null !== $match->optional(2) ? ParserValues::nonEmptyLabel($line, $match->get(2), 'Architecture group') : null);

            return $match->get(1);
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::NODE, '/^('.$kind.')\s+('.$id.')(?:\s+\[([^\]]*)\])?$/'))) {
            $builder->node($match->get(1), $match->get(2), null !== $match->optional(3) ? ParserValues::nonEmptyLabel($line, $match->get(3), 'Architecture node') : null, $currentGroup);

            return $currentGroup;
        }

        if (null !== $match = $matcher->matchRule(self::rule(self::RELATIONSHIP, '/^('.$id.')\s*->\s*('.$id.')(?:\s*:\s*(.*))?$/'))) {
            $builder->relationship($match->get(1), $match->get(2), null !== $match->optional(3) ? ParserValues::nonEmptyLabel($line, $match->get(3), 'Architecture relationship') : null);

            return $currentGroup;
        }

        throw ParseErrors::unsupported($line, 'architecture diagram');
    }

    private static function betaLabel(Line $line, ?string $label, string $what): ?string
    {
        if (null === $label || '' === $label) {
            return null;
        }

        // As Mermaid reads it: matching quotes come off, then `\"` and `\'`.
        if (\strlen($label) >= 2 && \in_array($label[0], ['"', "'"], true) && $label[0] === $label[-1]) {
            $label = str_replace(['\\"', "\\'"], ['"', "'"], substr($label, 1, -1));
        }

        return ParserValues::nonEmptyLabel($line, $label, $what);
    }

    /**
     * The underscore the serializer puts before a keyword id comes off.
     */
    private static function betaId(string $id): string
    {
        return str_starts_with($id, '_') && 1 === preg_match(ArchitectureDiagram::MERMAID_KEYWORD_ID, substr($id, 1)) ? substr($id, 1) : $id;
    }

    private static function rule(string $name, string $pattern): StatementRule
    {
        return StatementRules::get($name, $pattern);
    }
}
