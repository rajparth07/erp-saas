# Database Design

> Status: **Revision 2 approved by the owner on 2026-12-10.** Engine: MySQL 8.4 LTS, InnoDB, `utf8mb4_0900_ai_ci`.
> Related: [system-architecture.md](system-architecture.md) · [workflows.md](workflows.md) · [integration-design.md](integration-design.md)
>
> Revision 2 changes: returned-stock lots for every RTO and return (§3.10) with sheet checks; RTO/return impact on production with order-line traceability (§2.10, §3.7, §3.12, §3.16); stage-level quantities per batch item with QC-gate approvals (§3.8), integration-scoped webhook idempotency using verified provider identifiers (§3.3, §6.2), `requires_production` and fulfilment strategies (§3.4, §3.6), the production requirement lifecycle with backlog carry-over (§3.7), refunds with a single initiation route and provider status sync (§3.13), separate COD delivered / collected / remitted / credited states with manual reconciliation (§3.14), bank statement import with configurable CSV mapping and duplicate detection (§3.14), portal access and warehouse scoping (§3.1), and a full constraint/FK review (§6–§8). Owner decisions A1–A6 of 2026-12-10 are incorporated; items still awaiting provider verification are marked **pending** and listed in [integration-design.md](integration-design.md) §11. See [CHANGELOG.md](../CHANGELOG.md).

---

## 1. Conventions

### 1.1 Standard columns

Tables marked **[T]** are tenant-owned and implicitly have:

```
id           BIGINT UNSIGNED  PK AUTO_INCREMENT
tenant_id    BIGINT UNSIGNED  NOT NULL  FK → tenants.id  ON DELETE RESTRICT ON UPDATE RESTRICT
created_at   DATETIME(3)      NOT NULL  (UTC)
updated_at   DATETIME(3)      NOT NULL  (UTC)
UNIQUE KEY   uq_tenant_id (tenant_id, id)       -- target of every composite FK
INDEX        every secondary index starts with tenant_id
```

**[G]** = global/platform table (no `tenant_id`). **[SD]** = soft deletes (`deleted_at`). **[AO]** = append-only: no `updated_at`; the application never updates or deletes rows (corrections are new rows).

### 1.2 Rules

| Rule                 | Detail                                                                                                                                                                                                                                                                            |
| -------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Tenant identifier    | Every business-owned row carries `tenant_id` → `tenants.id`. It is the only identifier for a business in the schema and the code (never `business_id`, `company_id` or similar). "Business" is the user-facing word for a tenant (system architecture §5.1).                      |
| Tenant-aware FKs     | Inside the tenant scope every reference is a **composite FK** `(tenant_id, x_id) → x (tenant_id, id)`. In §3, `→ orders` on a [T] table means a composite FK. MySQL then rejects any row that points at another tenant's record.                                                  |
| FK actions           | `ON DELETE RESTRICT ON UPDATE RESTRICT` everywhere (IDs are immutable; business records are never hard-deleted). **No `SET NULL` on composite FKs**: it would null `tenant_id` too. `CASCADE` is used only on framework pivot tables (permission pivots, `role_has_permissions`). |
| Money                | `DECIMAL(15,2)` + `currency CHAR(3)`; rates `DECIMAL(7,4)`. Never `FLOAT`.                                                                                                                                                                                                        |
| Quantities           | Finished goods and production: `INT UNSIGNED` (counters) / `INT` (signed generated differences guarded by CHECKs). Stock ledger: `DECIMAL(15,3)` so the same ledger serves fabric (metres, kg) and garments.                                                                      |
| Time                 | `DATETIME(3)` UTC. Business dates (`sheet_date`, `metric_date`) are `DATE` in the tenant's timezone.                                                                                                                                                                              |
| Enums                | `VARCHAR(32)` backed by PHP string enums (not MySQL `ENUM`). Allowed transitions live in state machines (§5).                                                                                                                                                                     |
| Independent statuses | Order, production, inventory, shipment, payment, settlement, COD, return and refund statuses are separate columns owned by separate modules. Summary columns on `orders` are **derived** caches, recomputed from their source tables.                                             |
| Caches               | Every cached counter (e.g. `order_items.quantity_shipped`) has a documented source and is verified by the nightly integrity job (§7).                                                                                                                                             |
| External IDs         | `VARCHAR(128)`; always unique within tenant + integration/channel, never globally.                                                                                                                                                                                                |
| Deletion             | Transactional records are cancelled/voided/reversed, never deleted. Master data is soft-deleted.                                                                                                                                                                                  |
| JSON                 | Only for schemaless data (raw payloads, specs, settings). Never for data that is filtered or joined on.                                                                                                                                                                           |
| Locking              | Optimistic `lock_version` on orders, batches, returns, refunds. Pessimistic `SELECT … FOR UPDATE` for stock levels, requirements, production item stages, refundable amounts and tenant sequences, always in ascending primary-key order to avoid deadlocks.                      |

### 1.3 Human-readable numbers

Per-tenant sequences from `tenant_sequences` (row-locked): `ORD-000123`, `REQ-000456`, `PS-2026-12-09-01`, `BAT-000045`, `PO-000012`, `GRN-000030`, `PCK-000077`, `SHP-000210`, `RTO-000009`, `RET-000008`, `RFD-000015`, `CODR-000020`, `RSL-000045`. Every new business gets one row per counter when it is created; numbers grow past the padding (`ORD-1000000`) rather than wrapping, and are drawn inside the transaction that saves the record, so a rollback doesn't use up a number. Production sheet numbers (`PS-…`) are date-based and generated by the production planning module. Shopify's `#1001` is kept as `external_order_name`.

---

## 2. Entity-Relationship Diagrams

The diagrams show keys and relationships, not every column. Full definitions are in §3. Every entity and relationship below exists in §3 with the same name. All diagrams were render-checked with Mermaid 11 (see §9).

### 2.1 Tenancy, identity and SaaS billing

```mermaid
erDiagram
    tenants ||--o{ tenant_user : "has members"
    users ||--o{ tenant_user : "is member"
    manufacturers |o--o{ tenant_user : "portal users"
    tenants ||--o{ invitations : sends
    tenant_user ||--o{ user_warehouse_access : "scoped to"
    warehouses ||--o{ user_warehouse_access : "staffed by"
    tenants ||--o{ tenant_sequences : numbers
    tenants ||--o{ subscriptions : "subscribes (history)"
    plans ||--o{ plan_prices : "priced as"
    plans ||--o{ plan_features : "limits"
    plan_prices ||--o{ subscriptions : "billed as"
    subscriptions ||--o{ subscription_invoices : invoices
    subscription_invoices ||--o{ subscription_payments : "paid by"
    tenants ||--o{ usage_counters : meters
    tenants ||--o{ tenant_feature_overrides : "limit overrides"
    tenants ||--o{ audit_logs : "audited in"
    tenants ||--o{ status_transitions : "history in"

    tenants {
        bigint id PK
        char ulid UK
        varchar slug UK
        varchar status
    }
    users {
        bigint id PK
        varchar email UK
    }
    tenant_user {
        bigint id PK
        bigint tenant_id FK
        bigint user_id FK
        bigint manufacturer_id FK
        json portal_access
    }
    subscriptions {
        bigint id PK
        bigint tenant_id FK
        bigint plan_price_id FK
        varchar status
    }
    platform_admins {
        bigint id PK
        varchar email UK
    }
```

### 2.2 Integrations and webhooks

```mermaid
erDiagram
    integration_providers ||--o{ integrations : "provider of"
    tenants ||--o{ integrations : connects
    integrations ||--|| integration_credentials : "secrets"
    integrations ||--o{ webhook_events : receives
    integrations ||--o{ sync_cursors : tracks
    integrations ||--o{ external_references : maps
    integrations ||--o{ api_call_logs : logs
    integrations |o--o| sales_channels : "commerce channel"

    webhook_events {
        bigint id PK
        bigint tenant_id FK
        bigint integration_id FK
        varchar provider
        varchar dedupe_key
        varchar provider_event_id
        varchar status
    }
    webhook_rejections {
        bigint id PK
        varchar provider
        varchar reason
    }
    platform_webhook_events {
        bigint id PK
        varchar provider
        varchar dedupe_key
    }
```

`webhook_events` is unique on `(tenant_id, integration_id, provider, dedupe_key)`; the dedupe key per provider is the one the provider documents for duplicate detection (§6.2). Requests that fail signature checks go to `webhook_rejections`, which has no uniqueness and no tenant link (see §6.2). SaaS billing webhooks use `platform_webhook_events`.

### 2.3 Catalog, customers and orders

```mermaid
erDiagram
    product_categories ||--o{ products : groups
    production_workflows |o--o{ product_categories : "default for"
    production_workflows |o--o{ products : "override for"
    designs |o--o{ products : "printed with"
    products ||--|{ product_variants : has
    product_variants |o--o| stock_items : "stocked as"
    materials |o--o| stock_items : "stocked as"
    materials ||--o{ bom_lines : "used in"
    product_variants |o--o{ bom_lines : "consumes"

    customers ||--o{ customer_addresses : has
    sales_channels ||--o{ orders : "source of"
    customers |o--o{ orders : places
    orders ||--|{ order_items : contains
    orders ||--o{ order_addresses : "ship / bill to"
    orders ||--o{ order_discounts : applies
    orders ||--o{ order_tax_lines : taxed
    order_items |o--o{ order_tax_lines : "line tax"
    product_variants |o--o{ order_items : "ordered as"

    products {
        bigint id PK
        bool requires_production
        varchar fulfillment_strategy
    }
    product_variants {
        bigint id PK
        bigint product_id FK
        bool requires_production_override
        varchar fulfillment_strategy_override
    }
    orders {
        bigint id PK
        bigint sales_channel_id FK
        varchar external_order_id
        varchar status
    }
    order_items {
        bigint id PK
        bigint order_id FK
        bigint product_variant_id FK
        bool requires_production
        varchar fulfillment_strategy
        int net_quantity
    }
```

### 2.4 Production planning (requirements, sheets, allocations)

```mermaid
erDiagram
    order_items |o--o| manufacturing_requirements : "demand for"
    product_variants ||--o{ manufacturing_requirements : "variant needed"
    production_sheets ||--|{ production_sheet_lines : groups
    production_sheet_lines ||--o{ production_sheet_line_requirements : "built from"
    manufacturing_requirements ||--o{ production_sheet_line_requirements : "appears on"
    manufacturing_requirements ||--o{ production_allocations : "planned via"
    production_batch_items ||--o{ production_allocations : "allocates units"
    production_sheets |o--o{ production_allocations : "approved on"
    production_sheets |o--o{ production_batches : "created from"
    production_batch_items ||--o{ production_reallocation_requests : "released units"
    manufacturing_requirements |o--o{ production_reallocation_requests : "proposed target"

    manufacturing_requirements {
        bigint id PK
        bigint order_item_id FK
        varchar source
        int quantity_required
        int quantity_to_produce
        int quantity_allocated
        int quantity_received
        varchar status
    }
    production_sheet_line_requirements {
        bigint id PK
        bigint production_sheet_line_id FK
        bigint manufacturing_requirement_id FK
        varchar bucket
        int quantity
    }
    production_allocations {
        bigint id PK
        bigint production_batch_item_id FK
        bigint manufacturing_requirement_id FK
        int quantity
        int received_quantity
        int released_quantity
    }
```

### 2.5 Production execution (stage-level quantities)

```mermaid
erDiagram
    manufacturers ||--o{ production_batches : produces
    production_workflows ||--|{ production_workflow_stages : defines
    production_workflows ||--o{ production_batches : "followed by"
    production_batches ||--|{ production_batch_items : contains
    production_batches ||--|{ production_batch_stages : "stage plan"
    production_workflow_stages ||--o{ production_batch_stages : "snapshot of"
    production_batch_items ||--|{ production_item_stages : "progress per stage"
    production_batch_stages ||--|{ production_item_stages : "progress per item"
    production_item_stages ||--o{ production_stage_events : "history"
    production_item_stages ||--o{ qc_inspections : "inspected at"
    qc_inspections ||--o{ qc_inspection_defects : records
    qc_inspections |o--o{ production_stage_events : "justifies"
    production_batches ||--o{ goods_receipts : "output received by"
    production_batch_items ||--o{ goods_receipt_items : "received as"

    production_item_stages {
        bigint id PK
        bigint production_batch_item_id FK
        bigint production_batch_stage_id FK
        int required_qty
        int received_qty
        int completed_qty
        int rejected_qty
        int rework_qty
        int transferred_qty
        int pending_qty "generated"
    }
    production_stage_events {
        bigint id PK
        bigint production_item_stage_id FK
        varchar event_type
        int quantity
        bigint actor_user_id FK
        varchar client_event_id UK
    }
```

### 2.6 Inventory, warehouse and procurement

```mermaid
erDiagram
    warehouses ||--o{ stock_levels : holds
    stock_items ||--o{ stock_levels : "balance per warehouse"
    stock_items ||--o{ inventory_movements : ledger
    warehouses ||--o{ inventory_movements : at
    stock_items ||--o{ inventory_reservations : reserved
    stock_items ||--o{ returned_stock_lots : "returned lots"
    returned_stock_lots |o--o{ inventory_reservations : "reused by"
    rto_records |o--o{ returned_stock_lots : "lot per item"
    returns |o--o{ returned_stock_lots : "lot per item"
    order_items ||--o{ returned_stock_lots : "originally shipped for"
    order_items ||--o{ inventory_reservations : "reserved for"
    stock_items ||--o{ replenishment_rules : "min / target"
    warehouses ||--o{ pick_lists : "picked in"
    pick_lists ||--|{ pick_list_items : lines
    inventory_reservations ||--o{ pick_list_items : "picked from"
    vendors ||--o{ purchase_orders : supplies
    purchase_orders ||--|{ purchase_order_items : lines
    purchase_orders |o--o{ goods_receipts : "received by"
    goods_receipts ||--|{ goods_receipt_items : lines
    stock_adjustments ||--|{ stock_adjustment_items : lines
    inspections ||--|{ inspection_items : outcomes

    stock_levels {
        bigint id PK
        bigint stock_item_id FK
        bigint warehouse_id FK
        decimal on_hand
        decimal reserved
        decimal available "generated"
        decimal quarantine
        decimal damaged
    }
    inventory_movements {
        bigint id PK
        varchar movement_type
        varchar bucket
        decimal quantity
        varchar idempotency_key UK
    }
    inventory_reservations {
        bigint id PK
        bigint order_item_id FK
        decimal quantity
        decimal consumed_quantity
        decimal released_quantity
    }
```

### 2.7 Shipping, RTO and returns

```mermaid
erDiagram
    orders ||--o{ shipments : "shipped by"
    returns |o--o{ shipments : "reverse pickup"
    shipments ||--|{ shipment_items : contains
    order_items ||--o{ shipment_items : "shipped as"
    shipments ||--o{ shipment_tracking_events : timeline
    shipments ||--o{ ndr_events : "failed attempts"
    shipments |o--o| rto_records : "returned to origin"
    rto_records |o--o| inspections : "inspected by"
    orders ||--o{ returns : "returned via"
    returns ||--|{ return_items : contains
    order_items ||--o{ return_items : "returned as"
    returns |o--o| inspections : "inspected by"
    inspection_items }o--o| return_items : "outcome of"
    inspection_items }o--o| shipment_items : "outcome of (RTO)"
    rto_records ||--|{ rto_items : contains
    rto_items }o--o| inspection_items : "inspected as"
    returns |o--o| orders : "exchange order"
    pickup_requests |o--o{ shipments : "picks up"

    shipments {
        bigint id PK
        bigint order_id FK
        varchar direction
        varchar awb_number
        varchar status
    }
    rto_records {
        bigint id PK
        bigint shipment_id FK
        varchar reason_code
        varchar status
    }
    returns {
        bigint id PK
        bigint order_id FK
        varchar status
        varchar refund_status
    }
```

### 2.8 Payments, refunds, settlement, COD and bank credits

