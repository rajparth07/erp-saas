# Business Workflows

> Status: **Revision 2 approved by the owner on 2026-12-10.**
> Related: [database-design.md](database-design.md) (tables, constraints, state machines) · [integration-design.md](integration-design.md) · [system-architecture.md](system-architecture.md)
>
> Portals referenced below (owner decision A1): the three tenant portals, **Owner/Admin** (`/app/{business}`), **Manufacturer** (`/portal/{business}`) and **Warehouse/Dispatch** (`/warehouse/{business}`), plus the separate internal **Platform Admin** interface (`/platform`). See system architecture §5.4.
>
> Owner decisions A1–A6 (2026-12-10) are incorporated. Steps that depend on provider behaviour still awaiting verification are marked **pending** with their ID from [integration-design.md](integration-design.md) §11.

---

## 1. Order intake and confirmation

```mermaid
flowchart TD
    A["Shopify webhook or reconciliation poll<br/>or manual order"] --> B["Upsert order<br/>(unique per channel + external id)"]
    B --> C{"Confirmation rules"}
    C -- "hold: COD unverified, risk, unmapped variant" --> H["status = on_hold"]
    H -- "resolved" --> C
    C -- "cancelled before confirmation" --> X["status = cancelled"]
    C -- "confirmed" --> D["Snapshot per line:<br/>requires_production + fulfilment strategy"]
    D --> E["Allocate each line (§2)"]
```

| Order type                      | Default rule (tenant setting)                                                     |
| ------------------------------- | --------------------------------------------------------------------------------- |
| Prepaid, payment captured       | Auto-confirm                                                                      |
| COD                             | `on_hold` until verified (manual action now; automated confirmation later)        |
| Line with unmapped variant      | Line blocked (`hold_reason = unmapped_variant`) until mapped; other lines proceed |
| Flagged (risk, high value, tag) | `on_hold` for review                                                              |

Confirmation snapshots each line's **effective** `requires_production` and `fulfillment_strategy` onto `order_items`. Later catalogue edits don't change confirmed orders.

---

## 2. Fulfilment strategies and line allocation

```mermaid
flowchart TD
    L["Confirmed order line<br/>net quantity N"] --> P{"requires_production?"}
    P -- "false (stock_only)" --> S1["Reserve min(N, available)"]
    S1 --> S1b{"Shortage?"}
    S1b -- "no" --> RDY["Line fully reserved"]
    S1b -- "yes" --> BO["Backorder (awaiting_stock)<br/>purchase / replenishment alert"]
    P -- "true" --> ST{"Strategy"}
    ST -- "make_to_order" --> MTO["Requirement: to_produce = N<br/>stock is not used automatically"]
    ST -- "make_to_stock" --> MTS["Reserve min(N, available)"]
    MTS --> MTSb{"Shortage?"}
    MTSb -- "no" --> RDY
    MTSb -- "yes" --> BO2["Backorder (awaiting_stock)<br/>replenishment rule raises a stock requirement"]
    ST -- "stock_first" --> SF["Reserve min(N, available)<br/>quantity_from_stock"]
    SF --> SFb{"Shortage?"}
    SFb -- "no" --> RDY
    SFb -- "yes" --> REQ["Requirement: to_produce = shortage"]
    MTO --> SHEET["Daily production sheet (§3)"]
    REQ --> SHEET
    BO2 --> SHEET
    BO --> WAIT["Allocated FIFO when stock arrives<br/>(PO receipt, production surplus, restock)"]
    BO2 --> WAIT
    WAIT --> RDY
    RDY --> PICK["Pick → pack → dispatch (§6)"]
```

| Strategy                                     | On confirmation                                  | Shortage                                                                                                                    | Returned / restocked units                                                                                               | Cancellation                                  |
| -------------------------------------------- | ------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------- |
| `stock_only` (`requires_production = false`) | Reserve available stock                          | Backorder; low-stock / PO alert                                                                                             | Restock serves backorders FIFO                                                                                           | Release reservation (stock becomes available) |
| `make_to_order`                              | Requirement for the full quantity                | n/a (always produced)                                                                                                       | Go to available stock; not auto-used for MTO lines (planner can manually "fulfil from stock", which lowers `to_produce`) | Release per §3.5                              |
| `make_to_stock`                              | Reserve available stock                          | Backorder; replenishment requirement (`source = replenishment`) raised when projected stock < `min_qty`, up to `target_qty` | Restock serves backorders FIFO                                                                                           | Release reservation                           |
| `stock_first`                                | Reserve available, requirement for the remainder | Requirement for the shortage                                                                                                | Restock serves stock-first requirements (lowers `to_produce` for unplanned quantity) and backorders FIFO                 | Release per §3.5                              |

**Partial allocation example:** a stock-first line of 5 with 3 available → reservation of 3 (`quantity_from_stock = 3`), requirement `to_produce = 2`.

All reservations run in one transaction that locks the `stock_levels` rows, so two orders can't reserve the same last unit.

---

## 3. Production requirements and the daily production sheet

### 3.1 Requirement lifecycle

```mermaid
stateDiagram-v2
    [*] --> awaiting_planning: requirement created
    awaiting_planning --> partially_planned: some quantity allocated
    awaiting_planning --> planned: all quantity allocated
    partially_planned --> planned: rest allocated
    planned --> in_production: stage activity on its batch items
    partially_planned --> in_production: stage activity
    in_production --> partially_received: some units received into stock
    partially_received --> fulfilled: received = to_produce
    in_production --> partially_planned: allocation released (short close)
    awaiting_planning --> on_hold: order on hold
    on_hold --> awaiting_planning: hold released
    awaiting_planning --> cancelled: to_produce reduced to 0
    partially_planned --> cancelled: to_produce reduced to 0
    planned --> cancelled: to_produce reduced to 0
    fulfilled --> [*]
    cancelled --> [*]
```

The status is **derived from quantities** (`to_produce`, `allocated`, `received`). Nothing sets it by hand.

### 3.2 What a daily sheet contains

Each sheet line (one per variant + specification) is a snapshot at `as_of`:

| Column                                                                   | Meaning                                                                                                                                                                                |
| ------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `new_demand_qty`                                                         | Requirement quantity created since the previous sheet's window (new Shopify orders, order edits, exchange orders, replenishment)                                                       |
| `backlog_qty`                                                            | Unplanned quantity from earlier days (never allocated, or released back by a short close / cancellation of a batch)                                                                    |
| `cancelled_qty`                                                          | Quantity released since the previous sheet because orders were cancelled or reduced, which tells the manufacturer what to remove                                                       |
| `in_production_qty`                                                      | Already allocated to batches and not yet received, including partially completed batches. Shown for visibility; not planned again                                                      |
| `received_qty`                                                           | Received into stock since the previous sheet                                                                                                                                           |
| `stock_allocated_qty`                                                    | Demand covered by finished-goods reservations                                                                                                                                          |
| `unassigned_batch_capacity_qty`                                          | Units in existing batches no longer allocated to any order (released WIP)                                                                                                              |
| `held_qty`                                                               | Unplanned quantity withheld because its order line has an open RTO/return impact (§8.1). **Not** in `to_plan_qty`                                                                      |
| `impact_flag` / `impact_affected_qty` / `impact_refs`                    | Most severe RTO/return status on the line (`informational`, `held`, `action_required`), the affected quantity, and references (impact number, RTO/return number, order number, status) |
| `returned_usable_qty` / `returned_applied_qty`                           | Matching returned-stock lots (§3.7), inspected and usable, and how much of it was reserved for this line's demand during generation                                                    |
| `returned_mto_match_qty` / `returned_stock_decision`                     | Usable returned units matching make-to-order demand. Withheld from `to_plan_qty` until the planner applies them or chooses produce anyway                                              |
| `returned_pending_qty` / `returned_not_usable_qty` / `returned_lot_refs` | Matching lots still in transit or awaiting inspection (not usable), damaged/scrapped/customer-specific units (never allocatable), and lot references (lot, RTO/return number, status)  |
| `to_plan_qty`                                                            | `new + backlog − held − returned applied − returned MTO match (pending) − reallocated capacity`: what approval turns into new batches                                                  |

Each line can be expanded to its requirements, showing the Shopify order name and ID, the order-line ID, variant, size, colour, design, original quantity, its bucket and any RTO/return badge. Lines with an impact are highlighted, sorted to the top in the "Needs attention" filter, and shown in their own column in the PDF/XLSX export.

### 3.3 Generation algorithm (scheduler at cut-off, or on demand)

1. Take a per-tenant lock. If a live daily sheet exists for the date and is still `draft`, mark it `superseded` (approved sheets are never touched).
2. **RTO/return check:** for every requirement that will appear on the sheet (any bucket), look for RTO records (`rto_items`, and every line of an RTO order under `rto_impact_scope = order_open_quantity`) and returns (`return_items`) on its order line.
    - Any RTO/return without an impact record (e.g. a lost event) gets one created now (`detected_by = sheet_generation`), and an integrity alert is raised.
    - Open impacts are re-evaluated with current quantities (§8.1), so holds match the present affected quantity.
3. **Stock and returned-stock check (§3.7):** look up every returned-stock lot matching the line exactly (product, variant, size, colour, design, `spec_hash`). For `stock_first`, `make_to_stock` and `stock_only` demand with unplanned quantity, reserve newly available **sellable** stock, usable returned-lot units first (oldest lot), then other stock, and move that quantity from `to_produce` to `from_stock`. For make-to-order demand, record the usable matching quantity as `returned_mto_match_qty` with decision `pending` instead (never automatic, A7). Record pending and not-usable lot quantities for display. Uninspected, damaged and customer-specific units are never reserved.
4. **Replenishment:** for `make_to_stock` rules, raise or raise-to-target replenishment requirements (projected = available + in production − backorders).
5. **Reallocate released WIP** (setting `reallocate_released_wip`, owner decision A8): unplanned requirements are allocated to unassigned batch capacity first, in FIFO order, **only on an exact match** of product, variant, size, colour, design and production specification, and only for non-customer-specific units and demand (§3.6). Customer-specific matches become approval requests instead. This includes WIP released by RTO/return decisions, so units already being made aren't wasted. Held quantity is not eligible.
6. Compute each line's columns from requirements, allocations, receipts, releases and impacts. Exclude requirements newer than `cancellation_window_minutes` and requirements fully on hold (they appear in the "on hold" panel instead).
7. Write the sheet, its lines, and `production_sheet_line_requirements` (bucket `new`/`backlog`/`in_production`/`cancelled`/`held` per requirement, with `order_item_id`, the most severe open `production_impact_id` and its status). Set `first_sheet_id` on requirements appearing for the first time. Record a `shown_on_sheet` action on each impact.

**Regeneration** repeats all steps. A new RTO/return since the previous draft therefore always shows up on the regenerated sheet. **Approval** re-reads the locked requirements, so quantity held after generation is never allocated, even from a stale draft.

### 3.4 Approval → batches

Approval is refused while any line has `returned_stock_decision = pending` (§3.7).

In one transaction:

1. Lock the requirement rows `FOR UPDATE` (ascending id).
2. Re-read each requirement's unplanned quantity, which may have changed since generation.
3. Create batches per manufacturer (the approver can split lines, choose manufacturers, or defer lines). Then create batch items, the batch stage plan and the `production_item_stages` rows, with `required_qty` = planned quantity.
4. Create `production_allocations` (requirement ↔ batch item) and increment `quantity_allocated` (CHECK-bounded).

After commit, notify each manufacturer (portal + email) and write an audit log. Deferred lines stay unplanned and reappear as backlog on the next sheet.

**Example (from the requirements):**

| Day | Event                                           | Requirement state                 | Tuesday sheet line (Oversized Tee, Black, M)                                       |
| --- | ----------------------------------------------- | --------------------------------- | ---------------------------------------------------------------------------------- |
| Mon | 100 units demanded (stock_first, no stock)      | `to_produce = 100`, unplanned 100 | n/a                                                                                |
| Mon | Monday sheet approved → batch B1 (100)          | allocated 100, unplanned 0        | n/a                                                                                |
| Mon | Manufacturer finishes 60; warehouse receives 60 | received 60, in progress 40       | n/a                                                                                |
| Tue | 50 new units ordered                            | new requirement: unplanned 50     | `new_demand_qty = 50`                                                              |
| Tue | Sheet generated                                 |                                   | `in_production_qty = 40` (B1 outstanding), `received_qty = 60`, `to_plan_qty = 50` |

Tuesday's outstanding manufacturing requirement is **90 units: 40 outstanding from Monday + 50 new**. The 40 are already assigned to B1 and are shown, not re-planned, so the same units are never made twice. Approval creates a new batch for the 50.

