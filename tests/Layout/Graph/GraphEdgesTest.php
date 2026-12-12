<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Graph;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Layout\Graph\GraphRouter;
use Atelier\Diagram\Layout\Graph\RankChannels;
use Atelier\Diagram\Layout\LayoutRegistry;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Tests\Layout\Support\SceneGeometry;
use Atelier\Diagram\Theme\Theme;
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
}