```mermaid
erDiagram
    orders ||--o{ payments : "paid by"
    payments ||--o{ payment_transactions : "provider transactions"
    orders ||--o{ refunds : refunded
    payments |o--o{ refunds : "refunded from"
    returns |o--o{ refunds : "refund for"
    refunds ||--o{ refund_items : lines
    order_items ||--o{ refund_items : "refunded line"
    refunds ||--o{ refund_attempts : "provider calls"
    gateway_settlements ||--|{ gateway_settlement_items : contains
    payments |o--o{ gateway_settlement_items : "settled in"
    refunds |o--o{ gateway_settlement_items : "deducted in"
    shipments |o--o| cod_receivables : "COD owed"
    payments ||--o| cod_receivables : "COD payment"
    cod_remittances ||--|{ cod_remittance_lines : contains
    cod_receivables |o--o{ cod_remittance_lines : "remitted by"
    bank_accounts ||--o{ bank_credits : receives
    bank_credits ||--o{ bank_credit_allocations : "explains"
    gateway_settlements |o--o{ bank_credit_allocations : "credited as"
    cod_remittances |o--o{ bank_credit_allocations : "credited as"
    reconciliation_runs ||--o{ reconciliation_discrepancies : finds
    bank_statement_formats ||--o{ bank_statement_imports : "parses"
    bank_accounts ||--o{ bank_statement_imports : "statements"
    bank_statement_imports ||--o{ bank_credits : "rows"
    reconciliation_actions |o--o{ reconciliation_discrepancies : "resolves"
    reconciliation_actions |o--o{ cod_receivables : "evidence for"

    payments {
        bigint id PK
        bigint order_id FK
        varchar payment_arrangement
        varchar status
        varchar settlement_status
    }
    refunds {
        bigint id PK
        bigint order_id FK
        varchar initiation_route
        varchar status
        decimal amount
    }
    cod_receivables {
        bigint id PK
        bigint shipment_id FK
        decimal expected_amount
        datetime delivered_at
        decimal collected_amount
        decimal remitted_amount
        decimal credited_amount
        varchar status
    }
    bank_credits {
        bigint id PK
        bigint bank_account_id FK
        varchar utr
        decimal amount
        char fingerprint UK
    }
```

### 2.9 Manufacturers and vendors

```mermaid
erDiagram
    manufacturers ||--o{ manufacturer_capabilities : "can make"
    manufacturers ||--o{ manufacturer_rates : "charges"
    manufacturers ||--o{ manufacturer_payments : "paid"
    manufacturer_payments ||--|{ manufacturer_payment_allocations : splits
    production_batches ||--o{ manufacturer_payment_allocations : "paid for"
    product_categories |o--o{ manufacturer_rates : "rate for"
    vendors |o--o{ materials : "default supplier"

    manufacturers {
        bigint id PK
        varchar code
        int daily_capacity_units
    }
    manufacturer_rates {
        bigint id PK
        bigint manufacturer_id FK
        decimal rate
        date effective_from
    }
```

### 2.10 RTO / return impact on production (traceability)

```mermaid
erDiagram
    order_items ||--o| manufacturing_requirements : "demand for"
    manufacturing_requirements ||--o{ production_sheet_line_requirements : "appears on"
    production_sheet_lines ||--o{ production_sheet_line_requirements : "built from"
    manufacturing_requirements ||--o{ production_allocations : "planned via"
    production_sheet_lines |o--o{ production_allocations : "approved from"
    production_batch_items ||--o{ production_allocations : "allocates units"
    production_batches ||--o{ batch_manufacturer_assignments : "assigned to"
    manufacturers ||--o{ batch_manufacturer_assignments : "assignment history"
    rto_records ||--|{ rto_items : contains
    order_items ||--o{ rto_items : "came back as"
    returns ||--|{ return_items : contains
    order_items ||--o{ return_items : "returned as"
    rto_records |o--o{ production_impacts : "raises"
    returns |o--o{ production_impacts : "raises"
    order_items ||--o{ production_impacts : "affected line"
    manufacturing_requirements |o--o{ production_impacts : "affected requirement"
    production_impacts ||--o{ production_impact_allocations : "per batch allocation"
    production_allocations ||--o{ production_impact_allocations : "affected allocation"
    production_impacts ||--o{ production_impact_actions : "audit trail"
    production_impacts |o--o{ production_sheet_line_requirements : "flagged on"
    rto_items |o--o{ inspection_items : "inspected as"
    return_items |o--o{ inspection_items : "inspected as"
    inspection_items ||--o{ inventory_movements : "posts"

    manufacturing_requirements {
        bigint id PK
        bigint order_item_id FK
        varchar external_order_id
        varchar external_line_item_id
        int original_quantity_required
        int quantity_held
    }
    production_impacts {
        bigint id PK
        varchar source_type
        bigint order_item_id FK
        int affected_quantity
        int qty_in_production
        varchar impact_level
        varchar status
    }
    production_impact_allocations {
        bigint id PK
        bigint production_batch_id FK
        bigint manufacturer_id FK
        int affected_quantity
        varchar action_status
    }
```

---

## 3. Table Definitions

Notation: `column  TYPE  constraints  -- comment`. `→ table` is an FK (composite with `tenant_id` on [T] tables). `UQ(...)` unique key, `IX(...)` index, `CK` check constraint, `GEN` generated column (`STORED`).

### 3.1 Platform, tenancy and identity

```
tenants [G][SD]
  ulid                CHAR(26)       UQ
  name                VARCHAR(160)
  slug                VARCHAR(64)    UQ                  -- /app/{slug}
  legal_name, gstin   VARCHAR        NULL
  country_code        CHAR(2)        DEFAULT 'IN'
  currency            CHAR(3)        DEFAULT 'INR'
  timezone            VARCHAR(64)    DEFAULT 'Asia/Kolkata'
  status              VARCHAR(32)    -- trialing|active|past_due|suspended|cancelled; IX(status)
  settings            JSON           -- validated TenantSettings DTO (§4)
  onboarded_at, suspended_at DATETIME(3) NULL
  -- slug: lowercase letters, digits and hyphens, 3–64 chars, not a reserved word (app, portal,
  -- warehouse, platform, api, admin, login, …); never reused, including after soft delete.
  -- Members use the app while trialing, active or past_due; suspended/cancelled block access and jobs.

users [G]
  name, email UQ, password (argon2id), email_verified_at, two_factor_secret (encrypted),
  two_factor_recovery_codes (encrypted), two_factor_confirmed_at, status, last_login_at, locale
  -- status VARCHAR(16) DEFAULT 'active' (IX): active|disabled; a disabled account is signed out on its next request.
  -- last_login_at DATETIME(3) NULL (set on web sign-in); locale VARCHAR(10) DEFAULT 'en'. Added in milestone 2.3.
  -- plus starter-kit `passkeys` table (user_id FK, credential data)

tenant_user [T]
  user_id             → users (simple FK, users is global)
  status              VARCHAR(16)    -- invited|active|suspended
  manufacturer_id     → manufacturers NULL               -- set only for manufacturer-portal users; added in milestone 3.6 with manufacturers
  portal_access       JSON           -- subset of ["app","manufacturer","warehouse"]; manufacturer memberships: ["manufacturer"] only
  joined_at           DATETIME(3)    NULL
  UQ(tenant_id, user_id), IX(tenant_id, status)
  -- only `active` memberships can open a business; `invited` and `suspended` get 404

user_warehouse_access [T]          -- Warehouse/Dispatch portal scoping; added in milestone 3.8 with warehouses
  tenant_user_id → tenant_user, warehouse_id → warehouses, UQ(tenant_id, tenant_user_id, warehouse_id)

invitations [T]
  email, role_name, portal_access JSON, manufacturer_id → manufacturers NULL, token_hash CHAR(64) UQ, invited_by → users,
  expires_at, accepted_at NULL, accepted_by → users NULL, revoked_at NULL, IX(tenant_id, email)
  -- token_hash is the SHA-256 of the emailed token; the token itself is never stored. Links are also
  -- signed (temporarySignedRoute) and expire after 7 days. A new invitation revokes older pending ones
  -- for the same email. manufacturer_id is added in milestone 3.6 with manufacturers.

permissions [G]
  name VARCHAR(100), guard_name VARCHAR(32), UQ(name, guard_name)
  -- the code-defined catalogue (Identity\Support\PermissionCatalogue), synced by the seeding action

roles [T]
  name VARCHAR(100), guard_name VARCHAR(32), UQ(tenant_id, name, guard_name), UQ(tenant_id, id)
  -- tenant_id is required (no global roles); 10 default roles are seeded for every business

model_has_roles [T]                 -- no id column
  role_id, model_type, model_id; PK(tenant_id, role_id, model_id, model_type)
  FK tenant_id → tenants RESTRICT; FK (tenant_id, role_id) → roles(tenant_id, id) ON DELETE CASCADE

model_has_permissions [T]           -- no id column; unused by the default roles (permissions go through roles)
  permission_id, model_type, model_id; PK(tenant_id, permission_id, model_id, model_type)
  FK tenant_id → tenants RESTRICT; FK permission_id → permissions ON DELETE CASCADE

role_has_permissions               -- no tenant_id: reached only through roles, which carry it
  permission_id → permissions CASCADE, role_id → roles CASCADE, PK(permission_id, role_id)

  -- spatie/laravel-permission 8, teams mode, team_foreign_key = tenant_id, team resolved from TenantContext.
  -- Documented exceptions to the RESTRICT rule (named in SchemaConventionsTest): deleting a role or a
  -- permission removes its assignment rows, as the package expects. Business rows are never cascaded.

platform_admins [G]
  name, email UQ, password, two_factor_secret TEXT (encrypted), two_factor_recovery_codes TEXT (encrypted),
  two_factor_confirmed_at, status VARCHAR(16) DEFAULT 'active', last_login_at, remember_token, created_at/updated_at (ms)
  -- created only with `php artisan platform:create-admin`; 2FA is set up at creation, so it is always present

tenant_sequences [T]
  sequence_key VARCHAR(32), prefix VARCHAR(16), next_value BIGINT UNSIGNED, padding TINYINT UNSIGNED
  UQ(tenant_id, sequence_key)

audit_logs [AO]           -- implemented in 2.4
  tenant_id → tenants NULL (RESTRICT; NULL = platform event), actor_type VARCHAR(16) (user|platform_admin|system),
  actor_id NULL, event VARCHAR(96), auditable_type VARCHAR(96) NULL, auditable_id NULL,
  old_values JSON NULL (redacted), new_values JSON NULL (redacted), metadata JSON NULL (redacted),
  ip_address VARCHAR(45) NULL, user_agent VARCHAR(255) NULL, request_id VARCHAR(128) NULL, created_at DATETIME(3)
  UQ(tenant_id, id), IX(tenant_id, auditable_type, auditable_id), IX(tenant_id, event, created_at), IX(tenant_id, created_at)
  -- the only tenant_id that may be NULL (documented exception in SchemaConventionsTest); no updated_at;
  -- written only by RecordAudit; kept indefinitely for now (archiving later); bulk changes refused by the
  -- application (AppendOnlyBuilder); database-level enforcement (triggers/privileges) still an open decision

status_transitions [T][AO]  -- implemented in 2.4
  subject_type VARCHAR(96), subject_id, field VARCHAR(32), from_status VARCHAR(32) NULL, to_status VARCHAR(32),
  reason VARCHAR(500) NULL, source VARCHAR(16) (ui|api|webhook|job|system), actor_type VARCHAR(16), actor_id NULL,
  metadata JSON NULL, request_id VARCHAR(128) NULL, occurred_at DATETIME(3), created_at DATETIME(3)
  IX(tenant_id, subject_type, subject_id, occurred_at)

idempotency_keys [T]     -- Idempotency-Key header (POST); implemented in 2.4
  scope VARCHAR(96) (user + route), idem_key VARCHAR(128), request_hash CHAR(64), status VARCHAR(16) (processing|completed),
  response_status NULL, response_content_type NULL, response_body MEDIUMTEXT NULL, response_location NULL,
  expires_at DATETIME(3) (24 h), created_at/updated_at (ms)
  UQ(tenant_id, scope, idem_key), IX(tenant_id, expires_at)

attachments [T]          -- implemented in 2.4
  ulid CHAR(26) UQ (used in URLs), attachable_type VARCHAR(96), attachable_id, category VARCHAR(32)
  -- label|artwork|stage_photo|qc_photo|invoice|sheet_export|remittance_file|bank_statement|return_photo|report
  disk VARCHAR(32), path VARCHAR(512) (tenants/{business ulid}/{category}/{yyyy}/{mm}/{random}.{ext}),
  original_name, mime_type (detected from content), size_bytes, checksum_sha256 CHAR(64), uploaded_by → users NULL,
  created_at/updated_at (ms)
  IX(tenant_id, attachable_type, attachable_id), UQ(disk, path)

comments [T][SD]           commentable morph, user_id → users, body TEXT   -- deferred to 3.4 (owner decision, 2.4)
notifications [T]          -- implemented in 2.4: Laravel standard (uuid id) + tenant_id
  type VARCHAR(191) (event key), notifiable_type VARCHAR(96), notifiable_id, data TEXT, read_at NULL,
  created_at/updated_at (ms); UQ(tenant_id, id), IX(tenant_id, notifiable_type, notifiable_id, read_at)
notification_preferences [T]  -- implemented in 2.4 (2.4 also grants the new `audit.view` permission to existing Owner/Admin roles: additive data migration)
  user_id → users, event_key VARCHAR(96), channels JSON (database|mail), UQ(tenant_id, user_id, event_key)
```

### 3.2 SaaS subscription and billing (platform-level, separate from tenant payments)

```
plans [G]            code UQ, name, description, is_public, trial_days, status, sort_order
plan_prices [G]      plan_id → plans, billing_interval (month|year), amount DECIMAL(15,2), currency,
                     gateway_plan_id NULL, is_active, UQ(plan_id, billing_interval, currency)
plan_features [G]    plan_id → plans, feature_key, is_enabled, limit_value INT UNSIGNED NULL, UQ(plan_id, feature_key)
subscriptions [T]    plan_id → plans, plan_price_id → plan_prices,
                     status (trialing|active|past_due|grace|cancelled|expired|suspended),
                     trial_ends_at, current_period_start, current_period_end, grace_ends_at,
                     cancel_at_period_end, cancelled_at, ended_at,
                     gateway, gateway_subscription_id NULL UQ, gateway_customer_id NULL,
                     is_current BOOL, current_key GEN (IF(is_current, tenant_id, NULL)) UQ   -- one current subscription per tenant
subscription_invoices [T]  subscription_id → subscriptions, invoice_number UQ (platform GST series),
                     period_start, period_end, subtotal, tax_amount, total, currency, tax_breakup JSON,
                     status (draft|open|paid|failed|void), gateway_invoice_id NULL, issued_at, paid_at,
                     attachment_id → attachments NULL
subscription_payments [T]  subscription_invoice_id → subscription_invoices, gateway_payment_id UQ,
                     amount, status, failure_reason, attempted_at
usage_counters [T]   metric, period CHAR(7), value BIGINT UNSIGNED, UQ(tenant_id, metric, period)
tenant_feature_overrides [T]  feature_key, is_enabled NULL, limit_value INT UNSIGNED NULL, reason, set_by_platform_admin_id → platform_admins,
                     valid_until NULL, UQ(tenant_id, feature_key)   -- audited; effective limit = override, else plan value; NULL limit = unlimited
-- Limit feature keys (decision Q16; no volumes hard-coded): orders_per_month, products, variants, manufacturers,
--   manufacturer_users, warehouses, warehouse_users, admin_users, sales_channels, storage_gb.
-- Incoming Shopify orders/products are never rejected for limits; excess is flagged (risks-and-decisions §6).
```

### 3.3 Integrations and webhooks