**Variant:** if B1 is **short-closed at 60** (the manufacturer can't finish), its 40 active units are released back to the requirements. Tuesday's sheet then shows `backlog_qty = 40` and `to_plan_qty = 90`, and approval re-plans all 90. Stock is checked first in either case: if 30 units came back through returns and were restocked, step 2 covers 30 of the stock-first demand and `to_plan_qty` falls accordingly.

### 3.5 Cancellations and reductions after planning

A reduction of an order line is applied in this order (database design §3.6):

| Where the quantity is           | Effect                                                                                                                                                                                                                                                       |
| ------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Backorder (`awaiting_stock`)    | Simply removed                                                                                                                                                                                                                                               |
| Unplanned requirement           | `to_produce` reduced; `quantity_cancelled` increased                                                                                                                                                                                                         |
| Allocated, batch not yet `sent` | Allocation released; batch item `planned_qty` reduced (with its item stages)                                                                                                                                                                                 |
| Allocated, batch in production  | Allocation released (`released_quantity`); the units continue as **unassigned batch capacity**, reassigned automatically only to an exact-match, non-customer-specific requirement (§3.6), otherwise held for Owner/Admin approval or received as free stock |
| Received / reserved             | Reservation released → available stock (may serve backorders)                                                                                                                                                                                                |
| Shipped                         | Can't be cancelled; becomes a return or RTO                                                                                                                                                                                                                  |

Each release is shown in the next sheet's `cancelled_qty` with its order reference.

### 3.6 Reassigning released work (owner decision A8)

Work is **released** when a batch is short-closed, an order line is cancelled or reduced after allocation, or an RTO/return decision says `continue_as_stock`. Released units stay in the batch as unassigned capacity (`production_batch_items.released_capacity_qty`).

| Case                                                                                                                                                                                                          | What happens                                                                                                                                                                                                                                                                                                                                      |
| ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Exact match, standard product.** Product, variant, size, colour, design and production specification (`spec_hash`) are all equal, and neither the released units nor the target demand is customer-specific | **Automatic** reassignment to unplanned demand in FIFO order (`priority_at`), at sheet generation (§3.3 step 5) and immediately on release. Allocation `allocation_source = auto_reallocation`; manufacturer notified of the new order reference (no customer data).                                                                              |
| Any field differs (e.g. same variant but a different print spec or design version)                                                                                                                            | Never reassigned. Units continue as unassigned capacity and are received as free stock, or the planner reduces/stops them.                                                                                                                                                                                                                        |
| **Customer-specific or personalised** units (product flag `is_customer_specific`, or the original order line carried personalisation properties), or customer-specific target demand                          | **Never automatic.** A `production_reallocation_requests` row is created (`pending`) showing the field-by-field match. An Owner/Admin with `production.reallocation.approve` approves reassignment to a specific requirement, approves receiving as stock, or orders production stopped. Rejected or expired requests leave the units unassigned. |

Approval re-checks, under row locks, that the target requirement still has unplanned quantity and that the units are still unassigned. Every automatic reassignment, request and decision is audited (`production_allocations.allocation_source`, `production_reallocation_requests`, `audit_logs`, and `production_impact_actions` when an impact caused the release).

### 3.7 Returned-stock lots on the sheet

Every RTO and every customer return is tracked as its own **returned-stock lot**, one per returned order line (`returned_stock_lots`, `RSL-…`). A lot is created when the RTO starts or the return is approved (`expected`). It then moves through receipt into quarantine, inspection and allocation. The lot keeps its original order, order line, requirement and batch, so the units stay traceable after they are reused.

| Lot quantity                                           | Counts as usable?                               | Shown on the sheet as                                      |
| ------------------------------------------------------ | ----------------------------------------------- | ---------------------------------------------------------- |
| Expected / in transit                                  | No                                              | `returned_pending_qty`                                     |
| Received, awaiting inspection (quarantine)             | No                                              | `returned_pending_qty`                                     |
| Inspected `restock`, unallocated                       | **Yes**, if the lot isn't customer-specific     | `returned_usable_qty`                                      |
| Inspected `damaged`, `scrap`, returned to manufacturer | **Never** (damaged bucket, not allocatable)     | `returned_not_usable_qty`                                  |
| Customer-specific / personalised units                 | Not for other orders (Owner/Admin approval, A8) | `returned_not_usable_qty` with a "customer-specific" badge |

Matching uses the same exact key as A8: product, variant, size, colour, design and `spec_hash`.

Use against demand at generation (step 3) and approval (§3.4):

- **Stock-first, make-to-stock and stock-only demand:** usable lot units are reserved automatically, FIFO by demand `priority_at` and oldest lot first. The reservation records `returned_stock_lot_id`.
- **Make-to-order demand:** never used automatically (A7). To prevent duplicate manufacturing, the matching quantity is **withheld from `to_plan_qty`** and the line is marked `returned_stock_decision = pending`. On the sheet the planner either **applies** the returned units (reservation with `applied_by`; the requirement's `to_produce` falls) or chooses **produce anyway** with a reason (e.g. the customer was promised new stock). The sheet can't be approved while a decision is pending.
- **Pending lots (in transit or awaiting inspection):** shown but never counted as usable, so demand is still planned. If `returned_pending_defers_planning` is on, matching demand is deferred up to `returned_pending_defer_hours` and then planned normally.
- **No double allocation:** each reservation locks the `stock_levels` row and then the lot row in the same transaction. `allocated_qty` can't exceed `restocked_qty`, and a requirement's `from_stock + to_produce = required` invariant means the same demand can't be covered twice.

**Visibility.**

- The **Owner/Admin portal** has a Returned stock page (every lot with source, reference, original order, quantities by state and allocations) and shows the lot badges on sheet lines.
- The **Manufacturer portal** shows, for the manufacturer's own batch items and sheet lines, matching lots by **lot number, RTO/return reference, quantities by state and status**. It never shows customer details.
- The **Warehouse/Dispatch portal** works the lots: receive into quarantine, inspect, restock.

### 3.8 End-to-end traceability

Each step links to the previous one by foreign keys, and `v_order_line_trace` (database design §3.16) shows the chain for any order line:

`orders/order_items` (Shopify order and line IDs) → `manufacturing_requirements` (immutable snapshot) → `production_sheet_line_requirements` (which sheet, which bucket) → `production_allocations` (source: sheet, auto reallocation, approved reallocation) → `production_batch_items` / `batch_manufacturer_assignments` → `production_stage_events` and `qc_inspections` → `goods_receipt_items` → `inventory_reservations` → `shipment_items` → `rto_items` / `return_items` → `production_impacts` → `returned_stock_lots` → `inspection_items` → **reuse**: `inventory_reservations.returned_stock_lot_id` → the new order line → its shipment.

From the other end, any returned-stock lot or batch item can be traced back to the original customer order line.

---

## 4. Production execution with stage-level quantities

### 4.1 Batch lifecycle

```mermaid
stateDiagram-v2
    [*] --> draft
    draft --> approved: sheet approval
    approved --> sent: assigned manufacturer notified
    sent --> in_production: first assign/complete event
    in_production --> partially_received: first goods receipt
    partially_received --> completed: every unit received or rejected
    in_production --> short_closed: remaining WIP released (reason required)
    partially_received --> short_closed: remaining WIP released
    draft --> cancelled
    approved --> cancelled
    sent --> on_hold
    in_production --> on_hold
    on_hold --> in_production
    completed --> [*]
    short_closed --> [*]
    cancelled --> [*]
```

### 4.2 Quantity flow through stages

Default stages: **Cutting → Printing / Sublimation → Stitching → Finishing → Quality inspection → Packing** (configurable per product category; stages can be optional; any stage can be marked a **quality gate**, and the default "Quality inspection" stage is one).

```mermaid
flowchart LR
    R["received<br/>(assigned / transferred in)"] --> PND["pending"]
    PND -->|complete| CMP["completed"]
    PND -->|reject| REJ["rejected (scrap)"]
    PND -->|rework| RWK["rework"]
    RWK -->|rework_complete| CMP
    RWK -->|rework_scrap| REJ
    CMP -->|transfer| NXT["next stage received"]
    CMP -->|"last stage: goods receipt"| STK["finished-goods stock"]
```

For every **batch item × stage**, the Owner/Admin portal shows required, received, completed, pending, rejected, rework, transferred, awaiting transfer and not yet received, plus the event history (who, when, quantity, remarks, photos, approvals). The Manufacturer portal shows the same matrix for the manufacturer's own batches.

**Example: a batch item of 100 T-shirts**

| Stage     | Required | Received | Completed | Pending here | Not yet received (pending at earlier stages) | Transferred on |
| --------- | -------- | -------- | --------- | ------------ | -------------------------------------------- | -------------- |
| Cutting   | 100      | 100      | 100       | 0            | 0                                            | 100            |
| Printing  | 100      | 100      | 80        | 20           | 0                                            | 80             |
| Stitching | 100      | 80       | 50        | 30           | 20                                           | 0              |
| Finishing | 100      | 0        | 0         | 0            | 100                                          | 0              |

This matches the stated scenario: printing 80 completed / 20 pending; stitching 50 completed, 30 pending at stitching and 20 still pending at printing. The Owner/Admin portal shows this matrix per batch item and an aggregated Kanban per batch (each card shows the stage with the earliest pending work and a progress bar per stage).

### 4.3 Quality-gate approval (owner decision A6)

```mermaid
sequenceDiagram
    participant M as Manufacturer portal
    participant E as ERP Production
    participant Q as QC Inspector or Owner/Admin
    participant N as Notifications

    M->>E: submit QC figures (inspected, passed, rejected, rework, photos, notes)
    E->>E: qc_inspections status submitted (no counters change)
    E-->>N: notify users holding production.qc.approve
    Q->>E: review submission, inspect units
    alt approve (may adjust figures, reason recorded)
        Q->>E: approve
        E->>E: post complete / reject / rework events (actor = approver)
        E->>E: status_transitions + audit_logs
        Q->>E: transfer passed units to next stage
    else return
        Q->>E: return with reason
        E-->>M: notification, manufacturer resubmits
    end
```

- Manufacturers may submit progress and completed, pending, rejected and rework quantities. On a **quality-gate stage** this is a submission only, and they can't approve it or move units on.
- Only staff holding `production.qc.approve` approve quality-gate submissions and transfer units out of a gate stage: the QC Inspector role, or Owner/Admin users granted the permission. The permission is staff-only and can't be granted to a manufacturer membership.
- If the approver changes the submitted figures, both versions and the reason are kept.
- Every submission, approval, return and quantity change is recorded: `qc_inspections` (submitted by/at, approved by/at, notes), `production_stage_events`, `status_transitions` and `audit_logs`.

### 4.4 Rules

- **Who can update:** manufacturer-portal users only for batches assigned to their manufacturer (non-gate stages directly; gate stages via submissions, §4.3); employees with `production.stages.update`. Every event records the actor, actor type, responsible manufacturer, `occurred_at` (floor time) and `created_at` (record time).
- **Partial updates:** any quantity up to the bucket limit; many events per day. Double submissions are ignored by `client_event_id`.
- **Transfers:** a transfer moves completed units to the next stage and is posted to both stages in one transaction. Out of a quality gate, only an approver can transfer. The last stage transfers **only** through a warehouse goods receipt.
- **Corrections:** mistakes are fixed with `correction` events that reference the original event. History is never edited. Manufacturers can correct their own events only until the units are transferred; later corrections need production manager rights.
- **Sellable units:** only units the warehouse receives from the last stage become stock. Rejected and rework units can't, because transfers are capped by completed quantity.
- **Delays:** a scheduled job compares stage and batch expected dates, sets `is_delayed`, and notifies the production manager. Pending QC submissions older than a tenant-set number of hours are flagged too. The data feeds manufacturer performance (on-time %, rejection %, rework %).

### 4.5 Goods receipt from production (Warehouse/Dispatch portal)

1. The warehouse counts the units received from the last stage. Accepted units become `production_receipt` (on hand +); units rejected at receipt go to quarantine with an inspection (`return_to_manufacturer` / `damaged`).
2. In the same transaction: the last stage's `transferred_qty` increases, active allocations of that batch item are fulfilled in FIFO order (`received_quantity`), and a reservation (`source = production_receipt`) is created for each linked order line. Requirement `quantity_received` increases.
3. Units beyond all active allocations (released WIP, replenishment) stay as available stock and immediately serve backorders.

---

## 5. Inventory policy

```mermaid
flowchart LR
    PO["Purchase receipt"] -->|"on_hand +"| OH[("on_hand")]
    PR["Production receipt"] -->|"on_hand +"| OH
    OH -->|reserve| RES[("reserved, part of on_hand")]
    RES -->|"dispatch: on_hand −, reserved −"| OUT["Shipped"]
    RES -->|"release: reserved −"| OH
    RTO["RTO / return / rejected receipt"] -->|"quarantine +"| QU[("quarantine")]
    QU -->|"inspection: restock"| OH
    QU -->|"inspection: damaged"| DM[("damaged")]
    QU -->|"inspection: scrap"| SC["written off"]
    ADJ["Approved adjustment"] --> OH
```

- `available = on_hand − reserved` is the only figure used for allocation.
- Every balance change locks the `stock_levels` row and writes an `inventory_movements` row with an idempotency key, in the same transaction.
- Reservations are released on cancellation, order edit reduction, manual unallocation, or reallocation to a higher-priority line (manager action, audited).
- Low-stock alert when `available < low_stock_threshold` after a decrement (debounced).
- Restocked and surplus units trigger **backlog allocation**: backorders and stock-first requirements of that variant, FIFO by `priority_at`. Returned and RTO units count only after inspection outcome `restock`, and are never used automatically for make-to-order requirements.

---

## 6. Picking, packing and dispatch (Warehouse/Dispatch portal; supports partial fulfilment)

```mermaid
flowchart LR
    RDY["Lines with active reservations"] --> PL["Pick list<br/>(per warehouse, batch of orders)"]
    PL --> PK["Picked (barcode scan optional)"]
    PK --> PA["Packed: shipment draft<br/>with shipment_items and weight"]
    PA --> BK["Book AWB + label (queued job)"]
    BK --> HO["Courier pickup = dispatch<br/>consume reservations, on_hand −"]
    HO --> TR["Tracking (§7)"]
```

- An order can ship in several shipments. Each shipment contains whatever subset of reserved quantity is packed; `order_items.quantity_shipped` and the order's `fulfillment_status` (`partially_shipped` / `shipped`) are derived from them.
- Warehouse staff work only in warehouses assigned to them (`user_warehouse_access`). The portal is built for tablets and barcode scanners: scan to pick, scan to pack, print the label, scan at courier handover.
- `requires_production = false` lines take this path directly after allocation and never enter the production workflow.

---

## 7. Shipping, tracking, NDR and RTO

```mermaid
stateDiagram-v2
    [*] --> draft
    draft --> packed
    packed --> booking: book AWB
    booking --> booked: AWB + label
    booking --> packed: failed, retry or review
    booked --> pickup_scheduled
    pickup_scheduled --> picked_up: dispatch
    booked --> cancelled
    pickup_scheduled --> cancelled
    picked_up --> in_transit
    in_transit --> out_for_delivery
    out_for_delivery --> delivered
    out_for_delivery --> ndr: failed attempt
    ndr --> out_for_delivery: reattempt
    ndr --> rto_initiated
    in_transit --> rto_initiated
    rto_initiated --> rto_in_transit
    rto_in_transit --> rto_delivered
    delivered --> [*]
    rto_delivered --> [*]
    cancelled --> [*]
```

### 7.1 RTO

```mermaid
sequenceDiagram
    participant C as Courier
    participant S as Shipping
    participant R as RTO module
    participant P as Payments (COD)
    participant W as Warehouse/Dispatch portal
    participant I as Inventory
    participant PP as Production Planning

    C->>S: RTO initiated (reason)
    S->>S: shipment.status = rto_initiated
    S-->>R: RtoInitiated event
    R->>R: create rto_record + rto_items (order lines, requirements)
    R-->>PP: production impacts for open quantity (§8.1)
    S-->>P: COD receivable becomes not_collected
    C->>S: RTO in transit, then delivered to origin
    S-->>R: rto_record status updated
    W->>R: receive parcel (scan AWB)
    R->>I: rto_receipt into quarantine (per rto_item)
    W->>I: inspection per rto_item
    I->>I: quarantine to on_hand, damaged or scrap
    R->>R: inspected, then closed
    I-->>I: restocked units become usable lot stock (§3.7), never make-to-order automatically
```

RTO reasons are normalised (customer_unavailable, customer_refused, incorrect_address, delivery_failure, other) and the raw carrier text is kept. The order's `fulfillment_status` becomes `rto`. The business can re-ship (a new forward shipment, which needs a new reservation) instead of restocking. RTO costs (forward + RTO freight) are recorded on the shipment and the RTO record. Analytics cover courier, pincode/state, product, payment mode and period. Effects on open production quantity are described in §8.1.

---

## 8. Returns and exchanges

```mermaid
stateDiagram-v2
    [*] --> requested
    requested --> approved
    requested --> rejected
    requested --> cancelled
    approved --> cancelled
    approved --> pickup_scheduled
    pickup_scheduled --> in_transit
    in_transit --> received
    received --> inspected
    inspected --> completed
    rejected --> [*]
    cancelled --> [*]
    completed --> [*]
```

- Full, partial (per line and quantity), exchange, damaged, wrong product, customer-requested.
- Returned quantity per line ≤ delivered quantity − already returned (checked under the order-line lock).
- Reverse pickup through a carrier that supports it (capability-driven), otherwise customer self-ship.
- Received goods go to quarantine. Inspection per return item (`inspection_items.return_item_id`) moves them to on-hand, damaged or scrap, so every returned unit can be traced to its inventory movement.
- Exchange: creates a linked exchange order (zero or adjusted price) that goes through §2 like any order.
- **Refund status is independent of return status.** The refund is created per `refund_timing` and follows §9.
- Each return item links to its order line and that line's production requirement (`return_items.manufacturing_requirement_id`). Production effects follow §8.1.

### 8.1 RTO and returns: impact on production

An RTO or return can arrive while other units of the same order are still waiting for production, in production, or reserved. This happens with partial shipments, stock-first lines shipped from stock while the rest is made, and multi-line orders. The ERP links the RTO/return to the original order lines and their requirements, and acts only on the **affected quantity**.

**Traceability kept for every order line:** Shopify order ID and name, order-line ID, product variant, SKU, size, colour, design and original required quantity (immutable snapshot on the requirement) → production sheet line(s) → manufacturer assignment (with history) → production batch and batch item → goods receipt → shipment → RTO/return → production impact → inspection → inventory movements. The Owner/Admin order-line page shows this chain (`v_order_line_trace`).

```mermaid
flowchart TD
    EV["RTO initiated, or return requested / approved"] --> LINK["Link to order lines (rto_items / return_items)<br/>and their production requirements"]
    LINK --> SCOPE["Affected quantity per line =<br/>open (not yet dispatched) quantity in scope"]
    SCOPE --> Z{"Affected quantity?"}
    Z -- "0 (line fully dispatched)" --> INFO["Impact: informational<br/>(shown on order, trace and reports)"]
    Z -- "> 0" --> SPLIT["Split by where the units are"]
    SPLIT --> U["Unplanned"]
    SPLIT --> S["Allocated, batch not yet sent"]
    SPLIT --> P["Allocated, batch sent / in production"]
    SPLIT --> R["Reserved finished stock / backorder"]
    U --> UH["Held automatically:<br/>excluded from sheets and approval"]
    S --> SR["Allocation released automatically;<br/>batch item planned qty reduced"]
    P --> PA["Action required: never auto-cancelled.<br/>Show affected qty, batch, manufacturer, stage"]
    R --> RK["Reservation kept / backorder paused<br/>until decision"]
    UH --> DEC{"Owner / planner decision"}
    SR --> DEC
    PA --> DEC
    RK --> DEC
    DEC -- "resume (e.g. re-ship, customer still wants it)" --> RES["Holds released, back to planning"]
    DEC -- "cancel affected open quantity" --> CAN["Order line reduced by that quantity<br/>(standard release order §3.5)"]
```

**Scope** (tenant settings, database design §4):

| Event                                                                 | Lines in scope                                                                         | Affected quantity per line                                                        |
| --------------------------------------------------------------------- | -------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------- |
| RTO initiated (`rto_impact_scope = order_open_quantity`, default)     | Lines on the RTO shipment (informational) + every line of the order with open quantity | Open quantity of each line (the customer refused or couldn't be reached)          |
| RTO initiated (`rto_lines`)                                           | Lines on the RTO shipment only                                                         | Open quantity of those lines                                                      |
| Return **requested**                                                  | Returned lines                                                                         | Flag only (visible on sheets and to the manufacturer); nothing held yet           |
| Return **approved** (`return_impact_scope = returned_lines`, default) | Returned lines                                                                         | Open quantity of the returned lines is held pending decision                      |
| Return **rejected / cancelled**                                       | —                                                                                      | Impact dismissed; holds released automatically                                    |
| Exchange approved                                                     | New exchange order lines                                                               | New demand (requirement with `origin_return_id`), flagged "exchange" on the sheet |

Shipped quantities are never changed, and only the affected quantity of each line is held or released. Partial RTOs and returns therefore never cancel a whole requirement. Example: a line of 5 with 2 shipped and 3 open is affected for at most 3.

**Handling by production state:**

| Where the affected units are                                                 | Automatic action                                                                                                                           | Shown to                                                       |
| ---------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------- |
| Not yet allocated (unplanned)                                                | `quantity_held` += affected; excluded from `to_plan_qty` and from approval                                                                 | Owner/Admin (sheet `held`, impact queue)                       |
| Allocated to a batch that is `draft` / `approved` (not yet sent)             | Allocation released and batch item `planned_qty` reduced (setting `impact_auto_release_unstarted`), recorded as `allocation_auto_released` | Owner/Admin                                                    |
| Allocated to a batch that is `sent` / `in_production` / `partially_received` | **None.** Impact allocation `pending_decision` with affected quantity, batch, manufacturer, stage snapshot and furthest stage              | Owner/Admin **and** the assigned manufacturer (own batch only) |
| Received, reserved, not dispatched                                           | Reservation kept until decision (units are new and sellable)                                                                               | Owner/Admin                                                    |
| Backorder                                                                    | Paused (not served by incoming stock) until decision                                                                                       | Owner/Admin                                                    |

**Decisions for in-production quantity** (permission `production.impacts.decide`; staff only):

| Decision             | Effect                                                                                                                                                                                                                                                                               |
| -------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `continue_for_order` | Keep the allocation (e.g. the order will be re-shipped or the customer still wants the item)                                                                                                                                                                                         |
| `continue_as_stock`  | Release the allocation; the units continue as unassigned batch capacity. Reassigned automatically only on an exact match for standard products (§3.6); personalised / customer-specific units need Owner/Admin approval before any reassignment, or are received as stock or stopped |
| `reduce_batch`       | Reduce the batch item by units not yet received at the first stage; the manufacturer is notified                                                                                                                                                                                     |
| `stop_production`    | Ask the manufacturer to stop the affected units. The manufacturer acknowledges and records stage outcomes; the remainder follows the batch short-close rules (§4.1). Partly made units are never deleted from history                                                                |

The stage shown for affected units is the batch item's stage matrix at detection and now. Units in a batch item are interchangeable, so the ERP shows how the batch item is spread across stages and the most advanced stage, not per-unit positions. An alert fires if an action-required impact has no decision within `impact_decision_alert_hours`.

**Manufacturer portal visibility** (own assigned batches only): impact number, type (RTO / Return / Exchange), RTO or return reference number, ERP order number, reason category (e.g. "customer refused", "size issue"), affected quantity, the batch item's stage, the brand's decision and its status, and an **Acknowledge** button with a note field. Never shown: customer name, phone, email, address, pincode, Shopify customer data, prices, refund or payment details, or other manufacturers' batches. Manufacturers can't make or change decisions.

**Receiving returned/RTO goods:** each RTO and each return has its own returned-stock lot per order line (§3.7), created as `expected` when the RTO starts or the return is approved. Units are received into **quarantine** (`rto_receipt` / `return_receipt`) against `rto_items` / `return_items`. Warehouse inspection per item decides restock / damaged / scrap. Only `restock` makes units sellable `on_hand`, and only sellable stock is used for future fulfilment: backorders, stock-first and make-to-stock demand, FIFO. Returned goods are **never** used automatically for make-to-order requirements; a planner may do it deliberately, which is audited.

**Audit trail:** each step writes `production_impact_actions`: detection, holds, automatic releases, display on a sheet, notifications, manufacturer acknowledgements, decisions, order-line reductions, allocation and batch changes, and resolution, each with actor and time. Together with `status_transitions`, `audit_logs`, `batch_manufacturer_assignments`, inspections and inventory movements, this links the original order, the RTO/return, the requirement, the sheet, the batch, the manufacturer, the inspection and the stock movements.

**Worked example** (stock-first, Shopify order #1001):

| Order line                              | Ordered | Shipped        | Open | Where the open units are                                                 |
| --------------------------------------- | ------- | -------------- | ---- | ------------------------------------------------------------------------ |
| A: Oversized Tee, Black, M, design D-12 | 3       | 1 (from stock) | 2    | Allocated to batch BAT-000045 (manufacturer M1), batch item at Stitching |
| B: Hoodie, Grey, L                      | 1       | 0              | 1    | Unplanned requirement                                                    |

The shipment with line A's single unit goes RTO (customer refused). Impacts are created for A (trigger 1, affected 2, in production) and B (affected 1, unplanned):

- B's 1 unit is **held**, so the next sheet shows Hoodie Grey L with `held_qty = 1` and an RTO badge, and it isn't planned.
- A's 2 units in BAT-000045 are flagged **action required**. The Owner/Admin portal shows "2 units, BAT-000045, M1, item at Stitching (50 received, 30 pending)". M1 sees RTO-000009 / ORD-000123, "customer refused", 2 units, decision pending, and can acknowledge.
- The planner decides: cancel the open quantity. B's held unit is cancelled. A's 2 units become `continue_as_stock` (plain tee, not personalised), so they continue as unassigned capacity and are reassigned automatically (exact match on product, variant, size, colour, design and specs) to the next matching order.
- The RTO'd unit becomes lot RSL-000045 (`expected`), comes back into quarantine, is inspected and restocked (`usable`). The next sheet shows it on the Tee Black M D-12 line. It is reserved automatically for the next stock-first demand; a make-to-order order for the same item shows `returned_mto_match_qty = 1` and waits for the planner to apply it or produce anyway, so a duplicate unit isn't made by default.

Partial example: a line of 5 is delivered and the customer returns 2. Open quantity is 0, so the impact is informational only, with no production change; the 2 units go through quarantine and inspection.

---

## 9. Payments and refunds

### 9.1 Payment terms used in reports

| Term                                        | Meaning                                            | Source                                            |
| ------------------------------------------- | -------------------------------------------------- | ------------------------------------------------- |
| Payment authorised                          | Customer's payment approved, funds held            | `payments.status = authorized`                    |
| Payment captured ("received from customer") | Gateway captured the payment                       | `status = captured`, `amount_captured`            |
| Settled ("received in bank")                | Gateway paid it out and the bank credit is matched | `settlement_status = settled` + bank credit       |
| Refund requested / approved                 | Internal decision only, **not** money movement     | `refunds.status`                                  |
| Refund initiated                            | Provider accepted the request                      | `initiated`                                       |
| Refund pending                              | Provider is processing                             | `pending`                                         |
| Refund successful                           | Provider confirmed completion                      | `succeeded` (the only state that reduces revenue) |
| Refund failed                               | Provider rejected / failed                         | `failed`                                          |

### 9.2 Refund flow (owner decision A2)

```mermaid
sequenceDiagram
    participant U as Support / Finance
    participant E as ERP Refunds
    participant Q as Queue worker
    participant SH as Shopify
    participant RZ as Razorpay

    U->>E: request refund (lines, amount, reason)
    E->>E: lock payment, check refundable amount
    E->>E: status requested, then approved (finance if above threshold)
    E->>E: route = policy(payment_arrangement), status queued, initiation_key
    E-->>Q: InitiateRefund job (after commit)
    Q->>SH: query order refunds for one already created
    alt already exists
        Q->>E: link provider refund id (no second call)
    else none
        Q->>SH: refundCreate with idempotent key = initiation_key
        SH-->>Q: refund id + transaction status
        Q->>E: status initiated or pending, shopify_status, refund_attempts row
    end
    SH-->>E: refunds/create webhook (matched by refund id)
    E->>E: status from Shopify, sync_state awaiting_gateway
    RZ-->>E: refund fetch / refund webhook / settlement recon row (pending V-R5)
    E->>E: gateway_status, sync_state in_sync or conflict
    E->>E: payment caches and order summary updated
```

- **One authoritative route per payment arrangement** (database design §6.4). For Shopify orders, including the pilot's Razorpay-app payments, refunds are initiated **through Shopify only**. Razorpay records are synchronised for confirmation and reconciliation.
- **Duplicate prevention:** the refundable amount is checked under a lock (captured − succeeded − pending); there's a unique `initiation_key`, sent to Shopify as the `refundCreate` `@idempotent` key (verified V-S4) or to Razorpay as `X-Refund-Idempotency` + `receipt` (verified V-R4); the provider is queried before every retry; provider refund IDs are unique.
- A timeout leaves the refund `queued` with an attempt recorded. The retry first queries the provider, and a refund whose status is unknown is never re-sent blindly. After N attempts it goes to the **Sync issues** queue for finance.
- **Status sync:** `status` follows the authoritative provider. `shopify_status` / `gateway_status` hold each provider's latest report, and `sync_state` shows whether they agree. A conflict (e.g. Shopify succeeded, Razorpay failed) raises `refund_status_conflict` for finance.
- Refunds made in the Shopify admin or the Razorpay dashboard are imported (`origin`) and matched, so they're counted once.
- COD refunds: a `manual_payout` (finance enters the UTR/UPI reference) or `store_credit`; `succeeded` only after the reference is recorded.
- Reconciliation: each succeeded refund is matched to the Shopify refund, the Razorpay refund (where applicable) and the settlement deduction. Mismatches, and refunds stuck in `initiated`/`pending` beyond N days, raise discrepancies (`refund_unconfirmed`, `refund_mismatch`).
- **Before production use:** the full flow (Shopify refund → Razorpay → settlement deduction) must pass an integration test in a Shopify development store with Razorpay test mode (V-R5, V-R6).

---

## 10. COD: delivery, collection, remittance and bank credit (owner decision A4)

```mermaid
flowchart TD
    O["COD order dispatched<br/>receivable: awaiting_delivery"] --> D{"Delivered?"}
    D -- "no: RTO / cancelled / lost" --> NC["not_collected<br/>(no revenue, no receivable)"]
    D -- "yes" --> DEL["delivered<br/>(not evidence of collection)"]
    DEL --> CE{"Collection evidence?"}
    CE -- "courier API / report (if offered, V-B2)" --> COL["collected"]
    CE -- "matched remittance line for the AWB" --> COL
    CE -- "none: finance confirms with evidence (audited)" --> COL
    CE -- "none after N days" --> UNC["cod_collection_unconfirmed discrepancy"]
    COL --> REM["Courier remittance<br/>(statement / MIS import or API, V-B3)"]
    REM --> MATCH["Match lines by AWB<br/>gross, deductions, net"]
    MATCH -->|"full"| RMT["remitted"]
    MATCH -->|"short / unexplained deduction"| SP["short_paid → discrepancy"]
    RMT --> BANK["Bank statement import (CSV mapping)<br/>match by UTR, then amount + date"]
    BANK --> CR["credited<br/>(money in business account)"]
    COL -->|"no remittance after N days"| OD["cod_remittance_overdue discrepancy"]
```

Four amounts per COD shipment (`cod_receivables`): **expected → collected → remitted (+ deductions) → credited**, plus the separate `delivered` state. Delivery never counts as collection. Whether Blue Dart reports collection or remittance through an API or report is **pending (V-B2, V-B3)**. Until then, collection comes from remittance statements or manual confirmation, and every manual step is audited in `reconciliation_actions` with the user, time, reason and evidence.

**Dashboard figures** (all from records, filterable by date, courier and channel):

| Figure                                    | Definition                                                                              |
| ----------------------------------------- | --------------------------------------------------------------------------------------- |
| COD expected                              | Σ expected on COD shipments dispatched in range                                         |
| Delivered COD                             | Σ expected on delivered COD shipments                                                   |
| Delivered, collection unconfirmed         | Σ expected where status = `delivered`                                                   |
| Courier collected                         | Σ `collected_amount`                                                                    |
| Pending collection                        | Σ `pending_collection_amount` (in transit, out for delivery, delivered but unconfirmed) |
| Merchant remittance (remitted by courier) | Σ `remitted_amount`                                                                     |
| Pending courier remittance                | Σ `pending_remittance_amount`                                                           |
| Credited to bank                          | Σ `credited_amount`                                                                     |
| Deductions / short payments               | Σ `deduction_amount` + open short-remittance discrepancies                              |

**Worked example (₹2,000 COD order):**

| Moment                                                          | Status            | Expected | Collected | Remitted | Credited | Pending remittance                          |
| --------------------------------------------------------------- | ----------------- | -------- | --------- | -------- | -------- | ------------------------------------------- |
| Dispatched                                                      | awaiting_delivery | 2,000    | 0         | 0        | 0        | 0 (pending collection 2,000)                |
| Delivered                                                       | delivered         | 2,000    | 0         | 0        | 0        | 0 (delivered, collection unconfirmed 2,000) |
| Collection confirmed (courier report, or finance with evidence) | collected         | 2,000    | 2,000     | 0        | 0        | **2,000**                                   |
| Remittance statement: ₹2,000 gross, ₹45 COD fee deducted        | remitted          | 2,000    | 2,000     | 1,955    | 0        | 0 (deduction 45)                            |
| Bank credit with matching UTR                                   | credited          | 2,000    | 2,000     | 1,955    | 1,955    | 0                                           |

Once collection is confirmed, the dashboard shows Delivered COD ₹2,000, Courier collected ₹2,000, Merchant remittance ₹0 and Pending courier remittance ₹2,000, which is the requested view. Before confirmation it shows ₹2,000 as "delivered, collection unconfirmed" rather than collected. If the remittance statement arrives first, matching its line for this AWB confirms the collection and the remittance together. Courier-held COD is **never** reported as money received in the bank.

Prepaid settlement follows the same final step: a Razorpay `settlement.processed` means only that the transfer was initiated (V-R3). The settlement becomes credited when a matching bank credit is imported.

### 10.1 Bank statement import (owner decision A5)

```mermaid
flowchart LR
    UP["Upload CSV<br/>(Finance, Owner/Admin portal)"] --> FMT["Apply saved format<br/>(column mapping, date and amount rules)"]
    FMT --> PRE["Preview: credits, debits skipped,<br/>duplicates, possible duplicates, errors"]
    PRE --> OK{"Confirm?"}
    OK -- "no" --> X["Discard (logged)"]
    OK -- "yes" --> IMP["Insert bank_credits<br/>(file hash + row fingerprint dedupe)"]
    IMP --> AUTO["Auto-match: UTR, then amount + date window"]
    AUTO --> REV["Unmatched / possible duplicates<br/>to finance review queue"]
    REV --> MAN["Manual match, ignore or resolve<br/>(audited, reversible)"]
```

- Column mapping is configured once per bank format (with a live preview) and versioned. New formats are added as parsers later, without schema changes.
- The same file can't be imported twice. Rows repeated in overlapping statements are skipped as duplicates. Near-duplicates are held for review, never silently dropped or merged.
- Every import, rollback, manual entry, match, unmatch and duplicate decision writes `reconciliation_actions`, which is append-only.

---

## 11. Dashboard metric definitions

All figures come from database queries (live for today, `daily_metrics` for history) in the tenant's timezone.

| Metric                                           | Definition                                                                                                                                                             |
| ------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Total orders                                     | Non-test orders placed in range (cancelled shown separately)                                                                                                           |
| Pending orders                                   | `status in (pending_confirmation, on_hold)`                                                                                                                            |
| Orders in production                             | `production_status in (planned, in_production, partially_received)`                                                                                                    |
| Ready for dispatch                               | `fulfillment_status in (ready_to_pick, picking, packed)`                                                                                                               |
| Shipped / Delivered / RTO / Returned / Cancelled | By the respective derived statuses                                                                                                                                     |
| Total sales                                      | Σ `orders.total` of non-cancelled orders                                                                                                                               |
| Payments captured                                | Σ `amount_captured` (prepaid)                                                                                                                                          |
| Revenue received (in bank)                       | Σ bank-credited gateway settlements + Σ `cod_receivables.credited_amount`                                                                                              |
| Pending payments                                 | Captured but unsettled or settled-not-credited + COD pending collection (including delivered but unconfirmed) + COD pending remittance + COD remitted but not credited |
| Refunds                                          | Σ **succeeded** refunds (pending/initiated shown separately)                                                                                                           |
| Manufacturing expenses                           | Σ batch `actual_cost` (else `estimated_cost`) for batches completed in range                                                                                           |
| Shipping expenses                                | Σ `shipments.total_charge` (forward + reverse + RTO)                                                                                                                   |
| Net revenue                                      | Total sales − succeeded refunds − gateway fees − courier deductions − shipping expenses − manufacturing expenses − other expenses                                      |
| RTO %                                            | RTO shipments ÷ forward shipments reaching a terminal state in range                                                                                                   |
| Return %                                         | Returned units ÷ delivered units in range                                                                                                                              |
