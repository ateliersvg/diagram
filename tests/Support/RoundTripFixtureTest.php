<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Support;

use Atelier\Diagram\Parser\MermaidParser;
use Atelier\Diagram\Renderer\Markdown\MarkdownRenderer;
use Atelier\Diagram\Renderer\Svg\SvgRenderer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(MermaidParser::class)]
#[CoversClass(MarkdownRenderer::class)]
#[CoversClass(SvgRenderer::class)]
final class RoundTripFixtureTest extends TestCase
{
    #[DataProvider('canonicalSources')]
    public function testCanonicalMermaidSourceRoundTrip(string $source): void
    {
        RoundTripFixture::assertCanonicalMermaidSourceRoundTrip($this, $source);
    }

    #[DataProvider('canonicalSources')]
    public function testMarkdownFencedMermaidSourceRoundTrip(string $source): void
    {
        RoundTripFixture::assertMarkdownFencedMermaidSourceRoundTrip($this, $source);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function canonicalSources(): iterable
    {
        yield 'state' => ["stateDiagram-v2\n    [*] --> Idle\n    Idle --> Done : finish\n"];
        yield 'git' => ["gitGraph\n    commit id: \"a1\"\n"];
        yield 'sequence' => ["sequenceDiagram\n    participant User\n    participant Api\n    User->>Api: Pay\n"];
        yield 'flowchart' => ["flowchart TD\n    A[Cart]\n    B[Payment]\n    A -->|pay| B\n"];
        yield 'class' => ["classDiagram\n    class User\n    User : +email string\n"];
        yield 'er' => ["erDiagram\n    CUSTOMER {\n        string email\n    }\n    CUSTOMER ||--o{ ORDER : places\n"];
        yield 'timeline' => ["timeline\n    section Discovery\n        2026-01 : Research complete\n"];
        yield 'journey' => ["journey\n    section Browse\n        Open product page: 5: Customer\n"];
        yield 'mindmap' => ["mindmap\n  root((Atelier))\n    Layout\n"];
        yield 'requirement' => ["requirementDiagram\n    requirement checkout {\n        id: REQ-1\n        text: Customer can checkout\n    }\n"];
        yield 'kanban' => ["kanban\n    todo [Todo]\n        REQ-1 [Write parser]\n"];
        yield 'block' => ["block\n    block Solver [LayoutSolver]\n    block Grid [Grid]\n    Solver -> Grid : solves\n"];
        yield 'architecture' => ["architecture\n    component App [Frontend app]\n    component Api [Checkout API]\n    App -> Api : calls\n"];
        yield 'c4' => ["C4Container\n    Person(buyer, \"Buyer\")\n    Container(api, \"API\", \"PHP\")\n    Rel(buyer, api, \"uses\")\n"];
        yield 'flowchart shapes and links' => ["---\ntitle: Order flow\n---\ngraph RL;\n    A([Start]) --> B{In stock?} -->|yes| C[[Charge]]\n    B -. no .-> D[(Backlog)] & E((Stop))\n    C ==> F{{Ship}}\n    F --x A\n    subgraph pay [Payment]\n        C\n    end\n"];
        yield 'sequence fragments' => ["sequenceDiagram\n    autonumber\n    actor U as User\n    participant A\n    Note over U,A: Start\n    U->>+A: Pay\n    rect rgb(191, 223, 255)\n    loop Retry\n    alt Saved\n    A-->>U: ok\n    else Conflict\n    A--xU: no\n    end\n    end\n    end\n    critical Commit\n    A-)U: done\n    option Timeout\n    A->U: late\n    end\n    Note right of A: Logged\n    deactivate A\n"];
        yield 'state composites' => ["stateDiagram-v2\n    direction RL\n    [*] --> Idle\n    state \"Checking out\" as Checkout {\n        direction TB\n        [*] --> Cart\n        Cart --> [*]\n    }\n    Idle --> Checkout\n    state ready <<choice>>\n    Checkout --> ready\n    ready --> Idle : declined\n    note right of Idle: Waits\n"];
        yield 'class relations' => ["classDiagram\n    class Shape {\n        <<interface>>\n        +area() float\n    }\n    Shape <|.. Circle\n    Order \"1\" *-- \"1..*\" OrderLine : contains\n    Canvas o-- Shape\n    Canvas ..> Renderer\n"];
        yield 'er keys and tokens' => ["erDiagram\n    ORDER {\n        int id PK\n        int customer_id FK \"the buyer\"\n    }\n    CUSTOMER ||--o{ ORDER : places\n    ORDER }|..|{ LINE-ITEM : \"is made of\"\n"];
        yield 'pie' => ["pie showData\n    title Pets adopted by volunteers\n    \"Dogs\" : 386\n    \"Cats\" : 85.5\n"];
        yield 'gantt' => ["gantt\n    dateFormat YYYY-MM-DD HH:mm\n    axisFormat %H:%M\n    Setup : setup, 2026-01-05 09:00, 30m\n    section Talks\n    Keynote : crit, 1h\n    Panel : after setup, until task1\n"];
        yield 'timeline without sections' => ["timeline\n    title History\n    2002 : LinkedIn\n    2004 : Facebook : Google\n         : Flickr\n"];
        yield 'kanban metadata' => ["kanban\n  Todo\n    [Create Documentation]\n    id3[Update Database Function]@{ ticket: MC-2037, assigned: 'knsv', priority: 'High' }\n"];
        yield 'state styles' => ["stateDiagram-v2\n    [*] --> Idle\n    state Busy {\n        [*] --> Working\n        Working --> [*]\n    }\n    Idle --> Busy : start\n    Busy --> Failed\n    classDef hot fill:#fee2e2,stroke:#b91c1c,stroke-width:2px\n    classDef calm fill:#dcfce7\n    class Idle calm\n    class Failed,Working hot\n    style Idle color:#14532d,font-weight:bold\n"];
        yield 'class styles' => ["classDiagram\n    class Order\n    Order : +id int\n    class Item\n    Item \"*\" --* \"1\" Order : holds\n    cssClass \"Order\" hot\n    cssClass \"Order,Item\" quiet\n    classDef quiet fill:#f1f5f9,stroke-dasharray:4 2\n    classDef hot fill:#fee2e2,stroke:#b91c1c\n    style Item stroke:#0f172a,stroke-width:2px\n"];
        yield 'er styles' => ["erDiagram\n    CUSTOMER {\n        string name\n    }\n    ORDER {\n    }\n    CUSTOMER ||--o{ ORDER : places\n    classDef calm fill:#dcfce7\n    classDef quiet fill:#dcfce7\n    classDef hot stroke:#b91c1c,stroke-width:2px\n    class CUSTOMER calm\n    class ORDER hot\n    class CUSTOMER,ORDER quiet\n    style ORDER color:#7f1d1d,font-weight:bold\n"];
        yield 'block styles' => ["block-beta\n    block:Core[\"Core\"]\n        Api[\"Api\"]\n        Db[\"Db\"]\n    end\n    Web[\"Web\"]\n    Web --> Api\n    classDef hot fill:#fee2e2,stroke:#b91c1c\n    class Api,Web hot\n    style Db fill:#dcfce7,stroke-dasharray:4 2\n"];
        yield 'architecture-beta' => ["architecture-beta\n    group api(cloud)[API]\n    service db(database)[Database] in api\n    service gateway(internet)[Gateway]\n    gateway:R --> L:db\n"];
    }
}