```
integration_providers [G]
  code VARCHAR(32) UQ (shopify|razorpay|bluedart|shiprocket|delhivery|dtdc),
  type (commerce|payment|shipping|communication), name, capabilities JSON, is_enabled

integrations [T][SD]
  provider_code       → integration_providers.code
  type, name
  public_key          CHAR(26)       UQ                  -- ULID in tenant-specific webhook URLs
  external_account_id VARCHAR(191)   NULL                -- shop domain, Razorpay account id, courier customer code
  status              VARCHAR(16)    -- pending|connected|error|disconnected|revoked
  active_account_key  VARCHAR(224)   GEN (IF(status IN ('pending','connected','error'), CONCAT(provider_code,':',external_account_id), NULL))
  config              JSON           -- non-secret settings
  connected_at, last_success_at, last_error, last_error_at, consecutive_failures
  UQ(active_account_key)            -- a store/account can be actively connected to only one tenant

integration_credentials [T]
  integration_id → integrations UQ, ciphertext BLOB (dedicated key ring), key_version, expires_at, rotated_at, updated_by

webhook_events [T]
  integration_id      → integrations                     -- NOT NULL: only resolved, signature-valid events are stored here
  provider            VARCHAR(32)
  topic               VARCHAR(96)
  dedupe_key          VARCHAR(191)   -- per provider guidance (§6.2), e.g. X-Shopify-Webhook-Id, x-razorpay-event-id
  dedupe_key_source   VARCHAR(48)    -- header name, payload path, or 'derived'
  provider_event_id   VARCHAR(191)   NULL                -- correlation id, e.g. X-Shopify-Event-Id
  api_version         VARCHAR(16)    NULL                -- e.g. X-Shopify-API-Version
  provider_occurred_at DATETIME(3)   NULL                -- e.g. X-Shopify-Triggered-At; ordering hint only
  headers             JSON           -- allow-listed headers only
  payload             JSON           NULL                -- purged after retention; payload_sha256 kept
  payload_sha256      CHAR(64)
  status              VARCHAR(16)    -- received|processing|processed|ignored|failed|dead
  attempts            SMALLINT UNSIGNED DEFAULT 0
  next_attempt_at     DATETIME(3)    NULL
  locked_until        DATETIME(3)    NULL                -- processing lease
  last_error          TEXT           NULL
  duplicate_count     INT UNSIGNED   DEFAULT 0           -- redeliveries seen after the first
  received_at, processed_at DATETIME(3)
  UQ(tenant_id, integration_id, provider, dedupe_key)
  IX(tenant_id, provider_event_id), IX(status, next_attempt_at), IX(tenant_id, topic, received_at)

webhook_rejections [AO]     -- invalid signature / unknown integration; never deduplicated, never processed
  provider, integration_public_key NULL, reason (bad_signature|unknown_integration|malformed|replay_window),
  remote_ip, headers JSON (allow-listed), payload_sha256, received_at
  IX(provider, received_at)

platform_webhook_events [G]  -- SaaS billing gateway events (platform account)
  provider, topic, dedupe_key, dedupe_key_source, payload JSON, payload_sha256, status, attempts, next_attempt_at,
  locked_until, last_error, received_at, processed_at
  UQ(provider, dedupe_key)

sync_cursors [T]
  integration_id → integrations, resource, cursor_value NULL, synced_until NULL, last_run_status, last_run_at
  UQ(tenant_id, integration_id, resource)

api_call_logs [T][AO]      -- 30-day retention (purged by job, not partitioned)
  integration_id → integrations, method, endpoint (path/operation only), status_code, duration_ms,
  error_code, correlation_type, correlation_id, request_id, created_at
  IX(tenant_id, integration_id, created_at)

external_references [T]
  integration_id → integrations, entity_type, entity_id, external_type, external_id, external_updated_at NULL
  UQ(tenant_id, integration_id, external_type, external_id), IX(tenant_id, entity_type, entity_id)

sales_channels [T]
  type (shopify|manual|…), integration_id → integrations NULL, name, is_active
```

### 3.4 Catalog and fulfilment configuration

```
product_categories [T][SD]
  parent_id → product_categories NULL, name, slug UQ(tenant_id, slug),
  production_workflow_id → production_workflows NULL, hsn_code NULL

designs [T][SD]
  code UQ(tenant_id, code), name, print_method (screen|dtg|dtf|sublimation|embroidery|none), placement, notes

products [T][SD]
  title, handle, product_type, vendor
  category_id            → product_categories NULL
  design_id              → designs NULL
  production_workflow_id → production_workflows NULL   -- overrides the category default
  requires_production    BOOL          NOT NULL DEFAULT 1
  is_customer_specific   BOOL          NOT NULL DEFAULT 0   -- made to a customer's own specification (e.g. custom name/number prints)
  fulfillment_strategy   VARCHAR(16)   NOT NULL DEFAULT 'stock_first'   -- make_to_order|make_to_stock|stock_first
  status                 VARCHAR(16)   -- active|draft|archived
  manufacturing_specs    JSON          NULL
  hsn_code               VARCHAR(8)    NULL
  CK (fulfillment_strategy IN ('make_to_order','make_to_stock','stock_first'))
  IX(tenant_id, category_id), IX(tenant_id, status)

product_variants [T][SD]
  product_id             → products
  sku                    VARCHAR(96)   NULL               -- not unique (Shopify allows duplicates/blank); duplicates flagged
  title, option1..3 name/value, size, color, barcode
  design_id              → designs NULL
  requires_production_override  BOOL NULL                 -- NULL = inherit product
  fulfillment_strategy_override VARCHAR(16) NULL           -- NULL = inherit product
  price, compare_at_price, standard_cost DECIMAL(15,2), weight_grams
  spec_hash              CHAR(40)                          -- hash(design, size, colour, production specs): grouping key
  status
  IX(tenant_id, sku), IX(tenant_id, product_id), IX(tenant_id, size, color)

size_sort_orders [T]  size, sort_order, UQ(tenant_id, size)

materials [T][SD]
  code UQ(tenant_id, code), name, material_type (fabric|ink|thread|trim|label|packaging|other),
  uom (m|kg|g|pcs|roll|l), properties JSON, default_vendor_id → vendors NULL

bom_lines [T]
  product_id → products NULL, product_variant_id → product_variants NULL, material_id → materials,
  quantity_per_unit DECIMAL(15,4), wastage_pct DECIMAL(7,4)
  CK (product_id IS NOT NULL OR product_variant_id IS NOT NULL)
```

