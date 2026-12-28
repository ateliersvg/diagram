---
order: 0
title: Diagram types
description: 'The seventeen diagram types: which one to choose, with a thumbnail of each.'
---
# Diagram types

Seventeen types. Each one has a PHP builder, a layout and an SVG renderer; all but Venn also read Mermaid and write it back.

## Which type

| To show | Use | Mermaid header | Builder |
|---|---|---|---|
| steps and decisions | [Flowchart](flowchart.md) | `flowchart`, `graph` | `Diagram::flowchart()` |
| states and the transitions between them | [State](state-diagram.md) | `stateDiagram-v2` | `Diagram::state()` |
| messages between participants, in order | [Sequence](sequence-diagram.md) | `sequenceDiagram` | `Diagram::sequence()` |
| classes, their members and relations | [Class](class-diagram.md) | `classDiagram` | `Diagram::classDiagram()` |
| entities, attributes and cardinalities | [ER](er-diagram.md) | `erDiagram` | `Diagram::er()` |
| requirements and what satisfies or verifies them | [Requirement](requirement-diagram.md) | `requirementDiagram` | `Diagram::requirement()` |
| people, systems, containers and components | [C4](c4-diagram.md) | `C4Context`, `C4Container`, `C4Component` | `Diagram::c4()` |
| services and their links, grouped | [Architecture](architecture-diagram.md) | `architecture-beta` | `Diagram::architecture()` |
| blocks on a grid, joined by arrows | [Block](block-diagram.md) | `block-beta` | `Diagram::block()` |
| tasks on a time axis, with dependencies | [Gantt](gantt-chart.md) | `gantt` | `Diagram::gantt()` |
| events by period, in sections | [Timeline](timeline-diagram.md) | `timeline` | `Diagram::timeline()` |
| commits, branches and merges | [Git graph](git-graph.md) | `gitGraph` | `Diagram::git()` |
| a user's tasks, each scored | [Journey](journey-diagram.md) | `journey` | `Diagram::journey()` |
| shares of a whole | [Pie](pie-chart.md) | `pie` | `Diagram::pie()` |
| how two or three sets overlap | [Venn](venn-diagram.md) | none: PHP only | `Diagram::venn()` |
| ideas branching from one root | [Mindmap](mindmap-diagram.md) | `mindmap` | `Diagram::mindmap()` |
| cards in columns | [Kanban](kanban-diagram.md) | `kanban` | `Diagram::kanban()` |

Each page has the same sections: when to use, an example in Mermaid and in PHP, the Mermaid syntax, the builder API, styling, layout, themes, round-trip, errors and the model.

## At a glance

The example of each page, drawn with `Theme::default()`. Click a thumbnail for its page, where the figure is full size.

| | | |
|---|---|---|
| <a href="flowchart.md"><img src="../images/flowchart.svg" width="200" alt="An order flow from top to bottom: a stadium, a decision, a payment subgraph holding a subroutine and a hexagon, a cylinder, a circle and a rounded node, joined by solid, dotted, thick and cross-ended links"></a><br>[Flowchart](flowchart.md) | <a href="state-diagram.md"><img src="../images/state-diagram.svg" width="200" alt="An order lifecycle from left to right: Idle, a Checking out composite state holding Cart and Paid, a choice, and Shipped, with a note right of Idle, above the composite"></a><br>[State](state-diagram.md) | <a href="sequence-diagram.md"><img src="../images/sequence-diagram.svg" width="200" alt="A checkout sequence between a customer, an API and a database: numbered messages, an activation bar, a note over two lifelines, and an alt block inside a loop"></a><br>[Sequence](sequence-diagram.md) |
| <a href="class-diagram.md"><img src="../images/class-diagram.svg" width="200" alt="A class diagram: Circle realizes the Shape interface; Order is composed of one or more OrderLine, which points to Product"></a><br>[Class](class-diagram.md) | <a href="er-diagram.md"><img src="../images/er-diagram.svg" width="200" alt="An entity relationship diagram: CUSTOMER places ORDER, ORDER contains LINE-ITEM, PRODUCT is listed in LINE-ITEM, with crow's-foot cardinalities and attribute tables"></a><br>[ER](er-diagram.md) | <a href="requirement-diagram.md"><img src="../images/requirement-diagram.svg" width="200" alt="A requirement diagram: the checkout requirement contains the receipt requirement, the cart element satisfies it and the e2e element verifies it"></a><br>[Requirement](requirement-diagram.md) |
| <a href="c4-diagram.md"><img src="../images/c4-diagram.svg" width="200" alt="A C4 container diagram: a Buyer uses the Web App inside the Shop Platform boundary, which calls the API, which reads and writes the Orders DB; the Buyer also pays through Stripe, an external system"></a><br>[C4](c4-diagram.md) | <a href="architecture-diagram.md"><img src="../images/architecture-diagram.svg" width="200" alt="An architecture diagram: a Customer in a Users group uses a frontend app in the Web tier, which calls the checkout API; the API writes to an orders database, publishes to a queue and charges an external payment provider"></a><br>[Architecture](architecture-diagram.md) | <a href="block-diagram.md"><img src="../images/block-diagram.svg" width="200" alt="A block diagram on a three-column grid: LayoutSolver points to Grid and, labelled measures, to TextBlock; Grid points into a dashed group holding Rect and Insets"></a><br>[Block](block-diagram.md) |
| <a href="gantt-chart.md"><img src="../images/gantt-chart.svg" width="200" alt="A gantt chart of a release in three sections, Design, Build and Launch, with done, active and critical tasks, dependencies and a milestone"></a><br>[Gantt](gantt-chart.md) | <a href="timeline-diagram.md"><img src="../images/timeline-diagram.svg" width="200" alt="A product launch timeline in two sections, Discovery and Build, with one period holding two events"></a><br>[Timeline](timeline-diagram.md) | <a href="git-graph.md"><img src="../images/git-graph.svg" width="200" alt="A git history: a feature branch with two commits, one tagged beta, cherry-picked onto main, then merged into main with the tag v1.0, followed by a reverse commit"></a><br>[Git graph](git-graph.md) |
| <a href="journey-diagram.md"><img src="../images/journey-diagram.svg" width="200" alt="A checkout user journey in two sections, Browse and Payment, with four tasks scored from 3 to 5 and a face under each"></a><br>[Journey](journey-diagram.md) | <a href="pie-chart.md"><img src="../images/pie-chart.svg" width="200" alt="A pie chart of build time in five slices, with each value in the legend"></a><br>[Pie](pie-chart.md) | <a href="venn-diagram.md"><img src="../images/venn-diagram.svg" width="200" alt="A Venn diagram of three sets, Frontend, Backend and Ops, with labelled regions and the size of each set under its name"></a><br>[Venn](venn-diagram.md) |
| <a href="mindmap-diagram.md"><img src="../images/mindmap-diagram.svg" width="200" alt="A mindmap around a circular Atelier root, with Layout, Diagram and SVG branches and their children, in several node shapes"></a><br>[Mindmap](mindmap-diagram.md) | <a href="kanban-diagram.md"><img src="../images/kanban-diagram.svg" width="200" alt="A kanban board with Todo, Doing and Done columns; one card shows its ticket, assignee and priority"></a><br>[Kanban](kanban-diagram.md) |  |

For how this package reads Mermaid, and how close each grammar is to Mermaid's, see the [Mermaid reference](../reference/mermaid.md).
