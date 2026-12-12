---
order: 0
---
# Every Diagram Type

Seventeen types, each with a fluent PHP builder, a layout engine, and an SVG renderer. All of them except Venn also parse a Mermaid subset and render canonical Mermaid back.

<div class="figure-grid">
<figure><a href="flowchart.md"><img src="../images/flowchart.svg" alt="An order flow from top to bottom: a stadium, a decision, a payment subgraph holding a subroutine and a hexagon, a cylinder, a circle and a rounded node, joined by solid, dotted, thick and cross-ended links"></a><figcaption><a href="flowchart.md">Flowchart</a></figcaption></figure>
<figure><a href="state-diagram.md"><img src="../images/state-diagram.svg" alt="An order lifecycle from left to right: Idle, a Checking out composite state holding Cart and Paid, a choice, and Shipped, with a note under Idle"></a><figcaption><a href="state-diagram.md">State</a></figcaption></figure>
<figure><a href="sequence-diagram.md"><img src="../images/sequence-diagram.svg" alt="A checkout sequence between a customer, an API and a database: numbered messages, an activation bar, a note over two lifelines, and an alt block inside a loop"></a><figcaption><a href="sequence-diagram.md">Sequence</a></figcaption></figure>
<figure><a href="class-diagram.md"><img src="../images/class-diagram.svg" alt="A class diagram: Circle realizes the Shape interface; Order is composed of one or more OrderLine, which points to Product"></a><figcaption><a href="class-diagram.md">Class</a></figcaption></figure>
<figure><a href="er-diagram.md"><img src="../images/er-diagram.svg" alt="An entity relationship diagram: CUSTOMER places ORDER, ORDER contains LINE-ITEM, PRODUCT is listed in LINE-ITEM, with crow's-foot cardinalities and attribute tables"></a><figcaption><a href="er-diagram.md">ER</a></figcaption></figure>
<figure><a href="git-graph.md"><img src="../images/git-graph.svg" alt="A git history: a feature branch with two commits, one tagged beta, cherry-picked onto main, then merged into main with the tag v1.0, followed by a reverse commit"></a><figcaption><a href="git-graph.md">Git graph</a></figcaption></figure>
<figure><a href="venn-diagram.md"><img src="../images/venn-diagram.svg" alt="A Venn diagram of three sets, Frontend, Backend and Ops, with labelled regions and the size of each set under its name"></a><figcaption><a href="venn-diagram.md">Venn</a></figcaption></figure>
<figure><a href="timeline-diagram.md"><img src="../images/timeline-diagram.svg" alt="A product launch timeline in two sections, Discovery and Build, with one period holding two events"></a><figcaption><a href="timeline-diagram.md">Timeline</a></figcaption></figure>
<figure><a href="pie-chart.md"><img src="../images/pie-chart.svg" alt="A pie chart of build time in five slices, with each value in the legend"></a><figcaption><a href="pie-chart.md">Pie</a></figcaption></figure>
<figure><a href="gantt-chart.md"><img src="../images/gantt-chart.svg" alt="A gantt chart of a release in three sections, Design, Build and Launch, with done, active and critical tasks, dependencies and a milestone"></a><figcaption><a href="gantt-chart.md">Gantt</a></figcaption></figure>
<figure><a href="journey-diagram.md"><img src="../images/journey-diagram.svg" alt="A checkout user journey in two sections, Browse and Payment, with four tasks scored from 3 to 5 and a face under each"></a><figcaption><a href="journey-diagram.md">Journey</a></figcaption></figure>
<figure><a href="mindmap-diagram.md"><img src="../images/mindmap-diagram.svg" alt="A mindmap around a circular Atelier root, with Layout, Diagram and SVG branches and their children, in several node shapes"></a><figcaption><a href="mindmap-diagram.md">Mindmap</a></figcaption></figure>
<figure><a href="requirement-diagram.md"><img src="../images/requirement-diagram.svg" alt="A requirement diagram: the checkout requirement contains the receipt requirement, the cart element satisfies it and the e2e element verifies it"></a><figcaption><a href="requirement-diagram.md">Requirement</a></figcaption></figure>
<figure><a href="kanban-diagram.md"><img src="../images/kanban-diagram.svg" alt="A kanban board with Todo, Doing and Done columns; one card shows its ticket, assignee and priority"></a><figcaption><a href="kanban-diagram.md">Kanban</a></figcaption></figure>
<figure><a href="block-diagram.md"><img src="../images/block-diagram.svg" alt="A block diagram on a three-column grid: LayoutSolver points to Grid and, labelled measures, to TextBlock; Grid points into a Primitives group holding Rect and Insets"></a><figcaption><a href="block-diagram.md">Block</a></figcaption></figure>
<figure><a href="architecture-diagram.md"><img src="../images/architecture-diagram.svg" alt="An architecture diagram: a Customer in a Users group uses a frontend app in the Web tier, which calls the checkout API; the API writes to an orders database, publishes to a queue and charges an external payment provider"></a><figcaption><a href="architecture-diagram.md">Architecture</a></figcaption></figure>
<figure><a href="c4-diagram.md"><img src="../images/c4-diagram.svg" alt="A C4 container diagram: a Buyer uses the Web App inside the Shop Platform boundary, which calls the API, which reads and writes the Orders DB; the Buyer also pays through Stripe, an external system"></a><figcaption><a href="c4-diagram.md">C4</a></figcaption></figure>
</div>


Each type page names its header keyword and links the exact grammar it accepts. The full table lives in [Mermaid support](../mermaid.md).