**Effective configuration** (resolved when an order line is confirmed, then **snapshotted** onto `order_items` so later catalogue edits don't change existing orders):

| Effective `requires_production` | Effective strategy stored on the order line                                                   |
| ------------------------------- | --------------------------------------------------------------------------------------------- |
| `false`                         | `stock_only`: never produced. Fulfilled from finished-goods stock; shortages are backordered. |
| `true`                          | `make_to_order` / `make_to_stock` / `stock_first` (variant override, else product)            |

### 3.5 Customers

```
customers [T][SD]
  first_name, last_name, email, email_normalized, phone, phone_e164, accepts_marketing, tags JSON,
  orders_count, total_spent, rto_count, returns_count (caches), first_order_at, last_order_at,
  merged_into_id → customers NULL, erased_at NULL
  IX(tenant_id, email_normalized), IX(tenant_id, phone_e164), IX(tenant_id, last_order_at)

customer_addresses [T]
  customer_id → customers, name, company, line1, line2, city, state, state_code, postal_code, country_code,
  phone, address_hash CHAR(40), is_default, UQ(tenant_id, customer_id, address_hash)
```

### 3.6 Orders

```
orders [T][SD]
  order_number        VARCHAR(32)    UQ(tenant_id, order_number)
  sales_channel_id    → sales_channels
  external_order_id   VARCHAR(128)   NULL
  external_order_name VARCHAR(64)    NULL
  customer_id         → customers NULL
  email, phone        (snapshot)
  currency, subtotal, discount_total, shipping_total, tax_total, total DECIMAL(15,2), taxes_included BOOL
  payment_method_type VARCHAR(16)    -- prepaid|cod|partial_cod
  -- Lifecycle (owned by Orders)
  status              VARCHAR(24)    -- pending_confirmation|confirmed|on_hold|cancelled|completed
  -- Derived summaries (each recomputed from its owning module; never written directly by other modules)
  fulfillment_status  VARCHAR(24)    -- unallocated|partially_allocated|awaiting_production|awaiting_stock|ready_to_pick|
                                     -- picking|packed|partially_shipped|shipped|partially_delivered|delivered|rto|returned
  production_status   VARCHAR(24)    -- not_required|pending|planned|in_production|partially_received|received
  payment_status      VARCHAR(24)    -- pending|authorized|captured|partially_refunded|refunded|failed|voided
  settlement_status   VARCHAR(24)    -- not_applicable|unsettled|partially_settled|settled|discrepancy
  cod_status          VARCHAR(24)    -- not_applicable|awaiting_delivery|collected|partially_remitted|remitted|credited|not_collected|short_paid
  refund_status       VARCHAR(24)    -- none|requested|pending|partially_refunded|refunded|failed
  return_status       VARCHAR(24)    -- none|requested|in_progress|partially_returned|returned
  hold_reason, cancel_reason NULL
  placed_at           DATETIME(3)
  confirmed_at, cancelled_at, completed_at NULL
  external_updated_at DATETIME(3)    NULL                -- stale-event guard
  external_financial_status, external_fulfillment_status VARCHAR(32) NULL   -- raw channel values, informational
  source_name, tags JSON, note, is_test BOOL, lock_version INT UNSIGNED
  UQ(tenant_id, sales_channel_id, external_order_id)     -- duplicate order prevention (NULL for manual orders)
  IX(tenant_id, placed_at), IX(tenant_id, status, placed_at), IX(tenant_id, fulfillment_status),
  IX(tenant_id, payment_status), IX(tenant_id, cod_status), IX(tenant_id, customer_id), IX(tenant_id, external_order_name)

order_items [T]
  order_id               → orders
  external_line_item_id  VARCHAR(128) NULL
  product_id             → products NULL
  product_variant_id     → product_variants NULL         -- NULL = unmapped → line blocked until mapped
  sku, title, variant_title, size, color (snapshot)
  quantity               INT UNSIGNED                    -- originally ordered
  quantity_removed       INT UNSIGNED DEFAULT 0          -- edits/cancellations
  net_quantity           INT GEN (quantity - quantity_removed)
  requires_production    BOOL          NULL              -- snapshot at confirmation (NULL until confirmed)
  fulfillment_strategy   VARCHAR(16)   NULL              -- snapshot: make_to_order|make_to_stock|stock_first|stock_only
  -- caches (source in brackets; verified nightly)
  quantity_reserved      INT UNSIGNED DEFAULT 0          -- [active inventory_reservations]
  quantity_shipped       INT UNSIGNED DEFAULT 0          -- [shipment_items of dispatched forward shipments]
  quantity_delivered     INT UNSIGNED DEFAULT 0          -- [delivered shipments]
  quantity_returned      INT UNSIGNED DEFAULT 0          -- [received return_items + RTO shipment_items]
  quantity_refunded      INT UNSIGNED DEFAULT 0          -- [succeeded refund_items]
  unit_price, discount_total, tax_total, line_total DECIMAL(15,2)
  properties             JSON NULL                       -- personalisation
  CK (quantity_removed <= quantity)
  CK (quantity_shipped <= quantity), CK (quantity_delivered <= quantity_shipped), CK (quantity_returned <= quantity_shipped)
  UQ(tenant_id, order_id, external_line_item_id)

order_addresses [T]   order_id → orders, address_type (shipping|billing), name, company, line1, line2, city, state,
                      state_code, postal_code, country_code, phone, UQ(tenant_id, order_id, address_type)
order_tax_lines [T]   order_id → orders, order_item_id → order_items NULL, title, rate DECIMAL(7,4), amount
order_discounts [T]   order_id → orders, code NULL, discount_type, value DECIMAL(15,4), amount
```

**Order line quantity decomposition** (always holds, verified by the integrity job):

```
net_quantity = quantity_shipped                      (already left the warehouse)
             + quantity_reserved                     (allocated finished goods waiting to ship)
             + requirement_open                      (to_produce − received for its manufacturing requirement)
             + awaiting_stock                        (backorder: no stock, no production; MTS / stock_only lines)
```

`awaiting_stock` is computed, not stored. A reduction of `net_quantity` (cancellation or edit) is applied in this order: awaiting_stock → unplanned requirement → active production allocation (released) → reservation (released). Shipped quantity can't be cancelled; it becomes a return or RTO.

### 3.7 Production planning: requirements and daily sheets

```
manufacturing_requirements [T]
  requirement_number  VARCHAR(32)    UQ(tenant_id, requirement_number)
  source              VARCHAR(16)    -- order|replenishment
  order_item_id       → order_items NULL   UQ(tenant_id, order_item_id)   -- one requirement per order line (NULL for replenishment)
  order_id            → orders NULL
  origin_return_id    → returns NULL                      -- set when the demand comes from an exchange order
  -- immutable snapshot taken at creation (kept even if the order, catalogue or Shopify data later change)
  sales_channel_id    → sales_channels NULL
  external_order_id   VARCHAR(128)   NULL               -- Shopify order ID
  external_order_name VARCHAR(64)    NULL               -- Shopify order name, e.g. #1001
  external_line_item_id VARCHAR(128) NULL               -- Shopify order-line ID
  order_number        VARCHAR(32)    NULL               -- ERP order number
  product_variant_id  → product_variants
  sku                 VARCHAR(96)    NULL
  size, color         VARCHAR(64)    NULL
  design_id           → designs NULL
  spec_hash           CHAR(40)                           -- variant spec_hash, extended with personalisation_hash when present
  personalisation_hash CHAR(40)      NULL               -- hash of the line's personalisation properties (NULL = none)
  is_customer_specific BOOL          DEFAULT 0          -- product flag OR personalisation present (snapshot)
  specs_snapshot      JSON           NULL               -- design, print method, personalisation properties
  original_quantity_required INT UNSIGNED               -- never changed after creation
  -- live figures
  warehouse_id        → warehouses                        -- where finished goods must arrive
  quantity_required   INT UNSIGNED   -- order: line demand needing production; replenishment: target − projected stock
  quantity_from_stock INT UNSIGNED   DEFAULT 0            -- covered by reservations (stock_first / re-check)
  quantity_to_produce INT UNSIGNED   DEFAULT 0
  quantity_allocated  INT UNSIGNED   DEFAULT 0            -- Σ active production_allocations.quantity
  quantity_received   INT UNSIGNED   DEFAULT 0            -- good units received into stock and reserved for it
  quantity_cancelled  INT UNSIGNED   DEFAULT 0            -- cumulative reductions (audit)
  quantity_held       INT UNSIGNED   DEFAULT 0            -- unplanned quantity withheld from planning by an open RTO/return impact (§3.16)
  quantity_unplanned  INT GEN (quantity_to_produce - quantity_allocated - quantity_held)
  quantity_in_progress INT GEN (quantity_allocated - quantity_received)
  status              VARCHAR(24)    -- awaiting_planning|partially_planned|planned|in_production|partially_received|fulfilled|cancelled|on_hold
  hold_reason         VARCHAR(64)    NULL                 -- order_on_hold|unmapped_variant|cod_unverified (whole requirement)
  open_impact_count   SMALLINT UNSIGNED DEFAULT 0          -- cache: open production_impacts on this requirement
  priority_at         DATETIME(3)                         -- FIFO key (order placed_at; overridable)
  first_sheet_id      → production_sheets NULL            -- sheet on which it first appeared (traceability)
  CK (quantity_from_stock + quantity_to_produce = quantity_required)
  CK (quantity_allocated + quantity_held <= quantity_to_produce)
  CK (quantity_received <= quantity_allocated)
  CK ((source = 'order') = (order_item_id IS NOT NULL))
  IX(tenant_id, status, product_variant_id, spec_hash), IX(tenant_id, priority_at), IX(tenant_id, external_order_id)

production_sheets [T]
  sheet_number        VARCHAR(32)    UQ(tenant_id, sheet_number)
  sheet_type          VARCHAR(16)    -- daily|custom
  sheet_date          DATE           NULL                 -- tenant-local date (daily)
  period_start, period_end DATETIME(3)                    -- window for "new demand"
  as_of               DATETIME(3)                         -- snapshot time for backlog/WIP figures
  status              VARCHAR(16)    -- draft|approved|superseded|discarded
  supersedes_id       → production_sheets NULL
  generated_by        VARCHAR(16)    -- scheduler|user
  generated_by_user_id → users NULL, approved_by → users NULL, approved_at NULL
  live_daily_key      DATE GEN (IF(sheet_type = 'daily' AND status IN ('draft','approved'), sheet_date, NULL))
  UQ(tenant_id, live_daily_key)                           -- at most one live daily sheet per date

production_sheet_lines [T]          -- one line per variant + spec; snapshot figures at as_of
  production_sheet_id → production_sheets
  product_id → products, product_variant_id → product_variants, design_id → designs NULL,
  category_id → product_categories NULL, size, color, spec_hash, specs_snapshot JSON
  new_demand_qty          INT UNSIGNED   -- requirements created in [period_start, period_end)
  backlog_qty             INT UNSIGNED   -- unplanned quantity from earlier requirements
  cancelled_qty           INT UNSIGNED   -- released since the previous sheet (to remove from production)
  in_production_qty       INT UNSIGNED   -- allocated to batches, not yet received (incl. partially completed)
  received_qty            INT UNSIGNED   -- received into stock since the previous sheet
  stock_allocated_qty     INT UNSIGNED   -- covered by finished-goods reservations
  unassigned_batch_capacity_qty INT UNSIGNED -- surplus WIP in existing batches with no active allocation
  to_plan_qty             INT UNSIGNED   -- = unplanned now (new + backlog) − held − returned stock applied − reallocatable capacity; what approval turns into batches
  approved_qty            INT UNSIGNED   DEFAULT 0
  held_qty                INT UNSIGNED   DEFAULT 0  -- withheld from planning by open RTO/return impacts (not in to_plan_qty)
  impact_flag             VARCHAR(16)    DEFAULT 'none'  -- none|informational|held|action_required (most severe on the line)
  impact_affected_qty     INT UNSIGNED   DEFAULT 0  -- Σ affected quantity of open impacts on the line's requirements
  returned_usable_qty     INT UNSIGNED   DEFAULT 0  -- matching eligible returned-stock lots, inspected and unallocated, at as_of
  returned_applied_qty    INT UNSIGNED   DEFAULT 0  -- reserved from those lots during generation (stock_first / make_to_stock / stock_only demand)
  returned_mto_match_qty  INT UNSIGNED   DEFAULT 0  -- usable lot units matching make-to-order demand on this line (planner decision required)
  returned_pending_qty    INT UNSIGNED   DEFAULT 0  -- matching lots expected, in transit or awaiting inspection (not usable)
  returned_not_usable_qty INT UNSIGNED   DEFAULT 0  -- damaged / scrapped / customer-specific units in matching lots (never allocatable)
  returned_lot_refs       JSON           NULL       -- snapshot list of {lot_number, source rto|return, reference, status, usable, pending}
  returned_stock_decision VARCHAR(16)    DEFAULT 'not_applicable'  -- not_applicable|pending|applied|produce_anyway (MTO match)
  returned_decision_by    → users NULL, returned_decision_reason VARCHAR(255) NULL
  impact_refs             JSON           NULL       -- snapshot list of {impact_number, type, rto_or_return_number, order_number, affected_qty, status}
  suggested_manufacturer_id → manufacturers NULL
  UQ(tenant_id, production_sheet_id, product_variant_id, spec_hash)

production_sheet_line_requirements [T]   -- which requirements a line was built from (snapshot)
  production_sheet_line_id → production_sheet_lines
  manufacturing_requirement_id → manufacturing_requirements
  bucket               VARCHAR(16)   -- new|backlog|in_production|cancelled|held
  quantity             INT UNSIGNED
  order_item_id        → order_items NULL           -- denormalised for the order-line trace
  production_impact_id → production_impacts NULL    -- most severe open impact at as_of
  impact_status        VARCHAR(16)   NULL           -- snapshot of that impact's status
  UQ(tenant_id, production_sheet_line_id, manufacturing_requirement_id, bucket)
```

**Why a requirement can't be planned twice:** sheets are snapshots. A requirement's unplanned quantity can appear on consecutive daily sheets as **backlog** (intended visibility), but quantity is only _consumed_ when a sheet is approved and `production_allocations` are created. That happens inside a transaction that locks each requirement row `FOR UPDATE` and is bounded by `CK quantity_allocated <= quantity_to_produce`. Approving a stale sheet (generated before another approval) re-reads the locked rows and allocates only what is still unplanned. At most one live daily sheet exists per date, and regeneration supersedes it.

### 3.8 Production execution (stage-level quantities)

```
production_workflows [T][SD]   name, description, is_default, version INT UNSIGNED, status (active|archived)

production_workflow_stages [T]
  production_workflow_id → production_workflows
  code        VARCHAR(32)   -- cutting|printing|sublimation|stitching|finishing|quality_inspection|packing (configurable)
  name, sequence SMALLINT UNSIGNED, is_optional BOOL, is_quality_gate BOOL, expected_hours INT UNSIGNED NULL
  UQ(tenant_id, production_workflow_id, sequence), UQ(tenant_id, production_workflow_id, code)

production_batches [T]
  batch_number        VARCHAR(32)    UQ(tenant_id, batch_number)
  production_sheet_id → production_sheets NULL
  manufacturer_id     → manufacturers NULL               -- required before status 'sent'
  production_workflow_id → production_workflows
  status              VARCHAR(24)    -- draft|approved|sent|in_production|partially_received|completed|short_closed|on_hold|cancelled
  current_stage_code  VARCHAR(32)    NULL                -- earliest stage holding WIP (Kanban column; cached)
  priority, planned_start_at, expected_completion_at, actual_start_at, actual_completion_at
  estimated_cost, actual_cost DECIMAL(15,2) NULL, currency
  is_delayed BOOL, approved_by → users NULL, approved_at, sent_at, closed_reason NULL, lock_version
  CK (status IN ('draft','approved','cancelled') OR manufacturer_id IS NOT NULL)
  IX(tenant_id, status), IX(tenant_id, manufacturer_id, status), IX(tenant_id, current_stage_code)

production_batch_items [T]
  production_batch_id → production_batches
  product_variant_id  → product_variants
  product_id → products, design_id → designs NULL, size, color, spec_hash, specs_snapshot JSON
  is_customer_specific BOOL DEFAULT 0                    -- true if any requirement allocated to it is customer-specific
  released_capacity_qty INT GEN (planned_qty - received_into_stock_qty - rejected_qty - active_allocated_qty)  -- unassigned WIP
  active_allocated_qty INT UNSIGNED DEFAULT 0            -- cache: Σ active allocation quantity
  planned_qty         INT UNSIGNED                       -- may only decrease while no stage has received units beyond it
  received_into_stock_qty INT UNSIGNED DEFAULT 0         -- cache = final stage transferred_qty
  open_impact_qty     INT UNSIGNED DEFAULT 0             -- cache: affected quantity of open impacts on this item's allocations
  rejected_qty        INT UNSIGNED DEFAULT 0             -- cache = Σ stage rejected_qty
  unit_cost           DECIMAL(15,2) NULL
  CK (received_into_stock_qty + rejected_qty <= planned_qty)
  UQ(tenant_id, production_batch_id, product_variant_id, spec_hash)

production_reallocation_requests [T]     -- owner decision A8: released WIP of customer-specific items needs Owner/Admin approval
  production_batch_item_id → production_batch_items      -- source of the released units
  manufacturing_requirement_id → manufacturing_requirements NULL  -- proposed target (NULL = receive as stock / stop)
  quantity            INT UNSIGNED
  proposal            VARCHAR(24)    -- reassign_to_requirement|receive_as_stock|stop_production
  match_result        JSON           -- field-by-field comparison: product, variant, size, colour, design, spec_hash, personalisation
  status              VARCHAR(16)    -- pending|approved|rejected|cancelled|expired
  requested_by        → users NULL, requested_by_type (system|employee)
  decided_by          → users NULL                      -- Owner/Admin holding production.reallocation.approve
  decided_at, decision_notes NULL
  production_allocation_id → production_allocations NULL -- allocation created on approval
  IX(tenant_id, status), IX(tenant_id, production_batch_item_id)

batch_manufacturer_assignments [T][AO]   -- history of manufacturer assignment per batch
  production_batch_id → production_batches, manufacturer_id → manufacturers,
  assigned_by → users, assigned_at, unassigned_at NULL, reason NULL
  IX(tenant_id, production_batch_id, assigned_at)
  -- production_batches.manufacturer_id is the current assignment; every change appends a row here

production_allocations [T]       -- traceability ledger: requirement ↔ batch item
  production_batch_item_id     → production_batch_items
  manufacturing_requirement_id → manufacturing_requirements
  order_item_id                → order_items NULL       -- denormalised (NULL for replenishment)
  production_sheet_id          → production_sheets NULL -- approval that created it (NULL = reallocation)
  production_sheet_line_id     → production_sheet_lines NULL -- sheet line it was approved from
  allocation_source            VARCHAR(24)  -- sheet_approval|auto_reallocation|approved_reallocation|manual
  reallocation_request_id      → production_reallocation_requests NULL
  quantity            INT UNSIGNED                       -- currently allocated (active)
  received_quantity   INT UNSIGNED DEFAULT 0             -- good units received into stock for this allocation
  released_quantity   INT UNSIGNED DEFAULT 0             -- released (cancellation, short close, reassignment)
  status              VARCHAR(16)    -- active|fulfilled|released
  CK (received_quantity <= quantity)
  IX(tenant_id, manufacturing_requirement_id), IX(tenant_id, production_batch_item_id, status), IX(tenant_id, order_item_id)
  -- Σ active quantity per batch item ≤ planned_qty (enforced under lock on the batch item; integrity-checked)

production_batch_stages [T]      -- the batch's stage plan (snapshot of the workflow at approval)
  production_batch_id → production_batches, workflow_stage_id → production_workflow_stages,
  code, name, sequence, is_quality_gate (snapshot), status (pending|in_progress|completed|skipped),
  started_at, completed_at, expected_completion_at
  UQ(tenant_id, production_batch_id, sequence)

production_item_stages [T]       -- quantities per batch item × stage
  production_batch_id        → production_batches          -- denormalised for queries
  production_batch_item_id   → production_batch_items
  production_batch_stage_id  → production_batch_stages
  sequence            SMALLINT UNSIGNED
  required_qty        INT UNSIGNED   -- = batch item planned_qty
  received_qty        INT UNSIGNED DEFAULT 0   -- assigned (first stage) / transferred in from the previous stage
  completed_qty       INT UNSIGNED DEFAULT 0   -- finished at this stage (cumulative)
  rejected_qty        INT UNSIGNED DEFAULT 0   -- scrapped at this stage (cumulative)
  rework_qty          INT UNSIGNED DEFAULT 0   -- currently held for rework at this stage
  transferred_qty     INT UNSIGNED DEFAULT 0   -- approved and moved to the next stage / into stock (last stage)
  pending_qty         INT GEN (received_qty - completed_qty - rejected_qty - rework_qty)  -- at this stage, not done
  awaiting_transfer_qty INT GEN (completed_qty - transferred_qty)                      -- done, awaiting approval/transfer
  not_yet_received_qty INT GEN (required_qty - received_qty)                           -- still at earlier stages
  last_event_at       DATETIME(3) NULL
  last_actor_user_id  → users NULL
  CK (received_qty <= required_qty)
  CK (completed_qty + rejected_qty + rework_qty <= received_qty)
  CK (transferred_qty <= completed_qty)
  UQ(tenant_id, production_batch_item_id, production_batch_stage_id)
  IX(tenant_id, production_batch_id, sequence)

production_stage_events [T][AO]   -- every quantity change (the history behind the counters)
  production_item_stage_id → production_item_stages
  production_batch_id      → production_batches (denormalised)
  event_type          VARCHAR(24)    -- assign|complete|reject|rework|rework_complete|rework_scrap|transfer|correction|note
  quantity            INT UNSIGNED   NULL
  correction_bucket   VARCHAR(16)    NULL                -- correction only: received|completed|rejected|rework|transferred
  correction_delta    INT            NULL                -- correction only: signed delta
  reverses_event_id   → production_stage_events NULL
  qc_inspection_id    → qc_inspections NULL              -- required for complete/reject/rework on quality-gate stages
  reason_code         VARCHAR(48)    NULL
  remarks             TEXT           NULL
  actor_user_id       → users NULL
  actor_type          VARCHAR(16)    -- employee|manufacturer_user|system
  responsible_manufacturer_id → manufacturers NULL       -- snapshot of the batch's manufacturer
  occurred_at         DATETIME(3)                        -- when it happened on the floor (user-entered, ≤ now)
  client_event_id     VARCHAR(64)    UQ(tenant_id, client_event_id)   -- idempotency for portal/mobile double-submits
  created_at          DATETIME(3)                        -- when it was recorded
  IX(tenant_id, production_item_stage_id, occurred_at), IX(tenant_id, production_batch_id, occurred_at)
  -- photos: attachments (attachable = production_stage_event, category = stage_photo|qc_photo)

qc_inspections [T]               -- quality-gate submissions and approvals (owner decision A6)
  production_item_stage_id → production_item_stages   -- must be a quality-gate stage
  inspected_qty, passed_qty, rejected_qty, rework_qty INT UNSIGNED
  status              VARCHAR(16)    -- submitted|approved|returned|cancelled
  submitted_by        → users                         -- manufacturer user or staff
  submitted_by_type   VARCHAR(16)    -- manufacturer_user|employee
  submitted_at        DATETIME(3)
  submission_notes    TEXT NULL
  approved_by         → users NULL                    -- staff holding production.qc.approve (never a manufacturer membership)
  approved_at         DATETIME(3) NULL
  decision_notes      TEXT NULL                       -- required when returned
  client_submission_id VARCHAR(64) UQ(tenant_id, client_submission_id)
  lock_version        INT UNSIGNED
  CK (passed_qty + rejected_qty + rework_qty = inspected_qty)
  CK (status <> 'approved' OR approved_by IS NOT NULL)
  IX(tenant_id, status, submitted_at)
  -- photos: attachments (attachable = qc_inspection, category = qc_photo)

qc_inspection_defects [T]   qc_inspection_id → qc_inspections, defect_code, quantity
```

**Bucket effects of each event** (applied atomically to `production_item_stages` with the row locked):

| Event                       | Effect                                                                                                                                |
| --------------------------- | ------------------------------------------------------------------------------------------------------------------------------------- |
| `assign` (first stage only) | received += q (≤ required)                                                                                                            |
| `complete`                  | completed += q (≤ pending)                                                                                                            |
| `reject`                    | rejected += q (≤ pending)                                                                                                             |
| `rework`                    | rework += q (≤ pending)                                                                                                               |
| `rework_complete`           | rework −= q, completed += q                                                                                                           |
| `rework_scrap`              | rework −= q, rejected += q                                                                                                            |
| `transfer` (not last stage) | this stage transferred += q (≤ awaiting_transfer); **next stage received += q** in the same transaction                               |
| `transfer` (last stage)     | Only posted by a goods receipt from this batch: transferred += q, the stock ledger is credited, and allocations are fulfilled (§3.10) |
| `correction`                | signed delta on one bucket, referencing the reversed event; all CKs still apply                                                       |

**Quality-gate stages (owner decision A6).** Manufacturers submit progress on every stage. On a quality-gate stage, though, their completed / rejected / rework figures are a **submission** (`qc_inspections.status = submitted`) that changes no counters. Only when a staff user holding `production.qc.approve` (QC Inspector, or Owner/Admin granted it) approves the inspection are the `complete` / `reject` / `rework` events posted, each referencing the inspection, with the approver as actor. The transfer out of a quality-gate stage also requires that permission. Approving, returning and resubmitting write `status_transitions` and `audit_logs`; every quantity change is a `production_stage_events` row. Together these form the audit trail of every approval and quantity change. Non-gate stages accept manufacturer events directly.

| Who                                   | Non-gate stage                                                                                                      | Quality-gate stage                                                                        |
| ------------------------------------- | ------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------- |
| Manufacturer user (own batches)       | assign, complete, reject, rework, rework_complete, rework_scrap, transfer, correction (own events, before transfer) | Submit `qc_inspections` (quantities, photos, notes); can't post bucket events or transfer |
| Staff with `production.stages.update` | All events                                                                                                          | Submit inspections; can't approve without `production.qc.approve`                         |
| Staff with `production.qc.approve`    | All events                                                                                                          | Approve / return inspections (posts the events); transfer to the next stage               |

Rejected and rework units can never become stock, because only `transferred_qty` of the last stage reaches inventory, and transfer is capped by `completed_qty`. Stage counters are caches of the event history; the integrity job rebuilds them from `production_stage_events` and alerts on drift.

### 3.9 Manufacturers and vendors

```
manufacturers [T][SD]
  code UQ(tenant_id, code), name, legal_name, gstin, contact_name, email, phone, address JSON,
  bank_details TEXT NULL (encrypted), status (active|inactive|blocked), daily_capacity_units NULL,
  default_lead_time_days NULL, payment_terms NULL, performance_score DECIMAL(5,2) NULL (cache)
manufacturer_capabilities [T]  manufacturer_id → manufacturers, product_category_id → product_categories NULL,
                               stage_code NULL, capacity_per_day NULL
manufacturer_rates [T]         manufacturer_id → manufacturers, product_category_id → product_categories NULL,
                               product_id → products NULL, stage_code NULL, rate DECIMAL(15,2), currency,
                               effective_from DATE, effective_to DATE NULL, IX(tenant_id, manufacturer_id, effective_from)
manufacturer_payments [T]      manufacturer_id → manufacturers, amount, currency, paid_at DATE, method, reference, notes, recorded_by → users
manufacturer_payment_allocations [T]  manufacturer_payment_id → manufacturer_payments, production_batch_id → production_batches, amount
vendors [T][SD]                code UQ(tenant_id, code), name, legal_name, gstin, contact_name, email, phone,
                               address JSON, bank_details TEXT NULL (encrypted), payment_terms, status
```

### 3.10 Inventory, warehouse and procurement

```
warehouses [T][SD]   code UQ(tenant_id, code), name, address JSON, is_default, status

stock_items [T]
  item_type (finished_good|material), product_variant_id → product_variants NULL UQ(tenant_id, product_variant_id),
  material_id → materials NULL UQ(tenant_id, material_id), sku, uom, low_stock_threshold NULL, is_tracked
  CK ((product_variant_id IS NULL) <> (material_id IS NULL))

stock_levels [T]
  stock_item_id → stock_items, warehouse_id → warehouses
  on_hand     DECIMAL(15,3) DEFAULT 0   -- sellable units physically present
  reserved    DECIMAL(15,3) DEFAULT 0   -- part of on_hand promised to order lines
  available   DECIMAL(15,3) GEN (on_hand - reserved)
  quarantine  DECIMAL(15,3) DEFAULT 0   -- received (RTO, returns, warehouse-rejected production) awaiting inspection
  damaged     DECIMAL(15,3) DEFAULT 0   -- not sellable
  incoming    DECIMAL(15,3) DEFAULT 0   -- open POs and WIP (informational, cache)
  version     BIGINT UNSIGNED
  CK (on_hand >= 0 AND reserved >= 0 AND reserved <= on_hand AND quarantine >= 0 AND damaged >= 0)
  UQ(tenant_id, stock_item_id, warehouse_id)

inventory_movements [T][AO]        -- immutable stock ledger
  stock_item_id → stock_items, warehouse_id → warehouses
  movement_type   VARCHAR(32)  -- opening_balance|purchase_receipt|production_receipt|material_issue|sale_dispatch|
                               -- rto_receipt|return_receipt|inspection_restock|inspection_damage|inspection_scrap|
                               -- adjustment|transfer_in|transfer_out|write_off
  bucket          VARCHAR(16)  -- on_hand|quarantine|damaged
  quantity        DECIMAL(15,3)  -- signed delta
  balance_after   DECIMAL(15,3)  -- bucket balance after this movement
  unit_cost       DECIMAL(15,2) NULL
  reference_type  VARCHAR(48), reference_id BIGINT UNSIGNED   -- goods_receipt_item|shipment_item|inspection_item|stock_adjustment_item|…
  order_item_id   → order_items NULL
  idempotency_key VARCHAR(96)  UQ(tenant_id, idempotency_key)  -- e.g. shipment_item:{id}:dispatch
  actor_user_id → users NULL, reason NULL, occurred_at
  IX(tenant_id, stock_item_id, warehouse_id, occurred_at), IX(tenant_id, reference_type, reference_id)

inventory_reservations [T]
  stock_item_id → stock_items, warehouse_id → warehouses, order_item_id → order_items
  quantity          DECIMAL(15,3)                 -- originally reserved
  consumed_quantity DECIMAL(15,3) DEFAULT 0       -- shipped (dispatch)
  released_quantity DECIMAL(15,3) DEFAULT 0       -- cancellation, edit, manual unallocate
  active_quantity   DECIMAL(15,3) GEN (quantity - consumed_quantity - released_quantity)
  source            VARCHAR(16)   -- existing_stock|production_receipt|returned_lot
  returned_stock_lot_id → returned_stock_lots NULL  -- set when the units come from an RTO/return lot (reuse traceability)
  applied_by        → users NULL                    -- planner who applied returned stock to make-to-order demand (A7)
  status            VARCHAR(16)   -- active|consumed|released|partially_consumed
  CK (consumed_quantity + released_quantity <= quantity)
  IX(tenant_id, order_item_id, status), IX(tenant_id, stock_item_id, warehouse_id, status)
  -- Σ active_quantity per (stock_item, warehouse) = stock_levels.reserved (same transaction; integrity-checked)

returned_stock_lots [T]          -- each RTO and each customer return is tracked as its own returned-stock lot per item
  lot_number          VARCHAR(32)    UQ(tenant_id, lot_number)          -- RSL-000045
  source_type         VARCHAR(8)     -- rto|return
  rto_record_id       → rto_records NULL
  return_id           → returns NULL
  original_order_id   → orders                                 -- the customer order the units were shipped for
  original_order_item_id → order_items
  original_requirement_id → manufacturing_requirements NULL    -- the requirement/batch path that produced them
  stock_item_id       → stock_items
  product_id → products, product_variant_id → product_variants, design_id → designs NULL,
  size, color, spec_hash (snapshot; the matching key with demand)
  is_customer_specific BOOL                                    -- personalised units: never eligible for other orders automatically (A8)
  warehouse_id        → warehouses
  expected_qty        INT UNSIGNED   -- on the RTO shipment / approved return
  received_qty        INT UNSIGNED DEFAULT 0
  restocked_qty       INT UNSIGNED DEFAULT 0   -- inspection outcome restock → usable (sellable on_hand)
  damaged_qty         INT UNSIGNED DEFAULT 0   -- inspection outcome damaged → damaged bucket, never allocatable
  scrapped_qty        INT UNSIGNED DEFAULT 0
  returned_to_manufacturer_qty INT UNSIGNED DEFAULT 0
  allocated_qty       INT UNSIGNED DEFAULT 0   -- reserved or consumed from this lot for demand
  adjusted_qty        INT UNSIGNED DEFAULT 0   -- reduced by stock adjustments / counts (audited)
  pending_inspection_qty INT GEN (received_qty - restocked_qty - damaged_qty - scrapped_qty - returned_to_manufacturer_qty)
  in_transit_qty      INT GEN (expected_qty - received_qty)
  usable_available_qty INT GEN (restocked_qty - allocated_qty - adjusted_qty)
  status              VARCHAR(24)    -- expected|received|inspecting|usable|partially_allocated|allocated|closed
  eligibility         VARCHAR(32)    -- eligible|customer_specific|not_usable (no restocked units)
  CK ((rto_record_id IS NULL) <> (return_id IS NULL))
  CK (received_qty <= expected_qty)
  CK (restocked_qty + damaged_qty + scrapped_qty + returned_to_manufacturer_qty <= received_qty)
  CK (allocated_qty + adjusted_qty <= restocked_qty)
  UQ(tenant_id, rto_record_id, original_order_item_id), UQ(tenant_id, return_id, original_order_item_id)
  IX(tenant_id, product_variant_id, spec_hash, status), IX(tenant_id, warehouse_id, status)
  -- Σ usable_available_qty per (stock_item, warehouse) ≤ stock_levels.available (same transaction; integrity-checked)

replenishment_rules [T]           -- make-to-stock planning
  stock_item_id → stock_items, warehouse_id → warehouses, min_qty, target_qty DECIMAL(15,3), is_active
  CK (target_qty >= min_qty), UQ(tenant_id, stock_item_id, warehouse_id)

pick_lists [T]
  pick_number UQ(tenant_id, pick_number), warehouse_id → warehouses, status (open|picking|picked|cancelled),
  assigned_to → users NULL, created_by → users, completed_at NULL

pick_list_items [T]
  pick_list_id → pick_lists, inventory_reservation_id → inventory_reservations, order_item_id → order_items,
  stock_item_id → stock_items, quantity_to_pick, quantity_picked DECIMAL(15,3), scanned_barcode NULL
  CK (quantity_picked <= quantity_to_pick)

stock_adjustments [T]       adjustment_number UQ, warehouse_id → warehouses, reason_code, status (draft|approved|posted),
                            notes, created_by → users, approved_by → users NULL, posted_at NULL
stock_adjustment_items [T]  stock_adjustment_id → stock_adjustments, stock_item_id → stock_items, bucket,
                            quantity_delta DECIMAL(15,3), unit_cost NULL

inspections [T]             -- shared by RTO, returns and warehouse-rejected production
  subject_type (rto_record|return|goods_receipt), subject_id, warehouse_id → warehouses,
  status (pending|in_progress|completed), inspected_by → users NULL, completed_at NULL, notes
  UQ(tenant_id, subject_type, subject_id)

inspection_items [T]
  inspection_id → inspections, stock_item_id → stock_items,
  order_item_id → order_items NULL, return_item_id → return_items NULL, rto_item_id → rto_items NULL,
  shipment_item_id → shipment_items NULL,
  goods_receipt_item_id → goods_receipt_items NULL,
  quantity DECIMAL(15,3), outcome (restock|damaged|scrap|return_to_manufacturer|return_to_vendor), notes
  -- photos via attachments (category = return_photo)

purchase_orders [T]         po_number UQ, vendor_id → vendors, warehouse_id → warehouses,
                            status (draft|approved|sent|partially_received|received|closed|cancelled),
                            order_date, expected_date NULL, subtotal, tax_total, total, currency, approved_by → users NULL
purchase_order_items [T]    purchase_order_id → purchase_orders, stock_item_id → stock_items,
                            quantity_ordered, quantity_received DECIMAL(15,3), unit_price, tax_rate
                            -- over-receipt tolerance enforced in code (tenant setting)

goods_receipts [T]
  grn_number UQ(tenant_id, grn_number), source_type (purchase_order|production_batch),
  purchase_order_id → purchase_orders NULL, production_batch_id → production_batches NULL,
  warehouse_id → warehouses, status (draft|posted), received_by → users, received_at, notes
  CK ((purchase_order_id IS NULL) <> (production_batch_id IS NULL))

goods_receipt_items [T]
  goods_receipt_id → goods_receipts, stock_item_id → stock_items,
  purchase_order_item_id → purchase_order_items NULL, production_batch_item_id → production_batch_items NULL,
  quantity_received, quantity_accepted, quantity_rejected DECIMAL(15,3), unit_cost NULL
  CK (quantity_accepted + quantity_rejected = quantity_received)
  -- accepted → on_hand (production_receipt / purchase_receipt); rejected → quarantine + inspection
```

### 3.11 Shipping

```
courier_status_mappings [G]
  provider_code, external_status, normalized_status, is_terminal, is_ndr, is_rto, UQ(provider_code, external_status)

pickup_locations [T]
  warehouse_id → warehouses, integration_id → integrations, external_pickup_code, name, address JSON, is_default

shipments [T]
  shipment_number     UQ(tenant_id, shipment_number)
  order_id            → orders
  return_id           → returns NULL                     -- reverse pickups
  direction           VARCHAR(8)     -- forward|reverse
  integration_id      → integrations, provider_code VARCHAR(32)
  pickup_location_id  → pickup_locations NULL
  pickup_request_id   → pickup_requests NULL
  awb_number          VARCHAR(64)    NULL
  external_shipment_id VARCHAR(96)   NULL
  status              VARCHAR(24)    -- draft|packed|booking|booked|pickup_scheduled|picked_up|in_transit|out_for_delivery|
                                     -- delivered|ndr|rto_initiated|rto_in_transit|rto_delivered|cancelled|lost|damaged
  booking_state       VARCHAR(16)    -- not_requested|requested|succeeded|failed|needs_review
  booking_idempotency_key VARCHAR(96) UQ(tenant_id, booking_idempotency_key)
  payment_mode        VARCHAR(8)     -- prepaid|cod
  cod_amount          DECIMAL(15,2)  DEFAULT 0
  declared_value, weight_grams, length_mm, width_mm, height_mm, charged_weight_grams
  freight_charge, cod_charge, rto_charge, other_charges DECIMAL(15,2) DEFAULT 0
  total_charge        DECIMAL(15,2)  GEN (freight_charge + cod_charge + rto_charge + other_charges)
  label_attachment_id → attachments NULL
  packed_at, packed_by → users NULL
  expected_delivery_at, booked_at, dispatched_at, delivered_at, rto_initiated_at, rto_delivered_at, cancelled_at NULL
  last_external_status, last_tracked_at, next_poll_at, last_error NULL
  CK (payment_mode = 'cod' OR cod_amount = 0)
  UQ(tenant_id, provider_code, awb_number)
  IX(tenant_id, order_id), IX(tenant_id, status, next_poll_at), IX(tenant_id, provider_code, status)

shipment_items [T]   shipment_id → shipments, order_item_id → order_items, quantity INT UNSIGNED,
                     UQ(tenant_id, shipment_id, order_item_id)

shipment_tracking_events [T][AO]
  shipment_id → shipments, external_status, external_status_text, normalized_status, location, remarks,
  occurred_at, source (webhook|poll|manual), webhook_event_id → webhook_events NULL,
  event_hash CHAR(64)  -- sha256(awb|external_status|occurred_at|location)
  raw JSON NULL
  UQ(tenant_id, shipment_id, event_hash), IX(tenant_id, shipment_id, occurred_at)

ndr_events [T]
  shipment_id → shipments, attempt_number, reason_code, reason_text, occurred_at,
  action (reattempt|update_address|update_phone|rto) NULL, action_status, action_by → users NULL, action_at, external_reference
  UQ(tenant_id, shipment_id, attempt_number)

pickup_requests [T]
  integration_id → integrations, pickup_location_id → pickup_locations, pickup_date, external_reference,
  status (requested|confirmed|failed|completed), shipments_count, last_error
```

### 3.12 RTO and returns

```
rto_records [T]
  rto_number UQ(tenant_id, rto_number), order_id → orders, shipment_id → shipments UQ(tenant_id, shipment_id),
  reason_code (customer_unavailable|customer_refused|incorrect_address|delivery_failure|other), reason_text NULL,
  status (initiated|in_transit|delivered_to_warehouse|received|inspected|closed),
  initiated_at, delivered_to_warehouse_at, received_at, inspected_at, closed_at NULL,
  received_by → users NULL, inspection_id → inspections NULL,
  forward_charge, rto_charge, other_cost DECIMAL(15,2), total_cost GEN (forward_charge + rto_charge + other_cost), notes
  IX(tenant_id, status), IX(tenant_id, initiated_at)

rto_items [T]              -- the order lines and quantities coming back (from the RTO shipment's items)
  rto_record_id → rto_records, shipment_item_id → shipment_items, order_item_id → order_items,
  manufacturing_requirement_id → manufacturing_requirements NULL,   -- the requirement that produced/fulfilled the line, if any
  quantity INT UNSIGNED, quantity_received INT UNSIGNED DEFAULT 0
  CK (quantity_received <= quantity)
  UQ(tenant_id, rto_record_id, shipment_item_id)

returns [T]
  return_number UQ(tenant_id, return_number), order_id → orders, return_type (return|exchange),
  source (manual|shopify|portal), external_return_id NULL,
  status (requested|approved|rejected|pickup_scheduled|in_transit|received|inspected|completed|cancelled),
  refund_status (not_applicable|pending|partially_refunded|refunded|failed)   -- derived from refunds
  reason_code, customer_notes, internal_notes, rejection_reason NULL,
  requested_at, approved_at, received_at, completed_at NULL, approved_by → users NULL,
  inspection_id → inspections NULL, exchange_order_id → orders NULL, lock_version
  UQ(tenant_id, source, external_return_id)

return_items [T]
  return_id → returns, order_item_id → order_items,
  manufacturing_requirement_id → manufacturing_requirements NULL,   -- link to the original requirement, if any
  quantity INT UNSIGNED, quantity_received INT UNSIGNED DEFAULT 0,
  reason_code (damaged|wrong_product|size_issue|quality_issue|not_as_described|changed_mind|other),
  resolution (refund|exchange|store_credit|reject), exchange_variant_id → product_variants NULL,
  condition_received NULL, refund_amount DECIMAL(15,2) NULL
  -- Σ quantity per order_item over non-cancelled/non-rejected returns ≤ quantity_delivered (locked check on the order line)
```

### 3.13 Payments, refunds and settlement

```
payments [T]
  order_id            → orders
  payment_arrangement VARCHAR(24)    -- shopify_gateway_app|shopify_payments|razorpay_direct|cod|manual_bank|store_credit
  method              VARCHAR(16)    -- card|upi|netbanking|wallet|cod|bank_transfer|other
  gateway             VARCHAR(32)    NULL               -- razorpay|shopify_payments|NULL
  integration_id      → integrations NULL
  shopify_transaction_id VARCHAR(128) NULL
  gateway_payment_id  VARCHAR(96)    NULL               -- e.g. Razorpay payment id
  gateway_order_id    VARCHAR(96)    NULL
  amount              DECIMAL(15,2)                     -- expected/authorised amount
  amount_captured     DECIMAL(15,2)  DEFAULT 0
  amount_refunded     DECIMAL(15,2)  DEFAULT 0          -- cache: Σ succeeded refunds
  amount_refund_pending DECIMAL(15,2) DEFAULT 0         -- cache: Σ initiated/pending refunds
  currency            CHAR(3)
  status              VARCHAR(24)    -- pending|authorized|captured|partially_refunded|refunded|failed|voided
  settlement_status   VARCHAR(24)    -- not_applicable|unsettled|partially_settled|settled|discrepancy
  gateway_fee, gateway_tax DECIMAL(15,2) NULL
  amount_settled      DECIMAL(15,2)  DEFAULT 0
  authorized_at, captured_at, failed_at, settled_at NULL, failure_reason NULL
  CK (amount_refunded + amount_refund_pending <= amount_captured OR payment_arrangement = 'cod')
  UQ(tenant_id, gateway, gateway_payment_id), UQ(tenant_id, shopify_transaction_id)
  IX(tenant_id, order_id), IX(tenant_id, status), IX(tenant_id, settlement_status)

payment_transactions [T][AO]
  payment_id → payments, source (shopify|razorpay|courier|manual), kind (authorization|capture|sale|void|refund|chargeback|adjustment),
  external_transaction_id, amount, currency, status (pending|success|failure), occurred_at, raw JSON NULL
  UQ(tenant_id, source, external_transaction_id)

refunds [T]
  refund_number       UQ(tenant_id, refund_number)
  order_id            → orders
  return_id           → returns NULL
  payment_id          → payments NULL                    -- NULL for COD payouts / store credit
  payment_arrangement VARCHAR(24)                         -- copied from the payment (or 'cod')
  initiation_route    VARCHAR(24)    -- shopify|razorpay|manual_payout|store_credit (resolved by policy, §6.4)
  origin              VARCHAR(16)    -- erp|shopify_admin|razorpay_dashboard (refunds created outside the ERP are imported)
  amount              DECIMAL(15,2), shipping_amount DECIMAL(15,2) DEFAULT 0, currency
  reason_code         VARCHAR(32), reason_text VARCHAR(255) NULL
  status              VARCHAR(16)    -- requested|approved|rejected|queued|initiated|pending|succeeded|failed|cancelled
  shopify_refund_id   VARCHAR(128)   NULL
  gateway             VARCHAR(32)    NULL
  gateway_refund_id   VARCHAR(96)    NULL               -- e.g. Razorpay refund id
  manual_payout_reference VARCHAR(96) NULL               -- UTR / UPI ref for COD payouts
  shopify_status      VARCHAR(32)    NULL               -- last status seen on the Shopify refund transaction
  gateway_status      VARCHAR(32)    NULL               -- last status seen at the gateway (e.g. Razorpay pending|processed|failed)
  provider_status_raw VARCHAR(64)    NULL
  sync_state          VARCHAR(16)    -- not_synced|in_sync|awaiting_gateway|conflict
  last_synced_at      DATETIME(3)    NULL
  initiation_key      VARCHAR(96)    UQ(tenant_id, initiation_key)   -- refund:{id}:v{n}; sent as Shopify @idempotent key / Razorpay X-Refund-Idempotency + receipt
  reconciliation_status VARCHAR(16)  -- unmatched|matched|discrepancy
  requested_by, approved_by → users NULL
  requested_at, approved_at, initiated_at, confirmed_at, failed_at NULL, failure_reason NULL, lock_version
  CK (amount > 0)
  UQ(tenant_id, shopify_refund_id), UQ(tenant_id, gateway, gateway_refund_id)
  IX(tenant_id, order_id, status), IX(tenant_id, status, initiated_at)

refund_items [T]
  refund_id → refunds, order_item_id → order_items, quantity INT UNSIGNED, amount DECIMAL(15,2)
  UQ(tenant_id, refund_id, order_item_id)

refund_attempts [T][AO]
  refund_id → refunds, route, attempt_number, request_reference, http_status NULL, provider_reference NULL,
  outcome (accepted|rejected|timeout|error), error_code NULL, error_message NULL, attempted_at
  UQ(tenant_id, refund_id, attempt_number)

gateway_settlements [T]
  integration_id → integrations, external_settlement_id, amount (net credited), fees, tax, utr NULL,
  status (created|processed|failed), settled_at, reconciliation_status (pending|matched|partially_matched|discrepancy),
  bank_credit_status (awaiting_credit|credited|discrepancy)
  UQ(tenant_id, integration_id, external_settlement_id)

gateway_settlement_items [T]
  gateway_settlement_id → gateway_settlements, entity_type (payment|refund|adjustment|chargeback|transfer),
  external_entity_id, payment_id → payments NULL, refund_id → refunds NULL,
  amount, fee, tax, credit, debit DECIMAL(15,2), match_status (matched|unmatched|mismatch)
  UQ(tenant_id, gateway_settlement_id, entity_type, external_entity_id)
```

### 3.14 COD receivables, courier remittance and bank credits

**Owner decision A4 (2026-12-10):** delivery doesn't prove collection. Delivered, collected, remitted and credited are separate states, each set only from its own evidence. Where the courier exposes no data for a state, finance confirms it manually, with a reason, evidence and an audit record.

```
cod_receivables [T]       -- one per COD forward shipment
  shipment_id         → shipments  UQ(tenant_id, shipment_id)
  order_id            → orders
  payment_id          → payments
  integration_id      → integrations                     -- courier account
  expected_amount     DECIMAL(15,2)  -- COD to collect from the customer
  delivered_at        DATETIME(3)    NULL                -- from the shipment's delivered event (not evidence of collection)
  collected_amount    DECIMAL(15,2) DEFAULT 0            -- confirmed as collected by the courier
  collection_source   VARCHAR(24)    NULL                -- courier_api|courier_report|remittance_statement|manual
  collection_evidence_id → reconciliation_actions NULL   -- the manual confirmation or import that set it
  collected_at        DATETIME(3)    NULL
  remitted_amount     DECIMAL(15,2) DEFAULT 0            -- Σ matched remittance lines (gross for this AWB)
  deduction_amount    DECIMAL(15,2) DEFAULT 0            -- courier deductions netted against this AWB
  credited_amount     DECIMAL(15,2) DEFAULT 0            -- portion of remittances confirmed in the bank account
  pending_collection_amount DECIMAL(15,2) GEN (IF(status IN ('not_collected','written_off'), 0, expected_amount - collected_amount))
  pending_remittance_amount DECIMAL(15,2) GEN (collected_amount - remitted_amount - deduction_amount)
  status              VARCHAR(24)    -- awaiting_delivery|delivered|collected|partially_remitted|remitted|short_paid|credited|not_collected|written_off
  overdue_at          DATETIME(3)    NULL                -- delivered_at / collected_at + tenant overdue days
  CK (collected_amount <= expected_amount)
  CK (remitted_amount + deduction_amount <= collected_amount)
  CK (credited_amount <= remitted_amount)
  IX(tenant_id, status), IX(tenant_id, integration_id, status), IX(tenant_id, overdue_at)

cod_remittances [T]       -- one courier remittance (statement/API batch)
  integration_id → integrations, remittance_reference, utr NULL, remittance_date DATE,
  gross_amount, deductions, net_amount DECIMAL(15,2),
  source (api|file_import|manual), attachment_id → attachments NULL, file_sha256 CHAR(64) NULL,
  imported_by → users NULL,
  status (imported|matched|partially_matched|discrepancy), bank_credit_status (awaiting_credit|credited|discrepancy)
  CK (net_amount = gross_amount - deductions)
  UQ(tenant_id, integration_id, remittance_reference)

cod_remittance_lines [T]
  cod_remittance_id → cod_remittances, awb_number, cod_receivable_id → cod_receivables NULL,
  gross_amount, deduction_amount, net_amount DECIMAL(15,2), deduction_reason NULL,
  match_status (matched|unmatched|amount_mismatch|duplicate)
  UQ(tenant_id, cod_remittance_id, awb_number)
  -- a matched line is evidence of collection: if the receivable is still 'delivered', collected_amount is set
  --   from the line with collection_source = remittance_statement

bank_accounts [T][SD]
  name, bank_name, account_last4 CHAR(4), ifsc VARCHAR(11), currency, is_default,
  default_statement_format_id → bank_statement_formats NULL
  -- full account numbers are never stored

bank_statement_formats [T]     -- owner decision A5: CSV with configurable column mapping; more parsers later
  name, bank_name NULL, parser VARCHAR(24)   -- csv_mapped (pilot); later e.g. xlsx_mapped|mt940|camt053|bank_api
  parser_version SMALLINT UNSIGNED
  settings JSON   -- csv_mapped: delimiter, encoding, header_row, skip_footer_rows, date_format, decimal_separator,
                  --   columns {date, value_date, narration, reference, utr, debit, credit | amount + sign_rule, balance}
  is_active BOOL, created_by → users, UQ(tenant_id, name)

bank_statement_imports [T]
  bank_account_id → bank_accounts, bank_statement_format_id → bank_statement_formats,
  attachment_id → attachments, file_sha256 CHAR(64), period_start DATE NULL, period_end DATE NULL,
  rows_total, rows_imported, rows_duplicate, rows_skipped_debit, rows_error INT UNSIGNED,
  status (uploaded|parsed|imported|failed|rolled_back), error_report JSON NULL,
  imported_by → users, imported_at, rolled_back_by → users NULL, rolled_back_at NULL
  UQ(tenant_id, bank_account_id, file_sha256)                  -- the same file can't be imported twice

bank_credits [T]          -- money actually credited to the business account
  bank_account_id → bank_accounts, bank_statement_import_id → bank_statement_imports NULL,
  source_row_number INT UNSIGNED NULL,
  credited_on DATE, value_date DATE NULL, amount DECIMAL(15,2), utr VARCHAR(64) NULL, bank_reference VARCHAR(96) NULL,
  narration VARCHAR(512), running_balance DECIMAL(15,2) NULL,
  source (statement_import|manual), attachment_id → attachments NULL, entered_by → users NULL,
  fingerprint CHAR(64)      -- SHA-256 of account, date, amount, normalised UTR/reference, normalised narration,
                            --   and the occurrence number of identical rows within one statement
  allocated_amount DECIMAL(15,2) DEFAULT 0, status (unmatched|partially_matched|matched|ignored)
  possible_duplicate_of_id → bank_credits NULL                 -- same date + amount + UTR, different narration: held for review
  UQ(tenant_id, bank_account_id, fingerprint)                  -- overlapping statements don't create duplicates
  CK (amount > 0), CK (allocated_amount <= amount)

bank_credit_allocations [T]
  bank_credit_id → bank_credits, gateway_settlement_id → gateway_settlements NULL,
  cod_remittance_id → cod_remittances NULL, amount DECIMAL(15,2),
  matched_by (auto_utr|auto_amount_date|manual), matched_by_user → users NULL,
  status (active|reversed), reversed_by → users NULL, reversed_at NULL, reversal_reason NULL
  CK ((gateway_settlement_id IS NULL) <> (cod_remittance_id IS NULL))
  -- allocations are reversed, never deleted

reconciliation_actions [T][AO]   -- audit trail of every reconciliation decision (A4, A5)
  action VARCHAR(40)   -- cod_collection_confirmed|cod_not_collected|cod_written_off|remittance_line_matched|
                       --   bank_credit_matched|bank_credit_unmatched|bank_credit_ignored|bank_credit_manual_entry|
                       --   statement_imported|statement_rolled_back|duplicate_resolved|discrepancy_resolved
  subject_type, subject_id, amount DECIMAL(15,2) NULL, reason_code, notes TEXT NULL,
  evidence_attachment_id → attachments NULL,      -- required for manual COD confirmation and manual bank entries
  automated BOOL, actor_user_id → users NULL, occurred_at,
  before_values JSON NULL, after_values JSON NULL
  IX(tenant_id, subject_type, subject_id), IX(tenant_id, action, occurred_at)

reconciliation_runs [T]
  run_type (gateway_settlement|cod_remittance|bank_credit|refund|channel_vs_gateway), period_start, period_end,
  status, stats JSON, started_at, finished_at

reconciliation_discrepancies [T]
  reconciliation_run_id → reconciliation_runs,
  discrepancy_type (amount_mismatch|missing_in_gateway|missing_in_erp|duplicate|fee_mismatch|cod_collection_unconfirmed|
                    cod_remittance_overdue|short_remittance|unexplained_deduction|bank_credit_missing|possible_duplicate_bank_line|
                    refund_unconfirmed|refund_mismatch|refund_status_conflict),
  subject_type, subject_id, expected_amount NULL, actual_amount NULL, status (open|resolved|ignored),
  resolution_notes, resolved_by → users NULL, resolved_at NULL, resolution_action_id → reconciliation_actions NULL
  IX(tenant_id, status, discrepancy_type)

expenses [T][SD]   category, amount, currency, expense_date, vendor_id → vendors NULL, description
```

`cod_receivables.credited_amount` is allocated from each bank-credited remittance to its matched lines in proportion to their net amount (stored at match time; the residue goes to the largest line).

**Bank statement duplicate handling:** a file already imported for the account is rejected by `file_sha256`. Rows already present (overlapping periods) collide on `fingerprint` and are counted as `rows_duplicate`. Rows matching an existing credit on date, amount and UTR but with different narration are imported with `possible_duplicate_of_id` set, excluded from automatic matching, and raised as a `possible_duplicate_bank_line` discrepancy for finance. Debit rows are skipped (counted). An import can be rolled back only while none of its credits is allocated. Every import, rollback, manual entry and match writes `reconciliation_actions`.

### 3.15 Reporting

```
daily_metrics [T]          -- derived, recomputable; never edited
  metric_date, channel_key ('all' or sales_channel id), orders_count, cancelled_count, units_sold,
  gross_sales, discounts, net_sales, tax_collected, shipping_revenue, refunds_succeeded_amount,
  prepaid_captured_amount, cod_delivered_amount, cod_collected_amount, cod_remitted_amount, cod_credited_amount,
  gateway_settled_amount, gateway_fees, manufacturing_cost, shipping_cost,
  delivered_count, rto_count, returns_count, computed_at
  UQ(tenant_id, metric_date, channel_key)

report_exports [T]   report_type, filters JSON, format (csv|xlsx|pdf), status, attachment_id → attachments NULL,
                     row_count, requested_by → users, error, completed_at, expires_at
```

### 3.16 RTO / return impact on production

When an order enters RTO or return, the ERP records a **production impact** per affected order line. It links the RTO/return to the order line, its requirement, the sheet lines and the batch allocations producing it. Only the affected quantity is held, released or flagged. The workflow is in [workflows.md](workflows.md) §8.1.

```
production_impacts [T]
  impact_number       VARCHAR(32)    UQ(tenant_id, impact_number)       -- PIM-000123
  source_type         VARCHAR(8)     -- rto|return
  rto_record_id       → rto_records NULL
  return_id           → returns NULL
  order_id            → orders
  order_item_id       → order_items
  manufacturing_requirement_id → manufacturing_requirements NULL     -- NULL if the line never needed production
  trigger_quantity    INT UNSIGNED   -- units of this line on the RTO shipment / return (0 = sibling line of an RTO order)
  open_quantity       INT UNSIGNED   -- net_quantity − quantity_shipped at detection (units not yet dispatched)
  affected_quantity   INT UNSIGNED   -- part of the open quantity treated as at risk (scope rules, workflows §8.1)
  -- where the affected quantity sat at detection (sums to affected_quantity)
  qty_unplanned       INT UNSIGNED   -- not allocated to any batch → held from planning
  qty_unstarted_batch INT UNSIGNED   -- allocated to batches not yet sent to the manufacturer → released automatically
  qty_in_production   INT UNSIGNED   -- allocated to sent / in-production batches → owner/planner action required
  qty_reserved_stock  INT UNSIGNED   -- finished goods reserved for the line, not dispatched → reservation kept until decision
  qty_backorder       INT UNSIGNED   -- awaiting stock (no production)
  impact_level        VARCHAR(16)    -- informational|held|action_required
  status              VARCHAR(16)    -- open|action_required|resolved|dismissed
  resolution          VARCHAR(24)    NULL  -- resume|cancel_open_quantity|partial (see impact allocations)|not_applicable
  resolution_quantity INT UNSIGNED   NULL  -- quantity cancelled on the order line by the decision
  decided_by          → users NULL, decided_at DATETIME(3) NULL, decision_notes TEXT NULL
  detected_at         DATETIME(3), resolved_at DATETIME(3) NULL
  detected_by         VARCHAR(16)    -- event|sheet_generation|integrity_job|manual
  CK ((rto_record_id IS NULL) <> (return_id IS NULL))
  CK ((source_type = 'rto') = (rto_record_id IS NOT NULL))
  CK (affected_quantity <= open_quantity)
  CK (qty_unplanned + qty_unstarted_batch + qty_in_production + qty_reserved_stock + qty_backorder = affected_quantity)
  UQ(tenant_id, rto_record_id, order_item_id), UQ(tenant_id, return_id, order_item_id)    -- one impact per source × line
  IX(tenant_id, status, impact_level), IX(tenant_id, manufacturing_requirement_id, status), IX(tenant_id, order_id)

production_impact_allocations [T]   -- per batch allocation touched by an impact (the manufacturer-facing part)
  production_impact_id     → production_impacts
  production_allocation_id → production_allocations
  production_batch_id      → production_batches
  production_batch_item_id → production_batch_items
  manufacturer_id          → manufacturers NULL     -- assignment at detection (batch_manufacturer_assignments)
  affected_quantity        INT UNSIGNED
  batch_status_at_detection VARCHAR(24)
  stage_snapshot           JSON      -- batch item stage matrix at detection (received/completed/pending… per stage)
  furthest_stage_code      VARCHAR(32) NULL         -- most advanced stage holding units of this item
  action_status            VARCHAR(24)  -- auto_released|pending_decision|continue_for_order|continue_as_stock|
                                        -- reduce_batch|stop_requested|stopped|completed
  decided_by → users NULL, decided_at NULL, decision_notes NULL
  manufacturer_acknowledged_by → users NULL, manufacturer_acknowledged_at NULL, manufacturer_note TEXT NULL
  UQ(tenant_id, production_impact_id, production_allocation_id)
  IX(tenant_id, production_batch_id, action_status), IX(tenant_id, manufacturer_id, action_status)

production_impact_actions [T][AO]   -- audit trail of everything done because of an impact
  production_impact_id → production_impacts, production_impact_allocation_id → production_impact_allocations NULL,
  action VARCHAR(32)   -- detected|quantity_held|hold_released|allocation_auto_released|reservation_kept|reservation_released|
                       -- decision_recorded|order_line_reduced|allocation_released|batch_item_reduced|stop_requested|
                       -- manufacturer_notified|manufacturer_acknowledged|shown_on_sheet|dismissed|resolved
  quantity INT UNSIGNED NULL, related_type VARCHAR(48) NULL, related_id BIGINT UNSIGNED NULL,  -- e.g. production_sheet, inventory_movement
  actor_type (employee|manufacturer_user|system), actor_user_id → users NULL, notes TEXT NULL,
  before_values JSON NULL, after_values JSON NULL, occurred_at
  IX(tenant_id, production_impact_id, occurred_at)
```

**Order-line traceability view** `v_order_line_trace` (read-only SQL view, tenant-filtered like every query). One row per order line and production path. It joins `order_items` → `manufacturing_requirements` (Shopify order/line IDs, variant, size, colour, design, original quantity) → `production_sheet_line_requirements` / `production_sheet_lines` / `production_sheets` → `production_allocations` → `production_batch_items` / `production_batches` → `batch_manufacturer_assignments` → `goods_receipt_items` → `shipment_items` / `shipments` → `rto_items` / `rto_records` and `return_items` / `returns` → `production_impacts` → `returned_stock_lots` → `inspection_items` → `inventory_movements` → **reuse**: `inventory_reservations.returned_stock_lot_id` → the new order line it was reserved for → its shipment. The Owner/Admin order-line page and the trace export are built on it.

**Rules enforced in the schema and services**

- Only the affected quantity of the affected lines is touched. `quantity_held` is bounded by the requirement CHECK, and impacts never change shipped quantities or other orders' requirements.
- Holding, releasing, reallocating and cancelling all go through the existing requirement/allocation actions under row locks (lock order §6.5: order → order items → requirements → batch items → item stages). Batches are never deleted or cancelled by an impact. In-production allocations change only through a recorded decision.
- Returned/RTO units are received into **quarantine**. Only inspection outcome `restock` moves them to sellable `on_hand` (`inspection_items` → `inventory_movements`). They are never reserved automatically for `make_to_order` requirements (owner decision, 2026-12-10).

---

## 4. Tenant Settings (`tenants.settings`, validated JSON)

| Key                                | Default                                     | Purpose                                                                                                                                                                                                                                                                                                                                                                                                    |
| ---------------------------------- | ------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `default_fulfillment_strategy`     | `stock_first`                               | Default for new products (`make_to_order` / `make_to_stock` / `stock_first`).                                                                                                                                                                                                                                                                                                                              |
| `default_requires_production`      | `true`                                      | Default for new products.                                                                                                                                                                                                                                                                                                                                                                                  |
| `inventory_deduct_on`              | `dispatch`                                  | Consume reservations at courier pickup (`dispatch`) or at `pack`.                                                                                                                                                                                                                                                                                                                                          |
| `cod_verification_required`        | `true`                                      | COD lines stay `on_hold` until verified.                                                                                                                                                                                                                                                                                                                                                                   |
| `cancellation_window_minutes`      | `60`                                        | Requirements younger than this aren't put on a sheet.                                                                                                                                                                                                                                                                                                                                                      |
| `sheet_cutoff_time` / `sheet_days` | `18:00` / Mon–Sat                           | Daily sheet schedule (tenant timezone).                                                                                                                                                                                                                                                                                                                                                                    |
| `sheet_auto_approve`               | `false`                                     | Manual approval required.                                                                                                                                                                                                                                                                                                                                                                                  |
| `reallocate_released_wip`          | `true`                                      | Released WIP (short close, cancellation, RTO/return decision) is reassigned automatically to unplanned demand **only on an exact match** of product, variant, size, colour, design and production specification (`spec_hash`), and only when neither side is customer-specific. Customer-specific or personalised units need Owner/Admin approval (`production_reallocation_requests`). Owner decision A8. |
| `restock_serves_backlog`           | `true`                                      | Restocked (inspected, sellable) units are allocated to backorders and stock-first requirements (FIFO); never to make-to-order requirements.                                                                                                                                                                                                                                                                |
| `returned_pending_defers_planning` | `false`                                     | If true, unplanned demand matching a returned-stock lot that is expected or awaiting inspection is deferred from planning for up to `returned_pending_defer_hours` (default 48) instead of being produced.                                                                                                                                                                                                 |
| `rto_impact_scope`                 | `order_open_quantity`                       | RTO affects the open quantity of every line of the order (`order_open_quantity`) or only of the lines on the RTO shipment (`rto_lines`).                                                                                                                                                                                                                                                                   |
| `return_impact_scope`              | `returned_lines`                            | A return affects the open quantity of the returned lines (`returned_lines`) or flags only (`flag_only`).                                                                                                                                                                                                                                                                                                   |
| `impact_auto_release_unstarted`    | `true`                                      | Allocations in batches not yet sent to the manufacturer are released automatically.                                                                                                                                                                                                                                                                                                                        |
| `impact_decision_alert_hours`      | `24`                                        | Alert when an action-required impact has no decision after N hours.                                                                                                                                                                                                                                                                                                                                        |
| `refund_timing`                    | `after_inspection`                          | `on_approval` / `on_pickup` / `after_inspection`.                                                                                                                                                                                                                                                                                                                                                          |
| `refund_approval_threshold`        | `5000.00`                                   | Finance approval above this amount.                                                                                                                                                                                                                                                                                                                                                                        |
| `cod_remittance_overdue_days`      | `10`                                        | Overdue alert after collection is confirmed.                                                                                                                                                                                                                                                                                                                                                               |
| `cod_collection_unconfirmed_days`  | `3`                                         | Delivered COD with no collection evidence after N days raises a `cod_collection_unconfirmed` discrepancy. Delivery is never treated as collection.                                                                                                                                                                                                                                                         |
| `qc_approval_permission`           | `production.qc.approve`                     | Permission required to approve quality-gate stages (fixed; staff-only).                                                                                                                                                                                                                                                                                                                                    |
| `variant_option_mapping`           | `{size:["Size"], color:["Color","Colour"]}` | Shopify option names → size/colour.                                                                                                                                                                                                                                                                                                                                                                        |

---

## 5. Status Models (state machines)

Illegal transitions are rejected in code and logged. Every transition writes `status_transitions`.

| Entity.field                                  | Allowed transitions                                                                                                                                                                                                                                                                                                                                                                                                                                                                        |
| --------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `orders.status`                               | `pending_confirmation → confirmed / on_hold / cancelled`; `on_hold → confirmed / cancelled`; `confirmed → on_hold / cancelled / completed`.                                                                                                                                                                                                                                                                                                                                                |
| `manufacturing_requirements.status`           | Derived from quantities: `awaiting_planning` (allocated = 0) → `partially_planned` (0 < allocated < to_produce) → `planned` → `in_production` (stage activity) → `partially_received` → `fulfilled` (received = to_produce); any → `on_hold` / `cancelled` (to_produce = 0 after reductions).                                                                                                                                                                                              |
| `production_batches.status`                   | `draft → approved → sent → in_production → partially_received → completed`; `in_production / partially_received → short_closed` (remaining WIP released, reason required); non-terminal ↔ `on_hold`; `draft / approved → cancelled`.                                                                                                                                                                                                                                                       |
| `production_batch_stages.status`              | `pending → in_progress → completed` (all item stages have pending = 0, rework = 0, awaiting_transfer = 0); `pending → skipped` (optional stage only, before any receipt).                                                                                                                                                                                                                                                                                                                  |
| `qc_inspections.status`                       | `submitted → approved / returned`; `returned → submitted` (resubmission); `submitted → cancelled`. `approved` requires a staff user holding `production.qc.approve`; the approver can't be a manufacturer user.                                                                                                                                                                                                                                                                            |
| `inventory_reservations.status`               | `active → partially_consumed → consumed`; `active / partially_consumed → released`.                                                                                                                                                                                                                                                                                                                                                                                                        |
| `shipments.status`                            | `draft → packed → booking → booked → pickup_scheduled → picked_up → in_transit → out_for_delivery → delivered`; `in_transit / out_for_delivery → ndr → out_for_delivery / rto_initiated`; `rto_initiated → rto_in_transit → rto_delivered`; `draft / packed / booked / pickup_scheduled → cancelled`; `* → lost / damaged`. Carrier events never move a shipment backwards (rank guard).                                                                                                   |
| `payments.status`                             | `pending → authorized → captured`; `pending / authorized → failed / voided`; `captured → partially_refunded → refunded` (only on **succeeded** refunds). COD: stays `pending` until `cod_receivables.status = credited`, then `captured`.                                                                                                                                                                                                                                                  |
| `refunds.status`                              | `requested → approved / rejected`; `approved → queued → initiated → pending → succeeded / failed`; `initiated → succeeded / failed`; `failed → queued` (retry with a new `initiation_key` version only after the provider confirms no refund exists); `requested / approved → cancelled`. Imported refunds (created outside the ERP) start at `initiated`, `pending` or `succeeded`, as reported.                                                                                          |
| `refunds.sync_state`                          | `not_synced → in_sync` (Shopify and, where applicable, gateway statuses agree with `status`); `→ awaiting_gateway` (Shopify succeeded, gateway confirmation not yet seen); `→ conflict` (providers disagree; raises `refund_status_conflict`).                                                                                                                                                                                                                                             |
| `cod_receivables.status`                      | `awaiting_delivery → delivered` (shipment delivered; **not** collection) `→ collected` (courier API/report, matched remittance line, or manual confirmation with evidence) `→ partially_remitted → remitted → credited`; `remitted → short_paid`; `awaiting_delivery / delivered → not_collected` (RTO, cancelled, lost, courier confirms non-collection); `delivered / collected / short_paid → written_off` (finance, audited). Every manual transition writes `reconciliation_actions`. |
| `rto_records.status`                          | `initiated → in_transit → delivered_to_warehouse → received → inspected → closed`.                                                                                                                                                                                                                                                                                                                                                                                                         |
| `production_impacts.status`                   | `open` (informational or held) `→ action_required` (in-production quantity) `→ resolved` (every impact allocation decided and every hold resolved); `open / action_required → dismissed` (return rejected or cancelled before receipt: holds released automatically); `held` quantity returns to planning on `resume`. Every change writes `production_impact_actions`.                                                                                                                    |
| `production_impact_allocations.action_status` | `pending_decision → continue_for_order / continue_as_stock / reduce_batch / stop_requested`; `stop_requested → stopped` (manufacturer acknowledged, stage outcomes recorded) `→ completed`; `auto_released` is terminal.                                                                                                                                                                                                                                                                   |
| `production_reallocation_requests.status`     | `pending → approved / rejected / cancelled`; `pending → expired` (released units received or scrapped first). Approval requires `production.reallocation.approve` (Owner/Admin, staff-only) and re-checks capacity and demand under row locks.                                                                                                                                                                                                                                             |
| `returned_stock_lots.status`                  | `expected` (RTO initiated / return approved) `→ received` (parcel scanned into quarantine) `→ inspecting → usable` (some units restocked) `→ partially_allocated → allocated`; `→ closed` when no usable units remain (all damaged, scrapped, returned to manufacturer or allocated). A lot of a rejected/cancelled return before receipt is closed with `expected_qty` reduced to 0.                                                                                                      |
| `returns.status`                              | `requested → approved / rejected`; `approved → pickup_scheduled → in_transit → received → inspected → completed`; `requested / approved → cancelled`.                                                                                                                                                                                                                                                                                                                                      |
| `webhook_events.status`                       | `received → processing → processed / ignored`; `processing → failed → processing` (retry) `→ dead` (attempts exhausted); `dead → received` (manual replay, audited).                                                                                                                                                                                                                                                                                                                       |

---

## 6. Integrity, Idempotency and Concurrency

### 6.1 Guarantees

| Risk                                                 | Guard                                                                                                                                                                                                                                |
| ---------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Cross-tenant reference                               | Composite FKs on every tenant relationship; FK targets are full unique keys `(tenant_id, id)`, as MySQL 8.4 requires by default (`restrict_fk_on_non_standard_key`).                                                                 |
| Duplicate order                                      | `UQ(tenant_id, sales_channel_id, external_order_id)` + upsert under a per-order lock.                                                                                                                                                |
| Duplicate webhook                                    | `UQ(tenant_id, integration_id, provider, dedupe_key)` with provider-documented keys (§6.2) + business-level keys (§6.3).                                                                                                             |
| Stale / out-of-order event                           | `external_updated_at` comparison; shipment status rank guard.                                                                                                                                                                        |
| Duplicate requirement                                | `UQ(tenant_id, order_item_id)`.                                                                                                                                                                                                      |
| Requirement planned twice                            | Row lock + `CK quantity_allocated <= quantity_to_produce`; one live daily sheet per date (§3.7).                                                                                                                                     |
| RTO/return units manufactured unnecessarily          | Open impact holds unplanned quantity (`quantity_held`, excluded from sheets and approval); unsent allocations released; in-production quantity flagged for a decision (§3.16).                                                       |
| Whole requirement cancelled for a partial RTO/return | Impacts carry per-line affected quantities; holds/cancellations are quantity-bounded by CHECKs.                                                                                                                                      |
| Batch over-allocation                                | Batch item row lock; Σ active allocations ≤ planned_qty checked in the transaction.                                                                                                                                                  |
| Wrong item reassigned                                | Automatic reallocation only when product, variant, size, colour, design and `spec_hash` all match and neither side is customer-specific; otherwise an approval request (A8).                                                         |
| Stage quantity inconsistency                         | Per-row CKs on `production_item_stages`; transfers update both stages in one transaction; counters rebuilt from events nightly.                                                                                                      |
| Rejected/rework counted as stock                     | Only last-stage `transferred_qty` (via goods receipt) creates stock; transfer ≤ completed.                                                                                                                                           |
| Overselling                                          | `stock_levels` row lock + `CK reserved <= on_hand`; reservation created in the same transaction.                                                                                                                                     |
| Returned stock allocated twice                       | `returned_stock_lots` row lock + `CK allocated_qty + adjusted_qty <= restocked_qty`, taken in the same transaction as the `stock_levels` lock and the reservation (lock order: stock levels → lots, ascending id).                   |
| Damaged / uninspected returned units allocated       | Only `restocked_qty` (inspection outcome `restock`) is usable; `usable_available_qty` excludes pending, damaged, scrapped and returned-to-manufacturer units; damaged units sit in the `damaged` bucket, which is never allocatable. |
| Duplicate stock movement                             | `UQ(tenant_id, idempotency_key)` on `inventory_movements`.                                                                                                                                                                           |
| Duplicate AWB                                        | `booking_idempotency_key`; check-before-create via carrier reference; `UQ(tenant_id, provider_code, awb_number)`.                                                                                                                    |
| Duplicate tracking event                             | `UQ(tenant_id, shipment_id, event_hash)`.                                                                                                                                                                                            |
| Duplicate refund                                     | Single initiation route per arrangement (§6.4); `initiation_key` UQ; refundable amount checked under the payment row lock; provider IDs unique; refunds created outside the ERP are matched before insert.                           |
| Duplicate remittance / bank line                     | `UQ` on remittance reference; bank statement `file_sha256` per account; row `fingerprint` per account; possible duplicates held for review (§3.14).                                                                                  |
| Over-remittance / over-credit                        | `cod_receivables` CKs; `bank_credits.allocated_amount <= amount`.                                                                                                                                                                    |
| Concurrent edits                                     | `lock_version` on orders, batches, returns, refunds.                                                                                                                                                                                 |

### 6.2 Webhook event identity

Each provider's own duplicate-detection guidance decides the `dedupe_key`. The provider's event identifier for correlating deliveries is stored separately in `provider_event_id`. Uniqueness is **scoped to the integration**: `(tenant_id, integration_id, provider, dedupe_key)`. Two tenants or two integrations can never collide, even if a provider reuses identifiers across accounts. Signature-invalid requests are **never** written to `webhook_events`, because a forged request could otherwise pre-register an identifier and block the genuine event; they go to `webhook_rejections`.

| Provider                 | `dedupe_key`                                                                                                                                                                                                                 | `provider_event_id` (correlation)                                                                                             | Verification status                                                                                                                                                                                                                                                                                                                                  |
| ------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Shopify (HTTPS delivery) | `X-Shopify-Webhook-Id`: documented as a unique key per delivery, "use to identify and deduplicate individual deliveries"                                                                                                     | `X-Shopify-Event-Id`: shared by all deliveries produced by the same merchant action (e.g. several subscriptions to one topic) | **Verified** against shopify.dev on 2026-12-10 (integration design §11, V-S1). Still **pending**: confirmation that a retried delivery keeps the same `X-Shopify-Webhook-Id` (implied, not stated); to be confirmed by a forced-retry test in the dev store. Until then, the business-level keys (§6.3) are the guard against a changed ID on retry. |
| Razorpay                 | `x-razorpay-event-id`: documented as "unique per event" for identifying duplicates                                                                                                                                           | Same value                                                                                                                    | **Verified** against razorpay.com/docs on 2026-12-10 (V-R1).                                                                                                                                                                                                                                                                                         |
| Blue Dart                | **Pending.** No public documentation; push webhooks are not known to exist. Tracking is polled, so tracking dedupe uses `shipment_tracking_events.event_hash`.                                                               | —                                                                                                                             | Pending (V-B1).                                                                                                                                                                                                                                                                                                                                      |
| Other couriers           | Per adapter, from that provider's official docs; if a provider has no event ID, a derived key: SHA-256 over normalised topic, AWB, status code, event time and location (never the raw body). `dedupe_key_source = derived`. | —                                                                                                                             | Per adapter, recorded in integration design §11 before the adapter is built.                                                                                                                                                                                                                                                                         |

Provider identifiers are recorded in `dedupe_key_source` as the header name (e.g. `x-shopify-webhook-id`), so a later change in provider guidance can be applied without ambiguity about older rows.

### 6.3 Two levels of idempotency

1. **Event level:** an insert colliding on the unique key increments `duplicate_count` and acknowledges `200` without processing.
2. **Business level:** each handler's effect is itself idempotent, through unique keys on the records it creates (orders, shipments, tracking events, payment transactions, refunds, inventory movements). So even a replayed event, or the same fact arriving through two paths (webhook plus reconciliation poll), can't create a duplicate.

Processing claims a lease atomically:

```sql
UPDATE webhook_events
   SET status = 'processing', locked_until = NOW(3) + INTERVAL 5 MINUTE, attempts = attempts + 1
 WHERE id = ? AND status IN ('received','failed')
   AND (locked_until IS NULL OR locked_until < NOW(3));   -- 0 rows ⇒ another worker owns it
```

The handler's business writes and the `processed` status update are committed in **one transaction**.

### 6.4 Refund initiation routes (one authoritative route per arrangement)

| `payment_arrangement`                                                      | Authoritative initiation route                                                                                                                                                   | Confirmation sources                                                                                                                                                                                                                    |
| -------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `shopify_gateway_app` (Razorpay installed as a Shopify payment app; pilot) | **Shopify Admin GraphQL `refundCreate`** with `@idempotent` key = `initiation_key` (verified). The ERP never calls Razorpay's refund API for these payments (owner decision A2). | Shopify refund/transaction status; Razorpay refund fetch, `refund.*` webhooks and settlement recon rows (whether app-initiated refunds emit them is **pending V-R5**); status kept in `shopify_status`, `gateway_status`, `sync_state`. |
| `shopify_payments`                                                         | Shopify Admin API                                                                                                                                                                | Shopify                                                                                                                                                                                                                                 |
| `razorpay_direct` (ERP-initiated payment links, future)                    | Razorpay Refunds API with `X-Refund-Idempotency` + `receipt` = `initiation_key` (verified)                                                                                       | Razorpay webhooks + fetch                                                                                                                                                                                                               |
| `cod`                                                                      | `manual_payout` (bank/UPI by finance, reference recorded) or `store_credit`                                                                                                      | Finance confirmation with UTR; bank statement                                                                                                                                                                                           |
| `manual_bank`                                                              | `manual_payout`                                                                                                                                                                  | Finance confirmation                                                                                                                                                                                                                    |

Refunds created **outside** the ERP (Shopify admin, Razorpay dashboard) arrive by webhook or reconciliation. They are matched to an existing ERP refund by provider ID or `initiation_key` reference, or imported with `origin` set. Either way they are counted once.

### 6.5 Transactions and isolation

- MySQL runs at **READ COMMITTED**, set per session by the application (`config/database.php` `isolation_level`, plus `time_zone` +00:00), so it holds on any server, including managed MySQL. Docker and CI also start `mysqld` with the same flags, and a Pest test checks the session settings: fewer gap locks and deadlocks, with correctness provided by explicit `FOR UPDATE` row locks and unique keys rather than by isolation level.
- Lock order for multi-row operations: tenant sequence → order → order items → requirements → batch items → item stages → stock levels → returned-stock lots → payments/refunds, each set in ascending `id`.
- External API calls never happen inside a DB transaction. Pattern: commit intent (`refunds.status = queued`, `shipments.booking_state = requested`) → queued job calls the provider → commit the result. A scheduled **sweeper** re-dispatches records stuck in `queued`/`requested` (outbox-lite), so a lost queue message can't strand an operation.

---

## 7. Integrity Verification (nightly + on demand)

| Check                    | Assertion                                                                                                                                                                                                           |
| ------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Stock ledger             | Σ `inventory_movements.quantity` per (stock_item, warehouse, bucket) = `stock_levels` bucket; latest `balance_after` = bucket.                                                                                      |
| Reservations             | Σ `inventory_reservations.active_quantity` per (stock_item, warehouse) = `stock_levels.reserved`.                                                                                                                   |
| Returned-stock lots      | Σ `usable_available_qty` per (stock_item, warehouse) ≤ `stock_levels.available`; `allocated_qty` = Σ reservations with that lot; received/restocked/damaged quantities = Σ matching inspection items and movements. |
| Order line decomposition | §3.6 identity holds for every open line.                                                                                                                                                                            |
| Requirements             | `quantity_allocated` = Σ active+fulfilled allocation quantity; `quantity_received` = Σ allocation received_quantity.                                                                                                |
| Impacts                  | Σ open impact `qty_unplanned` held per requirement = `quantity_held`; `open_impact_count` matches; every RTO/return line with open quantity has an impact (missing ones are created and alerted).                   |
| Batch capacity           | Σ active allocation quantity per batch item ≤ planned_qty.                                                                                                                                                          |
| Stage counters           | Rebuilt from `production_stage_events` = stored counters; stage n `received_qty` = stage n−1 `transferred_qty`; last stage `transferred_qty` = Σ goods receipt quantities for the item.                             |
| Payments                 | `amount_refunded` = Σ succeeded refunds; `amount_refund_pending` = Σ initiated/pending refunds.                                                                                                                     |
| COD                      | `remitted_amount` = Σ matched remittance lines; `credited_amount` ≤ credited remittances.                                                                                                                           |
| Summaries                | Order summary statuses recomputed = stored.                                                                                                                                                                         |

Any mismatch raises an alert and a `reconciliation_discrepancies` / ops record. Nothing is auto-corrected without an audited action.

---

## 8. Schema Review Notes (MySQL 8.4 compatibility)

| Topic                  | Decision                                                                                                                                                                                                                                                                                                                                       |
| ---------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Generated columns      | `STORED`, deterministic expressions only, referencing earlier columns. Differences are **signed** `INT`/`DECIMAL` so a transient invalid write fails the CHECK clearly instead of raising an unsigned overflow.                                                                                                                                |
| CHECK constraints      | Enforced since 8.0.16. Only reference columns of the same row; cross-row rules (Σ allocations, stage-to-stage equality) are enforced under row locks and verified by §7. No CHECK uses a column with an FK referential action (MySQL forbids it; we only use RESTRICT).                                                                        |
| Unique keys with NULLs | MySQL allows multiple NULLs, which is relied on deliberately (`external_order_id` for manual orders, `order_item_id` for replenishment requirements). Where "at most one" must hold for a conditional subset, a generated key column is used (`live_daily_key`, `active_account_key`, `current_key`).                                          |
| FK targets             | Always a full PK or UNIQUE key (8.4 default `restrict_fk_on_non_standard_key=ON`).                                                                                                                                                                                                                                                             |
| Circular references    | `orders ↔ returns` (`returns.exchange_order_id`) and `production_sheets ↔ manufacturing_requirements` (`first_sheet_id`) are nullable back-references. Migrations create the referenced table first and add the back-reference FK in a later migration. No other cycles exist.                                                                 |
| Partitioning           | **Not used** for tables needing unique keys or FKs (MySQL requires the partition key in every unique key and forbids FKs). High-volume append-only tables (`api_call_logs`, `webhook_events` payloads, `shipment_tracking_events.raw`) are controlled by retention purges and archival. This corrects revision 1, which proposed partitioning. |
| Indexes                | Every FK column has an index starting with `tenant_id` (created automatically by the composite FK if not declared). List screens use `(tenant_id, status, date)` composites.                                                                                                                                                                   |
| Charset/time           | `utf8mb4_0900_ai_ci`, UTC session time zone, `STRICT_TRANS_TABLES` + `ONLY_FULL_GROUP_BY`.                                                                                                                                                                                                                                                     |

---

## 9. Diagram Verification

All Mermaid diagrams in this document (§2.1–§2.9) were parsed and rendered with Mermaid 11 in a headless browser on 2026-12-10, with no errors. Relationship names match the tables and FK columns in §3. Re-run the check whenever a diagram changes; automating it in CI is part of the CI pipeline task in [roadmap.md](roadmap.md) milestone 2.0.

---

## 10. Data Retention

| Data                                                                                                                     | Retention                                                                                                 |
| ------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------- |
| Orders, payments, refunds, settlements, remittances, bank credits, invoices, stock ledger, production events, audit logs | ≥ 8 years (Indian GST / Companies Act; confirm with the business's CA)                                    |
| Webhook payloads                                                                                                         | 90 days (row metadata kept; `payload` set to NULL)                                                        |
| Webhook rejections, API call logs                                                                                        | 30 days                                                                                                   |
| Report export files                                                                                                      | 7 days (signed URLs expire after 10 minutes)                                                              |
| Customer PII after an erasure request                                                                                    | Redacted in place (`erased_at`); financial records kept with pseudonymised identity                       |
| Tenant offboarding                                                                                                       | Export package provided; deletion after the contractual period, except legally retained financial records |
