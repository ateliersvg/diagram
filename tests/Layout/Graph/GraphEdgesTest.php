<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Graph;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Layout\Graph\GraphRouter;
use Atelier\Diagram\Layout\Graph\RankChannels;
use Atelier\Diagram\Layout\LayoutRegistry;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Tests\Layout\Support\SceneGeometry;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Geometry\Rect;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Edges of every diagram drawn as a ranked graph, read back from the
 * scene.
 */
#[CoversClass(GraphRouter::class)]
#[CoversClass(RankChannels::class)]
final class GraphEdgesTest extends TestCase
{
    use SceneGeometry;

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function diagrams(): iterable
    {
        yield 'a class tree whose facing ports could line up' => ['classDiagram
    Animal <|-- Dog
    Animal <|-- Cat
    Owner "1" --> "*" Dog : owns
    Owner "1" --> "*" Cat : owns
    Vet --> Animal : treats
    Clinic o-- Vet
    Clinic "1" o-- "*" Owner : registers
    class Animal {
        +String name
        +eat()
    }
'];
        yield 'a state machine across, a back edge beside a forward one' => ['stateDiagram-v2
    direction LR
    state "In review" as Review
    [*] --> Draft
    Draft --> Review : submit
    Review --> Review : amend
    Review --> Approved : approve
    Review --> Rejected : reject
    Rejected --> Draft : revise
    Approved --> Shipped : ship
    Shipped --> Delivered : deliver
    Delivered --> [*]
'];
        yield 'nested states' => ['stateDiagram-v2
    [*] --> Idle
    Idle --> Active : start
    state Active {
        [*] --> Loading
        Loading --> Ready : loaded
        Ready --> Saving : save
        Saving --> Ready : saved
        state Saving {
            [*] --> Writing
            Writing --> Flushing
            Flushing --> [*]
        }
        Ready --> [*] : stop
    }
    Active --> Idle : stopped
    Active --> Error : disk full
    Error --> Active : retry
    Error --> [*]
    Idle --> [*]
'];
        yield 'an ER diagram' => ['erDiagram
    CUSTOMER ||--o{ ORDER : places
    ORDER ||--|{ LINE-ITEM : contains
    CUSTOMER }|..|{ DELIVERY-ADDRESS : uses
'];
        yield 'a requirement diagram' => ['requirementDiagram

    requirement test_req {
    id: 1
    text: the test text.
    risk: high
    verifymethod: test
    }

    element test_entity {
    type: simulation
    }

    test_entity - satisfies -> test_req
'];
        yield 'a C4 container diagram' => ['C4Container
    title Container diagram for Internet Banking System

    System_Ext(email_system, "E-Mail System", "The internal Microsoft Exchange system")
    Person(customer, Customer, "A customer of the bank, with personal bank accounts")

    Container_Boundary(c1, "Internet Banking") {
        Container(spa, "Single-Page App", "JavaScript, Angular", "Provides all the Internet banking functionality to customers via their web browser")
        Container_Ext(mobile_app, "Mobile App", "C#, Xamarin", "Provides a limited subset of the Internet banking functionality to customers via their mobile device")
        Container(web_app, "Web Application", "Java, Spring MVC", "Delivers the static content and the Internet banking SPA")
        ContainerDb(database, "Database", "SQL Database", "Stores user registration information, hashed auth credentials, access logs, etc.")
        Container_Ext(backend_api, "API Application", "Java, Docker Container", "Provides Internet banking functionality via API")
    }

    System_Ext(banking_system, "Mainframe Banking System", "Stores all of the core banking information about customers, accounts, transactions, etc.")

    Rel(customer, web_app, "Uses", "HTTPS")
    Rel(customer, spa, "Uses", "HTTPS")
    Rel(customer, mobile_app, "Uses")

    Rel(web_app, spa, "Delivers")
    Rel(spa, backend_api, "Uses", "async, JSON/HTTPS")
    Rel(mobile_app, backend_api, "Uses", "async, JSON/HTTPS")
    Rel(backend_api, database, "Reads from and writes to", "sync, JDBC")

    Rel(email_system, customer, "Sends e-mails to")
    Rel(backend_api, email_system, "Sends e-mails using", "sync, SMTP")
    Rel(backend_api, banking_system, "Uses", "sync/async, XML/HTTPS")
'];
        yield 'a flowchart with a loop back' => ['flowchart TD
    A[Start] --> B{Is it?}
    B -->|Yes| C[OK]
    C --> D[Rethink]
    D --> B
    B ---->|No| E[End]
'];
    }

    #[DataProvider('diagrams')]
    public function testNoTwoEdgesRunAlongOneLine(string $source): void
    {
        $scene = LayoutRegistry::default()->layout(Diagram::fromMermaid($source)->getModel(), Theme::default());

        // Markers drawn as several strokes, such as crow's feet, are left out.
        self::assertNoSharedStretch(array_values(array_filter(self::paths($scene->nodes), static fn (PathNode $path): bool => 1 === substr_count($path->data, 'M'))));
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function labelled(): iterable
    {
        yield 'parallel transitions both ways' => ['stateDiagram-v2
  A --> B : x
  B --> A : y
  A --> B : z
  B --> A
'];
        yield 'parallel class relations' => ['classDiagram
  A --> B : one
  B --> A : two
  A --> B : three
  A *-- B
'];
        yield 'parallel ER relationships' => ['erDiagram
  A ||--o{ B : places
  B ||--o{ A : "is placed by"
  A }|..|{ B : "relates loosely"
'];
        yield 'nine requirement relations between two boxes' => ['requirementDiagram
  requirement r1 {
    id: 1
    text: t
  }
  element e1 {
    type: sim
  }
  e1 - satisfies -> r1
  e1 - verifies -> r1
  r1 - contains -> e1
  e1 - satisfies -> r1
  e1 - verifies -> r1
  r1 - contains -> e1
  e1 - satisfies -> r1
  e1 - verifies -> r1
  r1 - contains -> e1
'];
        yield 'transitions with loops and a long way back' => ['stateDiagram-v2
    [*] --> A
    A --> B : go
    A --> B : skip
    B --> A : undo
    B --> C : next
    C --> A : reset everything<br>and restart
    C --> C : tick
    A --> A : wait
    C --> [*]
'];
        yield 'parallel flowchart edges across' => ['flowchart LR
    A -->|one| B
    A -->|two| B
    B -->|back| A
    A -.->|dotted| B
    B --> C
    C -->|cycle back<br>to the start| A
    C -->|self loop| C
    A --> C
'];
        yield 'transitions both ways inside a composite state' => ['stateDiagram-v2
    [*] --> Inner
    state Inner {
        X --> Y : go
        Y --> X : back
    }
    Inner --> [*]
'];
        yield 'a class tree' => ['classDiagram
    Shape <|-- Polygon
    Shape <|-- Ellipse
    Polygon <|-- Triangle
    Polygon <|-- Rectangle
    Rectangle <|-- Square
    Ellipse <|-- Circle
    Canvas "1" *-- "many" Shape : contains
    Canvas --> Renderer : uses
    Renderer ..> Shape : draws
    Renderer <|.. SvgRenderer
    Renderer <|.. PngRenderer
    Square --> Circle : inscribes
    Shape --> Shape : groups
    Triangle ..> Rectangle : "bounding box\\nof"
    class Shape {
        <<abstract>>
        +area() float
        +perimeter() float
    }
    class Renderer {
        <<interface>>
        +render(Shape s)
    }
'];
    }

    #[DataProvider('labelled')]
    public function testLabelsKeepClearOfEachOtherTheBoxesAndTheOtherEdges(string $source): void
    {
        $scene = LayoutRegistry::default()->layout(Diagram::fromMermaid($source)->getModel(), Theme::default());
        $nodes = self::flattened($scene->nodes);

        $halos = [];
        $boxes = [];
        foreach ($nodes as $node) {
            if ($node instanceof RectNode) {
                $rect = new Rect($node->x, $node->y, $node->width, $node->height);
                if (0.96 === $node->style->opacity) {
                    $halos[] = $rect;
                } else {
                    $boxes[] = $rect;
                }
            }
        }
        $this->assertNotEmpty($halos);
        $edges = array_values(array_filter(self::paths($nodes), static fn (PathNode $path): bool => 1 === substr_count($path->data, 'M')));
        foreach ($halos as $k => $halo) {
            foreach (\array_slice($halos, $k + 1) as $other) {
                $this->assertFalse(self::overlap($halo, $other), \sprintf('The labels at %s,%s and %s,%s overlap.', $halo->x, $halo->y, $other->x, $other->y));
            }
            foreach ($boxes as $box) {
                // A label may sit inside a box, as in a cluster, but not over its border.
                $inside = $halo->x >= $box->x && $halo->y >= $box->y && $halo->x + $halo->width <= $box->x + $box->width && $halo->y + $halo->height <= $box->y + $box->height;
                $this->assertTrue($inside || !self::overlap($halo, $box), \sprintf('The label at %s,%s covers the box at %s,%s.', $halo->x, $halo->y, $box->x, $box->y));
            }
            // Only its own edge runs under a label.
            $under = array_filter($edges, static function (PathNode $path) use ($halo): bool {
                $points = self::pathPoints($path);
                for ($i = 1, $count = \count($points); $i < $count; ++$i) {
                    [[$x1, $y1], [$x2, $y2]] = [$points[$i - 1], $points[$i]];
                    if (self::overlap($halo, new Rect(min($x1, $x2), min($y1, $y2), abs($x2 - $x1), abs($y2 - $y1)))) {
                        return true;
                    }
                }

                return false;
            });
            $this->assertLessThanOrEqual(1, \count($under), \sprintf('%d edges run under the label at %s,%s.', \count($under), $halo->x, $halo->y));
        }
    }

    public function testADenseDiagramStaysWithinItsMemory(): void
    {
        // A hundred requirements and six hundred labelled relations, every
        // one but the first reached from six earlier ones.
        $source = "requirementDiagram\n";
        for ($node = 0; $node < 100; ++$node) {
            $source .= "  requirement R{$node} {\n    id: {$node}\n  }\n";
        }
        $kinds = ['contains', 'satisfies', 'traces', 'verifies'];
        $count = 0;
        for ($node = 1; $node < 100; ++$node) {
            foreach ([($node * 7) % $node, ($node * 13 + 5) % $node, intdiv($node, 2), ($node * 31 + 3) % $node, $node - 1, ($node * 3) % $node] as $from) {
                $source .= "  R{$from} - {$kinds[$count++ % 4]} -> R{$node}\n";
            }
        }
        $model = Diagram::fromMermaid($source)->getModel();

        memory_reset_peak_usage();
        $before = memory_get_peak_usage();
        LayoutRegistry::default()->layout($model, Theme::default());

        // About 8 MB; filing long segments in every cell they cross, and
        // every channel's label room through all its ranks, took 37.
        $this->assertLessThan(20_000_000, memory_get_peak_usage() - $before);
    }

    private static function overlap(Rect $a, Rect $b): bool
    {
        return $a->x < $b->x + $b->width - 0.5 && $b->x < $a->x + $a->width - 0.5 && $a->y < $b->y + $b->height - 0.5 && $b->y < $a->y + $a->height - 0.5;
    }
}
