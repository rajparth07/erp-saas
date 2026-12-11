# System Architecture

> Status: **Revision 2 approved by the owner on 2026-12-10.** Revision 1 was approved on 2026-12-10. No ERP business-module code exists yet.
> Revision 2 adds: three tenant portals plus a separate platform admin interface (§5.4, owner decision A1), QC approval permissions (§6.2), revised module/status ownership (§4), automations for fulfilment strategies, backlog planning, refunds and COD (§8), expanded tests (§12) and ADR-11 to ADR-18, and RTO/return impact on production (§4, §8, §12).
> Related: [database-design.md](database-design.md) · [integration-design.md](integration-design.md) · [workflows.md](workflows.md) · [roadmap.md](roadmap.md) · [risks-and-decisions.md](risks-and-decisions.md)

---

## 1. Architectural Summary

The platform is a **multi-tenant, event-driven modular monolith** built on Laravel, with a React + TypeScript front end delivered through Inertia.js, MySQL 8 as the system of record, and Redis for queues, cache, locks and rate limiting.

Key characteristics:

| Concern          | Decision                                                                                                                                                                                                                                                             |
| ---------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Deployment shape | Modular monolith (one codebase, strict internal module boundaries). Split into services only if a module proves it needs independent scaling.                                                                                                                        |
| Tenancy          | Single database, shared schema, `tenant_id` on every tenant-owned row, enforced at **four** layers: route middleware, Eloquent global scope, authorization policies, and **composite foreign keys** in MySQL.                                                        |
| Front end        | Inertia.js 3 + React 19 + TypeScript + Tailwind CSS 4 + shadcn/ui, scaffolded from the official Laravel React starter kit. One rendering architecture for the three tenant portals (Owner/Admin, Manufacturer, Warehouse/Dispatch) and the platform admin interface. |
| External APIs    | Versioned REST API (`/api/v1`) authenticated with Sanctum tokens, for future mobile apps, partners and the manufacturer app. Webhook receivers on a dedicated, CSRF-exempt route group.                                                                              |
| Integrations     | Provider adapters behind domain contracts (`CommerceChannel`, `ShippingCarrier`, `PaymentGateway`). Every outbound call is queued; every inbound event is stored before processing.                                                                                  |
| Async work       | Laravel Queues on Redis, supervised by Horizon; domain events dispatched **after commit**.                                                                                                                                                                           |
| Statuses         | Order, production, inventory, shipment, payment, settlement, COD, return and refund statuses are separate fields owned by separate modules. Order-level summaries are derived; no module writes another module's status.                                             |
| Money            | `DECIMAL(15,2)` + ISO currency code. Never floats.                                                                                                                                                                                                                   |
| Time             | Stored in UTC; business-day boundaries (daily production sheet, reports) computed in the tenant's timezone.                                                                                                                                                          |
| Files            | S3-compatible object storage, private buckets, short-lived signed URLs.                                                                                                                                                                                              |

---

## 2. Recommended Final Technology Stack

| Layer                 | Choice                                                                                                                                                       | Notes / rationale                                                                                                                                                                                                               |
| --------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Language              | PHP 8.4 (8.3 minimum)                                                                                                                                        | Typed properties, enums, readonly classes used heavily for status models and DTOs.                                                                                                                                              |
| Framework             | Laravel 13.x (confirmed latest stable at Phase 2 start)                                                                                                      |                                                                                                                                                                                                                                 |
| Front-end bridge      | **Inertia.js 3** (the version shipped by the Laravel 13 React starter kit)                                                                                   | Chosen over a separate SPA: session auth with CSRF, server-side routing and authorization, no duplicated API layer for every screen, thin controllers. Partial reloads, deferred props and polling cover the dashboard's needs. |
| UI                    | React 19, TypeScript (strict), Tailwind CSS 4, shadcn/ui (Radix primitives), lucide-react icons                                                              |                                                                                                                                                                                                                                 |
| Tables                | TanStack Table (server-side pagination/sort/filter)                                                                                                          |                                                                                                                                                                                                                                 |
| Charts                | Recharts via shadcn/ui chart components                                                                                                                      |                                                                                                                                                                                                                                 |
| Typed routes          | Laravel Wayfinder (generates typed route/action helpers into `resources/js/{routes,actions,wayfinder}`; generated, not committed)                            |                                                                                                                                                                                                                                 |
| Auth                  | Laravel Fortify (session login, password reset, 2FA/TOTP, email verification) + Sanctum (API tokens)                                                         |                                                                                                                                                                                                                                 |
| RBAC                  | `spatie/laravel-permission` in **teams mode** (team = tenant)                                                                                                | Per-tenant roles, configurable permissions.                                                                                                                                                                                     |
| Database              | MySQL 8.0.32+ (8.4 LTS preferred), InnoDB, `utf8mb4_0900_ai_ci`                                                                                              | CHECK constraints, generated columns, functional indexes, `SKIP LOCKED`.                                                                                                                                                        |
| Cache / queue / locks | Redis 7                                                                                                                                                      | Separate logical DBs for cache vs queue.                                                                                                                                                                                        |
| Queue monitoring      | Laravel Horizon                                                                                                                                              |                                                                                                                                                                                                                                 |
| App monitoring        | Laravel Pulse (in-app), Sentry (errors), structured JSON logs                                                                                                | Telescope in local only.                                                                                                                                                                                                        |
| Object storage        | S3-compatible (AWS S3 `ap-south-1`, Cloudflare R2 or DigitalOcean Spaces)                                                                                    | Local development uses Laravel's private local disk behind the same Storage API; S3-compatible storage from staging onward.                                                                                                     |
| Spreadsheets          | `openspout/openspout` (streaming, low memory) for CSV/XLSX export                                                                                            |                                                                                                                                                                                                                                 |
| PDF                   | `barryvdh/laravel-dompdf` for sheets/reports; courier labels are stored as returned by carriers                                                              | Re-evaluate Browsershot if layout fidelity is insufficient.                                                                                                                                                                     |
| HTTP client           | Laravel HTTP client (Guzzle) with per-provider middleware for logging, retries and redaction                                                                 |                                                                                                                                                                                                                                 |
| Testing               | Pest 4 (PHP, on MySQL), Vitest 5 via Vite+ with React Testing Library + jsdom (front end), Playwright (critical E2E flows, later)                            |                                                                                                                                                                                                                                 |
| Static analysis       | Larastan (PHPStan) level 8, Laravel Pint, Oxlint + Oxfmt via Vite+ (`vp check`; replaces ESLint/Prettier), `tsc --noEmit`, Pest architecture tests           |                                                                                                                                                                                                                                 |
| Containers            | Docker + Docker Compose (local), production images built in CI                                                                                               |                                                                                                                                                                                                                                 |
| Starter kit           | `laravel/react-starter-kit` at commit `528c23b` (2026-12-09), all auth features kept: registration, email verification, 2FA, passkeys, password confirmation | Packagist release is stale (Laravel 12), so the kit is taken from GitHub at a pinned commit (`docker/scripts/bootstrap-laravel.sh`).                                                                                            |
| Build tool            | Vite+ (`vite-plus`: Vite 8 / Rolldown, Vitest, Oxlint, Oxfmt) as shipped by the starter kit                                                                  |                                                                                                                                                                                                                                 |
| CI                    | GitHub Actions (lint, static analysis, tests, build)                                                                                                         |                                                                                                                                                                                                                                 |

Nothing in this table changes the stack mandated in `CLAUDE.md`; it only fills in the libraries.

---

## 3. High-Level System Architecture

```mermaid
flowchart LR
    subgraph Users
        A1["Business users<br/>Owner / Admin / Managers / Staff"]
        A2["Manufacturer users"]
        A4["Warehouse / dispatch staff"]
        A3["Platform super-admins"]
    end

    subgraph Edge
        N["Nginx / load balancer<br/>TLS, rate limits"]
    end

    subgraph App["Laravel modular monolith (stateless containers)"]
        W["Owner/Admin portal<br/>/app/{tenant}"]
        P["Manufacturer portal<br/>/portal/{tenant}"]
        WP["Warehouse/Dispatch portal<br/>/warehouse/{tenant}"]
        PA["Platform admin interface (internal)<br/>/platform"]
        API["REST API /api/v1<br/>Sanctum tokens"]
        WH["Webhook receivers<br/>/webhooks/{provider}/{key}"]
        DOM["Domain modules<br/>Orders, Planning, Production,<br/>Inventory, Shipping, Payments,<br/>RTO, Returns, Reporting"]
        INT["Integration adapters<br/>Shopify, Razorpay, Blue Dart"]
    end

    subgraph Workers
        Q["Queue workers<br/>(Horizon)"]
        S["Scheduler<br/>sheets, polling, reconciliation,<br/>integrity checks, sweepers"]
    end

    subgraph Data
        DB[("MySQL 8.4<br/>system of record")]
        R[("Redis<br/>queues, cache, locks")]
        OS[("Object storage<br/>labels, photos, exports")]
    end

    subgraph External
        SH["Shopify Admin API + webhooks"]
        RZ["Razorpay API + webhooks"]
        BD["Blue Dart API"]
        OC["Other couriers"]
        MAIL["Email (later WhatsApp/SMS)"]
        SAAS["SaaS billing gateway"]
    end

    A1 --> N
    A2 --> N
    A3 --> N
    A4 --> N
    N --> W
    N --> P
    N --> WP
    N --> PA
    N --> API
    SH --> N
    RZ --> N
    OC --> N
    N --> WH
    W --> DOM
    P --> DOM
    WP --> DOM
    PA --> DOM
    API --> DOM
    WH --> DB
    WH --> R
    DOM --> DB
    DOM --> R
    DOM --> OS
    R --> Q
    S --> R
    Q --> DOM
    Q --> INT
    INT --> SH
    INT --> RZ
    INT --> BD
    INT --> OC
    INT --> MAIL
    INT --> SAAS
```

### Request path rules

1. **Interactive requests** (web, portal, API) only touch MySQL/Redis and enqueue work. They never call a third-party API synchronously, except where the user explicitly waits for a result and a timeout/fallback is defined (e.g. "Generate AWB now" — even this is queued with live progress via polling).
2. **Webhook requests** verify the signature on the raw body, persist the event (`webhook_events`, unique per tenant + integration + provider event ID; invalid signatures go to `webhook_rejections`), respond `200` quickly, and enqueue processing. No business logic runs inside the HTTP request.
3. **Workers** run domain actions inside database transactions; domain events are dispatched after commit (`ShouldDispatchAfterCommit`), so listeners never observe uncommitted state.
4. **Scheduler** runs reconciliation (Shopify orders, courier tracking, Razorpay settlements), daily sheet generation, metric roll-ups and housekeeping.

---

## 4. Module (Bounded Context) Map

Each module owns its tables, models, actions, events and policies. Modules talk to each other through **actions** (their public service API) and **domain events**, never by writing another module's tables.

| Module                        | Owns                                                                                                                                                                             | Publishes (examples)                                                                                                        | Consumes (examples)                                                                                                                                                  |
| ----------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Tenancy**                   | tenants, memberships, settings, sequences                                                                                                                                        | `TenantCreated`, `TenantSuspended`                                                                                          | `SubscriptionExpired`                                                                                                                                                |
| **Identity & Access**         | users, roles, permissions, invitations, sessions, API tokens                                                                                                                     | `UserInvited`                                                                                                               | —                                                                                                                                                                    |
| **Billing (SaaS)**            | plans, subscriptions, SaaS invoices, usage counters                                                                                                                              | `SubscriptionActivated`, `SubscriptionPastDue`                                                                              | usage events                                                                                                                                                         |
| **Integrations**              | integrations, credentials, webhook events/rejections, sync cursors, API call logs                                                                                                | `WebhookReceived`                                                                                                           | —                                                                                                                                                                    |
| **Catalog**                   | products, variants, categories, designs, materials, BOM, `requires_production`, fulfilment strategy                                                                              | `VariantCreated`, `FulfilmentConfigChanged`                                                                                 | `ExternalProductSynced`                                                                                                                                              |
| **Customers**                 | customers, addresses                                                                                                                                                             | `CustomerMerged`                                                                                                            | `ExternalCustomerSynced`                                                                                                                                             |
| **Orders**                    | orders, order items (incl. strategy snapshot), addresses, tax/discount lines, derived summary statuses                                                                           | `OrderConfirmed`, `OrderCancelled`, `OrderLineReduced`                                                                      | summary-affecting events from every module                                                                                                                           |
| **Production Planning**       | manufacturing requirements (with immutable Shopify order/line snapshot), production sheets, production allocations, **production impacts** (RTO/return effects on open quantity) | `RequirementCreated`, `ProductionSheetApproved`, `AllocationReleased`, `ProductionImpactRaised`, `ProductionImpactResolved` | `OrderConfirmed`, `OrderLineReduced`, `StockAvailable`, `BatchShortClosed`, `RtoInitiated`, `ReturnRequested`, `ReturnApproved`, `ReturnRejected`, `ReturnCancelled` |
| **Production**                | workflows, batches, batch stages, item stages, stage events, QC                                                                                                                  | `StageQuantityChanged`, `BatchShortClosed`, `BatchDelayed`                                                                  | `ProductionSheetApproved`                                                                                                                                            |
| **Inventory & Warehouse**     | warehouses, stock items, levels, movements, reservations, replenishment rules, pick lists, inspections, adjustments                                                              | `StockReserved`, `StockAvailable`, `StockLow`, `GoodsReceived`                                                              | `OrderConfirmed`, `ShipmentDispatched`, `RtoReceived`, `ReturnReceived`                                                                                              |
| **Procurement**               | vendors, purchase orders, goods receipts (PO)                                                                                                                                    | `PurchaseReceived`                                                                                                          | `StockLow`                                                                                                                                                           |
| **Manufacturers**             | manufacturers, capabilities, rates, manufacturer payments                                                                                                                        | —                                                                                                                           | `StageQuantityChanged` (performance)                                                                                                                                 |
| **Shipping**                  | pickup locations, shipments, items, tracking events, NDR, pickups                                                                                                                | `ShipmentPacked`, `ShipmentDispatched`, `ShipmentDelivered`, `RtoInitiated`                                                 | `OrderReadyToPick`                                                                                                                                                   |
| **Payments & Reconciliation** | payments, transactions, refunds, refund items/attempts, settlements, COD receivables, remittances, bank accounts, bank credits, discrepancies                                    | `PaymentCaptured`, `RefundSucceeded`, `RefundFailed`, `CodCollected`, `CodCredited`                                         | `ShipmentDispatched`, `ShipmentDelivered`, `RtoInitiated`, `ReturnRefundDue`                                                                                         |
| **RTO**                       | RTO records, RTO items (order lines + requirements)                                                                                                                              | `RtoInitiated`, `RtoReceived`                                                                                               | `ShipmentStatusChanged`                                                                                                                                              |
| **Returns**                   | returns, return items (order lines + requirements), exchanges                                                                                                                    | `ReturnRequested`, `ReturnApproved`, `ReturnRejected`, `ReturnCancelled`, `ReturnReceived`, `ReturnRefundDue`               | `ShipmentStatusChanged` (reverse pickups)                                                                                                                            |
| **Reporting**                 | daily metrics, report exports                                                                                                                                                    | —                                                                                                                           | most domain events                                                                                                                                                   |
| **Notifications**             | notifications, preferences, templates                                                                                                                                            | —                                                                                                                           | many                                                                                                                                                                 |
| **Audit**                     | audit logs, status transitions                                                                                                                                                   | —                                                                                                                           | —                                                                                                                                                                    |

### Status ownership (non-negotiable)

| Status                                 | Owned and written by                  | Derived onto `orders` as               | Never changed by                                |
| -------------------------------------- | ------------------------------------- | -------------------------------------- | ----------------------------------------------- |
| Order lifecycle `orders.status`        | Orders                                | —                                      | anyone else                                     |
| `production_impacts.status`            | Production Planning                   | — (shown on order, sheet and batch)    | RTO / Returns (they raise events only)          |
| Requirement status                     | Production Planning (from quantities) | `production_status`                    | Production writes stage quantities only         |
| Stage quantities                       | Production                            | `production_status` (via requirements) | Inventory                                       |
| Reservations / stock                   | Inventory                             | `fulfillment_status`                   | Orders, Shipping                                |
| `shipments.status`                     | Shipping                              | `fulfillment_status`                   | Payments                                        |
| `payments.status`, `settlement_status` | Payments                              | `payment_status`, `settlement_status`  | Shipping (delivery never marks paid or settled) |
| `cod_receivables.status`               | Payments                              | `cod_status`                           | Shipping raises events only                     |
| `refunds.status`                       | Payments                              | `refund_status`                        | Returns                                         |
| `returns.status`                       | Returns                               | `return_status`                        | Payments                                        |
| `production_batches.status`            | Production                            | —                                      | Orders                                          |

Every status change goes through a state machine (a PHP enum with an explicit transition map) and writes `status_transitions`. Derived order summaries are recomputed by one `RecalculateOrderSummary` action, triggered by the owning modules' events.

## 5. Multi-Tenancy Approach

### 5.1 Model choice

**Single database, shared schema, `tenant_id` discriminator.**

**Terminology (one identifier everywhere).** A customer business of the SaaS is a **tenant** in code and in the database, and a **business** in the user interface and in business-facing prose. The identifier is always `tenant_id` (columns, foreign keys, job payloads, cache and file prefixes, spatie/permission `team_foreign_key`); the model is `Tenant`, the context `TenantContext`, the trait `BelongsToTenant`, the membership table `tenant_user`, and the route parameter `{tenant}` (resolved by `tenants.slug`). Names such as `business_id`, `company_id` or `brand_id` are not used for this purpose.

| Option                          | Verdict                                                                                                                                                                                                                        |
| ------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Database-per-tenant             | Rejected for now: hundreds/thousands of schemas make migrations, backups, connection pooling and platform analytics expensive. Can be introduced later for very large tenants because every table already carries `tenant_id`. |
| Schema-per-tenant               | Same operational cost; MySQL has no real schema/database distinction.                                                                                                                                                          |
| **Shared schema + `tenant_id`** | **Chosen.** Cheapest to operate, simplest migrations. Risk (data leakage) is mitigated by layered enforcement below and automated tests.                                                                                       |

### 5.2 Enforcement layers

1. **Tenant resolution middleware** – tenant-scoped URLs are `/app/{tenant:slug}/...`, `/portal/{tenant:slug}/...` and `/warehouse/{tenant:slug}/...`. The middleware loads the tenant, verifies the authenticated user has an **active membership**, verifies the tenant is accessible, and binds `TenantContext` (a scoped singleton). Requests without a valid context fail closed: an unknown business, a non-member and an invited or suspended membership all get **404**, so a response never reveals whether a business exists; a suspended or cancelled business gets **403**, shown only to its own members. The middleware runs before route model binding and clears the context when the request ends.
    - Path-based (not subdomain) tenancy is chosen because it supports the business switcher, multiple tabs on different businesses, and avoids wildcard-cookie/TLS complexity. Custom domains can be added later.
2. **Eloquent global scope** – a `BelongsToTenant` trait adds `where tenant_id = ?` to every query and fills `tenant_id` on create. If no tenant context is bound, queries on tenant models **throw** (fail closed) instead of returning unscoped data. Cross-tenant queries are only possible through an explicit `TenantContext::bypass()` used by platform-admin code and reviewed jobs.
3. **Route model binding** – resolved through the scoped query, so `/app/acme/orders/123` returns 404 if order 123 belongs to another tenant.
4. **Authorization policies** – every policy checks permission **and** tenant ownership (`$model->tenant_id === TenantContext::id()`), plus record-level rules (e.g. manufacturer users see only batches assigned to their manufacturer).
5. **Database constraints** – child tables reference parents with **composite foreign keys `(tenant_id, parent_id) → parent(tenant_id, id)`**. MySQL itself then rejects an order item pointing at another tenant's order. Unique business keys are always tenant-scoped, e.g. `UNIQUE(tenant_id, order_number)`.
6. **Queues** – every tenant-scoped job implements `TenantAware`: it serializes `tenant_id` and a job middleware restores `TenantContext` before `handle()` and clears it afterwards (workers are long-lived; context must never leak between jobs).
7. **Cache, locks, rate limits, files** – keys and paths are prefixed `t:{tenant_id}:`; object storage paths are `tenants/{tenant_ulid}/...`.
8. **Validation** – `exists` / `unique` rules use tenant-scoped rule helpers (`TenantRule::exists('customers')`), so request validation can't confirm another tenant's IDs.
9. **Tests** – a reusable isolation test suite creates two tenants and asserts every index/show/update/delete route, API endpoint, export and job is isolated (see §12).

#### 5.2.1 Implementation (milestone 2.2)

| Layer          | Where                                                                                                                                                                                                                                                                                                                                                                                                                                                                                 |
| -------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Context        | `App\Domain\Tenancy\Support\TenantContext`, registered with `$app->scoped()` in `TenancyServiceProvider`: a fresh, empty instance per request and per queued job. `id()` throws with no tenant; `runAs()` and `bypass()` restore the previous state in `finally`; every `bypass()` is logged with its reason (moves to `audit_logs` in 2.4).                                                                                                                                          |
| 1 Middleware   | `App\Http\Middleware\ResolveTenant`, alias `tenant`, placed before `SubstituteBindings` in the middleware priority. Tenant routes use `['auth', 'tenant']`.                                                                                                                                                                                                                                                                                                                           |
| 2 Global scope | `BelongsToTenant` trait + `TenantScope`. Also refuses creating a row for another tenant and changing `tenant_id`.                                                                                                                                                                                                                                                                                                                                                                     |
| 5 Constraints  | Blueprint macros `tenantOwned()` (tenant FK + `UNIQUE(tenant_id, id)`) and `tenantForeignId()` (composite FK, RESTRICT), in `TenantSchema`.                                                                                                                                                                                                                                                                                                                                           |
| 6 Queues       | `TenantAware` interface + `InteractsWithTenant` trait (captures the tenant at dispatch) + `RestoreTenantContext` job middleware. Jobs for a deleted, suspended or cancelled business are not run.                                                                                                                                                                                                                                                                                     |
| 7 Cache/files  | `TenantCache` (`t:{tenant_id}:` keys, locks, `tenants/{ulid}/` paths).                                                                                                                                                                                                                                                                                                                                                                                                                |
| 8 Validation   | `TenantRule::exists()` / `TenantRule::unique()`.                                                                                                                                                                                                                                                                                                                                                                                                                                      |
| 9 Tests        | `tests/TenantIsolation` (route registry + harness + coverage check), `tests/Feature/Tenancy`, `tests/Concurrency`, `tests/Arch/TenancyArchitectureTest.php`: tenant models must use `BelongsToTenant`; global scopes may be removed only inside the tenancy module; no raw database access (`DB::table/select/statement/raw`, `whereRaw`-style methods, the `db` service, PDO, injected connections) in `app/` or `routes/` outside reviewed files listed with a reason in that test. |

Businesses are created only through `CreateTenant` (tenant, owner membership and all sequences in one transaction). Document numbers come from `NextSequenceNumber` (row lock).

### 5.3 Platform scope

Platform super-admins are stored in a **separate `platform_admins` table with a separate auth guard** and route prefix (`/platform`). They aren't tenant members, so a compromised tenant session can never escalate to platform scope. Platform views that read tenant data do so through an explicit, audited bypass.

### 5.4 Three tenant portals and the separate platform admin interface

**Confirmed by the owner (decision A1, 2026-12-10).** The ERP has **three tenant-facing portals**. The **Platform Admin interface** is a fourth, internal interface for the SaaS operator. It doesn't replace any tenant portal and shares no accounts, sessions, roles or permissions with tenant users.

All four are served by the same modular monolith. They share domain actions and the design system, but each has its own route file, middleware stack, Inertia root layout, page namespace, navigation and authorization rules.

| Interface                               | URL / routes                                     | Users                                                                                                     | Guard & middleware                                                                                                 | Scope                                                                                                                                                                                                                                                                                                                                                                                            |
| --------------------------------------- | ------------------------------------------------ | --------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **1. Owner/Admin portal**               | `/app/{tenant}/…` (`routes/app.php`)             | Business Owner, Business Admin, Production / Finance / Logistics managers, QC Inspector, Customer Support | `web` → `ResolveTenant` → `EnsureMembership` → `EnsurePortalAccess:app` → `EnsureSubscriptionActive` → permissions | Full business operations within one tenant: orders, planning, production oversight and QC approvals, inventory, finance, reports, settings                                                                                                                                                                                                                                                       |
| **2. Manufacturer portal**              | `/portal/{tenant}/…` (`routes/portal.php`)       | Manufacturer users (`tenant_user.manufacturer_id` set)                                                    | `web` → `ResolveTenant` → `EnsureMembership` → `EnsurePortalAccess:manufacturer`                                   | Only batches assigned to their manufacturer: submit progress and completed / pending / rejected / rework quantities, photos, remarks, QC submissions; see and acknowledge RTO/return impacts on those batches (reference numbers, reason category, affected quantity, decision). **Can't approve quality-gate stages or decide impacts.** No customer PII, selling prices or other manufacturers |
| **3. Warehouse/Dispatch portal**        | `/warehouse/{tenant}/…` (`routes/warehouse.php`) | Warehouse Manager, Warehouse/Dispatch Staff                                                               | `web` → `ResolveTenant` → `EnsureMembership` → `EnsurePortalAccess:warehouse` → `EnsureWarehouseScope`             | Only warehouses the user is assigned to (`user_warehouse_access`): goods receipts from production and POs, putaway, pick lists, barcode scanning, packing, AWB/label printing, handover to courier, RTO and return receiving, inspection, stock counts. Touch-friendly layout for tablets and scanners. Customer data limited to shipping label fields                                           |
| **Platform Admin interface** (internal) | `/platform/…` (`routes/platform.php`)            | Platform super-admins (`platform_admins` table)                                                           | `platform` guard only, mandatory 2FA, optional IP allow-list                                                       | Tenants, subscriptions, plans, integration health, audited support access. Tenant data is reached only through an explicit, audited bypass                                                                                                                                                                                                                                                       |

Rules:

- **Portal access is a membership attribute**, not just a role: `tenant_user.portal_access` (a set of `app`, `manufacturer`, `warehouse`). `EnsurePortalAccess` rejects requests to a portal the membership doesn't grant. Manufacturer memberships can only have `manufacturer` access.
- Permissions are still checked by policies on every action. The portal boundary is an extra layer, not the security mechanism itself. The same action (e.g. "post goods receipt") runs the same domain code whichever portal calls it.
- Platform admins are not tenant members and tenant users can never hold platform permissions. Separate table, guard, session cookie name and route prefix; a tenant session presented to `/platform` is rejected, and a platform session presented to tenant routes is rejected.
- A user who belongs to several tenants picks the business in the switcher; the portal URL always carries the tenant slug.

#### 5.4.1 Separate dashboards and navigation per portal

Each tenant portal is a separate user-facing interface with its own home dashboard, navigation menu and layout. Menus are built server-side from the user's permissions and portal access, so hidden items are hidden _and_ their routes and actions are rejected by policies.

| Portal                                      | Home dashboard (all figures from live queries or roll-ups; none hard-coded)                                                                                                                                                                                                                                                  | Navigation                                                                                                                                                                                                |
| ------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Owner/Admin** (`AppLayout`)               | Orders today and pending, production by stage, today's sheet status (incl. held quantity and RTO/return flags), **returned-stock lots** (pending inspection / usable / allocated), open RTO/return production impacts, QC approvals waiting, stock alerts, dispatch status, payments / COD / settlement summary, sync issues | Dashboard · Orders · Production sheets · Batches & QC · Manufacturers · Inventory & returned stock · Shipping · RTO · Returns · Payments & reconciliation · Customers · Reports · Settings & integrations |
| **Manufacturer** (`PortalLayout`)           | Own batches by stage, items due and delayed, QC submissions waiting or returned, **RTO/return impacts on own batches**, **returned-stock lots matching own batch items** (quantities and status only), recent remarks                                                                                                        | Dashboard · My batches · Stage updates · QC submissions · RTO/return notices · Documents                                                                                                                  |
| **Warehouse/Dispatch** (`WarehouseLayout`)  | For assigned warehouses: goods to receive (production, POs), **RTO/return parcels to receive and inspection queue**, pick lists, packing queue, labels to print, courier handovers due, stock count tasks                                                                                                                    | Dashboard · Receiving · Inspection · Pick · Pack · Dispatch · RTO/return receiving · Stock counts                                                                                                         |
| Platform Admin (internal, `PlatformLayout`) | Tenants, subscriptions, plan usage vs limits, integration health, queue health                                                                                                                                                                                                                                               | Tenants · Plans · Subscriptions · Integrations health · Audit                                                                                                                                             |

Backend enforcement, per request: route file per portal → `EnsurePortalAccess` → policies (permission + tenant + resource scope: own manufacturer's batches, assigned warehouses). Every portal's controllers live in their own namespace (`Http/Controllers/{App,Portal,Warehouse,Platform}`). Pest architecture tests stop one portal's controllers from being routed in another portal's route file.

## 6. Authentication & Role-Based Access Control

### 6.1 Identities

| Actor                                                                          | Table / guard                                                           | Login                                           |
| ------------------------------------------------------------------------------ | ----------------------------------------------------------------------- | ----------------------------------------------- |
| Business users (all tenant roles, including manufacturers and warehouse staff) | `users` + `tenant_user` memberships (with `portal_access`), guard `web` | Email + password, optional/enforceable TOTP 2FA |
| Platform super-admins                                                          | `platform_admins`, guard `platform`                                     | Email + password + **mandatory** 2FA            |
| API clients                                                                    | Sanctum personal access tokens scoped to one tenant + abilities         | Bearer token                                    |

A user can be a member of several tenants (e.g. one manufacturer producing for two brands, an agency operator). Role assignments are per tenant.

### 6.2 Roles (seeded per tenant, editable)

| Role                       | Portal                                     | Default scope                                                                                                                                                                                                                                                                                                                                                                                                                                  |
| -------------------------- | ------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Business Owner             | Owner/Admin                                | Everything in the tenant, including billing, integrations, team & permissions. Can't be removed while sole owner.                                                                                                                                                                                                                                                                                                                              |
| Business Admin             | Owner/Admin                                | Everything except subscription/billing and ownership transfer. Holds `production.qc.approve` and `production.reallocation.approve`.                                                                                                                                                                                                                                                                                                            |
| Production Manager         | Owner/Admin                                | Requirements, sheets, batches, workflows, manufacturers (read/write), inventory (read), **RTO/return impact decisions** (`production.impacts.decide`). QC approval only if granted `production.qc.approve`. Returned-stock decisions on sheets (`returned_stock.apply`).                                                                                                                                                                       |
| QC Inspector               | Owner/Admin (QC screens)                   | Quality-gate inspections and approvals (`production.qc.approve`), defect records, QC photos.                                                                                                                                                                                                                                                                                                                                                   |
| Manufacturer               | Manufacturer                               | Batches **assigned to their manufacturer**: progress and quantity submissions, QC submissions, photos, remarks; **view and acknowledge RTO/return impacts on their own batches** (no customer data). No customer PII. Can never hold `production.qc.approve` or `production.impacts.decide`. **View returned-stock lots matching their own batch items** (lot number, RTO/return reference, quantities by state and status; no customer data). |
| Warehouse Manager          | Warehouse/Dispatch (+ read in Owner/Admin) | Receiving, putaway, stock adjustments (request), pick/pack, dispatch, RTO/return receiving and inspection, stock counts, warehouse staff assignment. Works returned-stock lots: receive into quarantine, inspect, restock.                                                                                                                                                                                                                     |
| Warehouse/Dispatch Staff   | Warehouse/Dispatch                         | Picking, packing, scanning, label printing, courier handover, receiving counts for their assigned warehouses.                                                                                                                                                                                                                                                                                                                                  |
| Logistics Manager          | Owner/Admin                                | Shipments, couriers, NDR, RTO, pickups.                                                                                                                                                                                                                                                                                                                                                                                                        |
| Finance Manager            | Owner/Admin                                | Payments, refunds approval, settlements, COD collection/remittance, bank statement import and reconciliation, financial reports.                                                                                                                                                                                                                                                                                                               |
| Customer Support Executive | Owner/Admin                                | Orders (read, notes, holds), customers, returns creation, tracking view. Limited PII.                                                                                                                                                                                                                                                                                                                                                          |

Permissions are fine-grained strings, e.g. `orders.view`, `orders.cancel`, `production.stages.submit`, `production.qc.approve`, `warehouse.receive`, `warehouse.dispatch`, `production.impacts.view`, `returned_stock.view`, `returned_stock.view_assigned`, `returned_stock.apply`, `production.impacts.decide`, `production.impacts.view_assigned`, `production.impacts.acknowledge`, `production.reallocation.approve`, `refunds.approve`, `reconciliation.manual_match`, `bank_statements.import`, `customers.view_pii`, `integrations.manage`. Tenants can create custom roles from the permission catalogue; the catalogue is code-defined and versioned. Some permissions are flagged **staff-only** in the catalogue (`production.qc.approve`, `production.impacts.decide`, `production.reallocation.approve`, `returned_stock.apply`, `refunds.approve`, `reconciliation.manual_match`) and can't be granted to a manufacturer membership, enforced in code and covered by tests.

### 6.3 Session & account security

- Argon2id password hashing, breached-password check (`Password::uncompromised()`), minimum length 12.
- Login throttling per email + IP; account lockout notification.
- Session rotation on login, idle timeout (configurable per tenant), "log out other devices", session list.
- Email verification, invitation-based onboarding (signed, expiring links).
- 2FA enforcement option per tenant; mandatory for platform admins and recommended for Owner/Finance.
- Sensitive actions (credential changes, refunds above threshold, role changes) require password re-confirmation.

### 6.4 Implementation (milestone 2.3)

| Area                 | Where and how                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                          |
| -------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Permission catalogue | `App\Domain\Identity\Support\PermissionCatalogue`: 60 permissions, each with a label, a group and a **staff-only** flag. Staff-only covers the six from §6.2 and every permission a manufacturer user should never hold: team, roles, settings, billing and integrations; customer PII; order cancellation; catalogue, sheet, batch, inventory and warehouse management; shipping, returns, payments, refunds, settlements, COD, bank statements, reconciliation and financial reports (45 in all). Unknown permissions count as staff-only.                                                                                                                                                                                                                                                                                                                                                                                           |
| Default roles        | `Identity\Enums\SystemRole`: the 10 roles of §6.2 with their permissions and default portals. Seeded for every new business by the `SetUpBusinessRoles` listener on `TenantCreated`, inside `CreateTenant`'s transaction; the creator becomes Business Owner. `php artisan identity:seed-default-roles` adds missing roles to existing businesses (additive only) and makes the earliest active member the owner where a business has none. Custom roles and a role editor come later; 2.3 shows the roles read-only.                                                                                                                                                                                                                                                                                                                                                                                                                  |
| Roles per business   | spatie/laravel-permission 8.6 in teams mode with `team_foreign_key = tenant_id`. `TenantTeamResolver` reads the team from `TenantContext`; setting a different one throws, and with no context a user has no roles or permissions. The package caches every business's roles together, so `Role` has no global scope: it uses `GuardsTenantWrites` (tenant filled on create, never changed), and the rest of the app reads roles only through `Identity\Support\Roles` and `MemberRoles` (architecture test). One role per membership. `User` records which business its `roles`/`permissions` relations were loaded for and reloads them when the business changes, so the same object never answers with another business's roles. Role and permission changes take effect on the next check; long-running queue workers keep the package's in-memory permission list until restarted (to handle before any job checks permissions). |
| Staff-only rule      | `Identity\Support\AccessRules`: a membership with manufacturer portal access may hold only a role without staff-only permissions, and only that portal; checked on invite, on accept (again, in case the role changed) and on every role or portal change. Last active Business Owner can't be demoted or suspended. **Who may change whom:** nobody changes their own role, portals or status; only a Business Owner gives the owner role (by invitation or change) or changes, suspends or reactivates an owner; every owner keeps the Owner/Admin portal. So a Business Admin can't take over a business.                                                                                                                                                                                                                                                                                                                           |
| Policies             | `Identity\Policies\TenantPolicy` base: permission check in the current business **and** the record belongs to it. Policies: memberships, invitations, roles, business settings. Ability names differ from permission names. The package's gate hook is **off** (`register_permission_check_method = false`): it would answer an ability named like a permission from the permission alone, skipping the record's business check.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                       |
| Portals              | `EnsurePortalAccess:{app,manufacturer,warehouse}` (alias `portal`) after `tenant`; route files `routes/app.php`, `routes/portal.php`, `routes/warehouse.php` with prefixes `/app/{tenant}`, `/portal/{tenant}`, `/warehouse/{tenant}`. Navigation is built server-side (`Http\Support\Navigation`) from permissions and shared as the `portal` Inertia prop. Portal homes show no figures yet. Architecture tests keep each portal's controllers under its own prefix with its middleware. **Deferred:** `user_warehouse_access` and `EnsureWarehouseScope` to 3.8 (warehouses); `EnsureSubscriptionActive` to 5.2 (billing).                                                                                                                                                                                                                                                                                                          |
| Platform admin       | `platform_admins` table, `platform` guard and provider, `/platform` routes in their own middleware group. A separate session cookie (`<cookie>_platform`, chosen by `UseSessionCookie` before the session starts), so a business session and a platform session never share state. Sign-in: password, then a TOTP code or one-time recovery code (Fortify's provider), both rate limited. Admins are created only with `php artisan platform:create-admin`, which prompts for the password and sets up 2FA; nothing is seeded.                                                                                                                                                                                                                                                                                                                                                                                                         |
| Invitations          | `Identity\Actions\InviteMember`: stores the token hash only, emails a signed link valid 7 days (queued notification). The invited person accepts while signed in with the invited email, or creates an account from the link (email counted as verified). Revocable; a new invitation replaces a pending one.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                          |
| Sign-up              | Owner decision (option A): sign-up creates the user **and** their business, with the user as Business Owner, in one transaction. The slug comes from the business name (`Tenancy\Actions\SuggestSlug`). Others join by invitation.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     |
| Landing              | `/businesses` (Fortify home): one business goes straight to its first allowed portal; several show a chooser. `/dashboard` redirects there.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            |
| Account security     | Passwords: minimum 12 characters; in production also mixed case, numbers, symbols and the breached-password check. Login throttling and session regeneration come from Fortify. `users.status` (`EnsureAccountActive` signs out disabled accounts). An account that belongs to any business can't be deleted (clear validation message); leaving a business and transferring ownership come with team offboarding later, `users.last_login_at`. Per-business 2FA requirement (`settings.security.require_two_factor`, `RequireTenantTwoFactor`); an owner can only turn it on after setting up their own 2FA. Team and security changes need a recent password confirmation.                                                                                                                                                                                                                                                           |

---

## 7. API Architecture

| Surface                   | Path                                      | Auth                                            | Format                                             |
| ------------------------- | ----------------------------------------- | ----------------------------------------------- | -------------------------------------------------- |
| Owner/Admin portal        | `/app/{tenant}/...`                       | Session + CSRF                                  | Inertia responses                                  |
| Manufacturer portal       | `/portal/{tenant}/...`                    | Session + CSRF                                  | Inertia responses                                  |
| Warehouse/Dispatch portal | `/warehouse/{tenant}/...`                 | Session + CSRF                                  | Inertia responses                                  |
| Platform admin            | `/platform/...`                           | `platform` guard session                        | Inertia responses                                  |
| Public REST API           | `/api/v1/...`                             | Sanctum token (tenant-bound, ability-scoped)    | JSON:API-style resources via Laravel API Resources |
| Webhooks                  | `/webhooks/{provider}/{integration_key?}` | Provider signature (HMAC)                       | Provider-native                                    |
| OAuth callbacks           | `/integrations/{provider}/callback`       | Signed `state` parameter bound to tenant + user | Redirect                                           |
| Health                    | `/up`, `/health/ready`                    | None / internal                                 | JSON                                               |

API conventions:

- Versioned path (`/api/v1`). Breaking changes only in a new version.
- Cursor pagination for large collections, page pagination in the UI.
- Filtering `filter[status]=...`, sorting `sort=-created_at`, sparse includes `include=items,shipments`.
- `Idempotency-Key` header supported on all `POST` endpoints that create business records (stored in `idempotency_keys` for 24h with the response hash).
- Consistent error envelope: `{ "error": { "code", "message", "details", "request_id" } }`.
- Rate limits per token and per tenant (Redis), plan-dependent.
- Every response carries `X-Request-Id`; it is propagated into logs, jobs and audit records.
- OpenAPI 3.1 spec generated from code (e.g. Scramble) and published per version.

**Controllers are thin**: validate (Form Request) → authorize (Policy) → call one Action → return Resource/Inertia page. Business logic lives in Actions (single-purpose classes like `ConfirmOrder`, `GenerateProductionSheet`, `AdvanceBatchStage`, `ReserveStock`) reused by web, API, jobs and console commands — no duplication across controllers.

---

## 8. Event-Driven Automation Engine

### 8.1 Mechanics

- **Domain events** (`ShouldDispatchAfterCommit`) are raised by actions.
- **Listeners** that do I/O are queued with explicit `$tries`, `backoff()`, `retryUntil()` and `failed()` handlers.
- **Idempotency at two levels:** event dedupe (`webhook_events` unique key) and business-effect dedupe (unique keys on every record a handler creates). A replayed job or event is harmless. See database design §6.
- **Ordering:** jobs mutating the same aggregate use `WithoutOverlapping("order:{id}")` / Redis locks. External events carry provider timestamps and are applied only if newer than the stored `external_updated_at`.
- **Failure isolation:** an external API failure fails the job, never the ERP record. The pattern is _commit intent → call the provider in a job → commit the result_. Records waiting on a provider (`refunds.status = queued`, `shipments.booking_state = requested`) are re-dispatched by a **sweeper** if their job is lost. After the final retry the job is visible in Horizon and in **Integrations → Sync issues**, and an alert is raised.

### 8.2 Built-in automations (initial)

| Trigger                                      | Automation                                                                                                                                                                                           |
| -------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Shopify `orders/create` / `orders/updated`   | Upsert customer, catalogue stubs, order (unique per channel + external ID).                                                                                                                          |
| Order confirmed                              | Snapshot `requires_production` + strategy per line; reserve stock and/or create requirements (workflows §2).                                                                                         |
| Scheduler at sheet cut-off                   | Stock re-check → replenishment → reallocate released WIP → generate daily sheet with backlog (workflows §3).                                                                                         |
| Sheet approved                               | Create batches, item stages, allocations; notify manufacturers.                                                                                                                                      |
| Stage event recorded                         | Update item-stage counters, batch Kanban column, delay flags.                                                                                                                                        |
| QC recorded on a gate stage                  | Apply passed / rejected / rework quantities.                                                                                                                                                         |
| Goods receipt from batch                     | Stock in; fulfil allocations FIFO; reserve for linked order lines; surplus serves backlog.                                                                                                           |
| Order line reduced / cancelled               | Release in order: backorder → unplanned → allocation → reservation (workflows §3.5).                                                                                                                 |
| Stock becomes available (receipt, restock)   | Allocate backorders and stock-first requirements FIFO.                                                                                                                                               |
| Shipment packed → booked                     | AWB + label stored; fulfilment + tracking pushed to Shopify.                                                                                                                                         |
| Shipment dispatched                          | Consume reservations; create the COD receivable for COD shipments.                                                                                                                                   |
| Courier status changed                       | Append tracking event; update status; NDR/RTO events.                                                                                                                                                |
| Shipment delivered                           | Shipping: delivered. Payments: COD receivable `collected` (not credited).                                                                                                                            |
| RTO initiated                                | RTO record; COD receivable `not_collected`.                                                                                                                                                          |
| RTO initiated / return requested or approved | Link to order lines and requirements; create production impacts; hold unplanned, release unsent allocations, flag in-production quantity; notify planner and assigned manufacturer (workflows §8.1). |
| Return rejected / cancelled                  | Dismiss impacts; release holds.                                                                                                                                                                      |
| RTO / return received                        | Quarantine + inspection; restock serves backlog.                                                                                                                                                     |
| Refund approved                              | Route by payment arrangement; queue initiation (workflows §9).                                                                                                                                       |
| Refund webhook / poll                        | `succeeded` / `failed`; payment and order summaries.                                                                                                                                                 |
| Remittance imported                          | Match lines by AWB → COD receivables remitted / short paid.                                                                                                                                          |
| Bank statement imported                      | Match credits to settlements and remittances → `credited` / `settled`.                                                                                                                               |
| Nightly                                      | Integrity checks (database design §7), overdue COD/refund discrepancies, metric roll-ups.                                                                                                            |

A tenant-configurable rules layer ("auto-approve sheets under N units", "hold orders above ₹X") comes after the core flows are stable (Phase 5).

## 9. Background Jobs & Queues

| Queue                   | Purpose                                                  | Notes                            |
| ----------------------- | -------------------------------------------------------- | -------------------------------- |
| `webhooks`              | Process stored webhook events                            | Highest priority, short jobs     |
| `critical`              | Stock reservation, order confirmation, status derivation |                                  |
| `integrations-commerce` | Shopify API calls (sync, fulfillment push)               | Per-shop rate limiter            |
| `integrations-shipping` | AWB creation, labels, tracking polls                     | Per-carrier-account limiter      |
| `integrations-payments` | Razorpay fetches, settlements, refunds                   |                                  |
| `notifications`         | Email/WhatsApp/in-app                                    |                                  |
| `reports`               | Exports, PDF/XLSX generation, metric roll-ups            | Lowest priority, longer timeouts |
| `default`               | Everything else                                          |                                  |

- Horizon supervisors with per-queue process counts, `balance=auto`, and long-wait alerts.
- **Tenant fairness**: integration jobs are throttled per integration (Redis `throttle`), so one large tenant's backfill cannot starve others. Large backfills are chunked and use `reports`-level priority.
- Failed jobs retained, visible in Horizon and in an in-app "Sync issues" page per tenant (with retry button for authorized users).
- Scheduler runs in its own container with `onOneServer()` + `withoutOverlapping()` for every task.

---

## 10. Security Architecture

| Control              | Implementation                                                                                                                                                                                                                                                                                                                                  |
| -------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Transport            | TLS everywhere (HSTS), secure + HttpOnly + SameSite=Lax cookies.                                                                                                                                                                                                                                                                                |
| CSRF                 | Laravel CSRF for all session routes; webhooks exempt but signature-verified.                                                                                                                                                                                                                                                                    |
| XSS                  | React escaping by default; no `dangerouslySetInnerHTML` on user/provider data; strict Content-Security-Policy with nonces.                                                                                                                                                                                                                      |
| SQL injection        | Eloquent / query builder bindings only; raw SQL reviewed and parameterized.                                                                                                                                                                                                                                                                     |
| Input validation     | Form Requests on every write; enums for statuses; money validated as decimal strings.                                                                                                                                                                                                                                                           |
| Authorization        | Policies + Gates on every action, tested; tenant checks inside policies.                                                                                                                                                                                                                                                                        |
| Rate limiting        | Login, password reset, API (per token and tenant), webhooks (per provider), exports.                                                                                                                                                                                                                                                            |
| Webhook verification | HMAC-SHA256 over the **raw body** with constant-time comparison (`hash_equals`), timestamp/replay checks where provider supports them, unique event IDs.                                                                                                                                                                                        |
| Credential storage   | Integration secrets encrypted with a **dedicated key ring** (`INTEGRATIONS_KEYRING`, separate from `APP_KEY`), versioned for rotation; optional AWS KMS envelope encryption in production. Secrets never returned to the browser after save (write-only fields, last-4 display). Never logged (HTTP logging middleware redacts headers/fields). |
| PII                  | Customer PII visible only with `customers.view_pii`; masked otherwise. Manufacturers never see customer PII. DB at-rest encryption + encrypted backups. Data export/erasure workflows for compliance (India DPDP Act 2023; Shopify GDPR webhooks).                                                                                              |
| File uploads         | MIME + extension allow-list, size limits, randomised storage names, private buckets, signed URLs (≤10 min), optional ClamAV scanning in production.                                                                                                                                                                                             |
| Audit                | Append-only `audit_logs` for security and business-critical actions (login, role changes, credential changes, refunds, stock adjustments, sheet approvals, status overrides).                                                                                                                                                                   |
| Secrets              | `.env` only (never committed), `.env.example` documented; production secrets via the hosting provider's secret manager.                                                                                                                                                                                                                         |
| Dependencies         | `composer audit`, `npm audit`, Dependabot; pinned base images.                                                                                                                                                                                                                                                                                  |
| Backups              | Managed MySQL automated daily snapshots + point-in-time recovery (binlog) ≥ 7 days; weekly restore test; object storage versioning.                                                                                                                                                                                                             |
| Headers              | CSP, X-Content-Type-Options, Referrer-Policy, Permissions-Policy, frame-ancestors 'none'.                                                                                                                                                                                                                                                       |

---

## 11. Front-End Architecture & UI System

### 11.1 Structure

- Inertia pages per route; layouts: `AppLayout` (Owner/Admin), `PortalLayout` (manufacturer), `WarehouseLayout` (warehouse/dispatch, touch- and scanner-friendly), `PlatformLayout` (platform admin), `AuthLayout`.
- Shared props: authenticated user, current tenant, permission list (for **UI affordances only** — the server is the authority), feature flags/plan limits, flash messages, unread notification count.
- Reusable building blocks: `DataTable` (server-driven), `FilterBar`, `DateRangePicker` (tenant timezone aware), `StatCard`, `StatusBadge` (single source of colour/label mapping per status enum, generated from PHP enums into TS), `Timeline`, `KanbanBoard`, `EmptyState`, `ErrorState`, `PageHeader`, `ConfirmDialog`, `MoneyDisplay`, `QuantityDisplay`.
- PHP enums → TypeScript types generated at build time (e.g. `spatie/typescript-transformer`) so status values never drift between back end and front end.
- Every page implements loading (skeletons), empty, success (toast) and error states.

### 11.2 Visual direction

- Neutral palette (zinc/stone neutrals, one restrained accent), Inter (or Geist) typography with tabular numerals for figures.
- Light mode first; dark mode via CSS variables (shadcn theme tokens) from day one so it can be enabled without refactoring.
- Each portal has its own collapsible sidebar and dashboard (§5.4.1); command palette (⌘K) for global search and quick actions; top bar with business switcher, date-range context, notifications and profile.
- Responsive: sidebar becomes a sheet on tablet/mobile; tables collapse to card lists below `md`.
- Accessibility: WCAG 2.1 AA contrast, keyboard navigation (Radix), focus rings, ARIA on custom widgets.

---

## 12. Testing Strategy

| Layer                 | Tooling                                         | Scope                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                             |
| --------------------- | ----------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Unit                  | Pest                                            | State machines, allocation and stage-quantity arithmetic, money calculations, signature verification, provider mappers.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           |
| Feature               | Pest on MySQL (`erp_testing`, never SQLite)     | HTTP routes, policies, actions, jobs, events.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     |
| Tenant isolation      | Pest datasets over every route and API endpoint | Two tenants; every read/write must 404/403 across tenants. CI fails if a tenant route has no isolation test.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      |
| Portal separation     | Pest                                            | Each tenant portal rejects memberships without that `portal_access`; manufacturer users see only their own batches and no PII; warehouse users see only assigned warehouses; staff-only permissions can't be granted to manufacturers; manufacturers can't approve quality gates; tenant sessions rejected on `/platform` and vice versa. Manufacturers see RTO/return impacts only for their own batches, with no customer PII fields in the payload, and can't decide impacts. Each portal renders its own dashboard and navigation; a route from one portal's file is unreachable with another portal's access; menu items hidden by permission are also rejected server-side. |
| Webhooks              | Feature tests with real HMAC computation        | Invalid signature (stored only as a rejection), duplicate delivery, the same event ID on two tenants/integrations, out-of-order delivery, crash between effect and status update.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                 |
| Production quantities | Scenario tests                                  | 100-unit example (workflows §4.2); partial updates; rework/reject never reaching stock; transfer consistency; corrections; concurrent stage updates.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                              |
| Planning              | Scenario tests                                  | Monday/Tuesday backlog example; short close; cancellation after allocation; stale-sheet approval; one live sheet per day.; released-work reassignment: automatic only on exact product/variant/size/colour/design/spec match, never for customer-specific or personalised units (approval request instead), approval re-checks under locks, a mismatch in any one field blocks reassignment.                                                                                                                                                                                                                                                                                      |
| RTO/return impact     | Scenario tests                                  | Order #1001 example (workflows §8.1): partial RTO holds only open quantity; unsent allocation auto-released; in-production allocation never cancelled without a decision; each decision path; partial return with nothing open (informational only); rejected return releases holds; regenerated sheet shows new RTO/return flags; stale-sheet approval can't allocate held quantity; returned units stay in quarantine until restock and never reach make-to-order lines; missing impact recreated by sheet generation; full trace from order line to inventory movement.                                                                                                        |
| Returned-stock lots   | Scenario + concurrency tests                    | One lot per RTO/return order line; only inspected `restock` units usable; damaged/scrapped/uninspected/customer-specific never reserved; exact-match lookup on sheet generation; stock-first demand reserved from the lot automatically; make-to-order match withheld from `to_plan_qty` and sheet approval blocked until applied or produce-anyway; two parallel reservations can't over-allocate a lot; manufacturer sees only own-batch lots with no PII; reuse traced in `v_order_line_trace` back to the original order line.                                                                                                                                                |
| Requirement snapshot  | Unit + feature                                  | Shopify order/line IDs, variant, size, colour, design and original quantity stay unchanged after catalogue or order edits.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        |
| Fulfilment strategies | Scenario tests                                  | `stock_only`, MTO, MTS (backorder + replenishment), stock-first partial allocation; restock serving backlog.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      |
| Inventory concurrency | Parallel processes on MySQL                     | Last-unit reservations, duplicate movement keys, ledger = balance.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                |
| Refunds               | Scenario + fake providers                       | One route per arrangement, refundable-amount race, timeout then retry without double refund, imported Shopify-admin refunds, failure path.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        |
| COD & bank            | Scenario tests                                  | ₹2,000 example; deductions; short remittance; duplicate statement lines; overdue detection; RTO not collected.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                    |
| Integrity             | Pest                                            | The nightly integrity checks themselves detect seeded drift.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      |
| Front end             | Vitest + RTL                                    | Components, formatting, state handling.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           |
| E2E                   | Playwright (later)                              | Login, order detail, sheet approval, portal stage update, shipment creation (fake carrier).                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                       |
| Sandbox               | Manual runbooks                                 | Shopify dev store, Razorpay test mode, courier UAT (integration design §10).                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      |

## 13. Observability

- Structured JSON logs with `request_id`, `tenant_id`, `user_id`, `job_id` context.
- Sentry for exceptions (PII scrubbing enabled).
- Horizon for queue health; Pulse for slow queries/requests/jobs.
- Integration health per tenant: last successful sync, error rate, webhook lag — shown on the Integrations page and in platform admin.
- Alerts: queue wait > threshold, failed-job spike, webhook signature failure spike, reconciliation drift, scheduler heartbeat missing.

---

## 14. Deployment Architecture

### Local (Docker Compose)

`app` (PHP-FPM 8.4) · `nginx` · `mysql:8.4` · `redis:7` · `horizon` · `scheduler` · `vite` (node) · `mailpit`. Files use the private local disk in development (no MinIO container).

### Production (recommended for the pilot, region `ap-south-1` / Mumbai for data locality)

```mermaid
flowchart TB
    LB[Load balancer + TLS] --> WEB1[web container x2+]
    WEB1 --> RDS[(Managed MySQL 8<br/>Multi-AZ, PITR)]
    WEB1 --> RED[(Managed Redis)]
    HZ[horizon worker containers x N] --> RDS & RED
    SCH[scheduler container x1] --> RED
    WEB1 & HZ --> S3[(S3 private buckets)]
    CI[GitHub Actions] -->|build + push image| REG[Container registry]
    REG --> WEB1 & HZ & SCH
```

- Same immutable image for web, workers and scheduler (different commands).
- Zero-downtime deploys: migrations are backwards-compatible (expand → migrate → contract), run as a release step before traffic shifts.
- Environments: `local` → `staging` (with sandbox integrations) → `production`.
- A simpler single-VM Docker Compose deployment is acceptable for the pilot, provided MySQL backups/PITR and Redis persistence are configured; the image layout stays identical so migrating to managed services is a configuration change.

---

## 15. Recommended Folder Structure

```
erp/
├── app/
│   ├── Domain/                      # Business modules (bounded contexts)
│   │   ├── Tenancy/
│   │   │   ├── Models/  Actions/  Events/  Listeners/  Policies/  Enums/  Data/  Support/
│   │   ├── Identity/
│   │   ├── Billing/
│   │   ├── Catalog/
│   │   ├── Customers/
│   │   ├── Orders/
│   │   │   ├── Models/Order.php, OrderItem.php ...
│   │   │   ├── Actions/ConfirmOrder.php, CancelOrder.php, UpsertExternalOrder.php
│   │   │   ├── Enums/OrderStatus.php, PaymentSummaryStatus.php ...
│   │   │   ├── Events/  Listeners/  Policies/  Data/  QueryBuilders/
│   │   ├── Planning/                # requirements, daily sheets, allocations, fulfilment strategies
│   │   ├── Production/              # workflows, batches, item-stage quantities, stage events, QC
│   │   ├── Inventory/               # stock, movements, reservations, replenishment, pick lists, inspections
│   │   ├── Procurement/             # vendors, purchase orders, goods receipts
│   │   ├── Manufacturers/           # manufacturers, capabilities, rates, payments
│   │   ├── Shipping/
│   │   ├── Payments/                # payments, refunds, settlements, COD receivables, remittances, bank credits
│   │   ├── Rto/
│   │   ├── Returns/
│   │   ├── Reporting/
│   │   ├── Notifications/
│   │   └── Audit/
│   ├── Integrations/                # Provider adapters (infrastructure)
│   │   ├── Contracts/               # CommerceChannel, ShippingCarrier, PaymentGateway, ...
│   │   ├── Support/                 # Webhook pipeline, HTTP middleware, rate limiters, credential vault
│   │   ├── Commerce/Shopify/        # Client, Auth (OAuth), Webhooks, Mappers, Jobs
│   │   ├── Payments/Razorpay/
│   │   ├── Shipping/BlueDart/
│   │   ├── Shipping/Shiprocket/     # later
│   │   └── Billing/RazorpaySubscriptions/   # SaaS billing (platform account)
│   ├── Http/
│   │   ├── Controllers/{App,Portal,Warehouse,Platform,Api/V1,Webhooks,Auth}/
│   │   ├── Middleware/              # ResolveTenant, EnsureMembership, EnsureSubscriptionActive, ...
│   │   ├── Requests/                # Form Requests mirrored by area
│   │   └── Resources/               # API resources
│   ├── Console/                     # Commands (reconcile, backfill, maintenance)
│   └── Providers/
├── bootstrap/  config/  routes/{web,app,portal,warehouse,platform,api,webhooks,console}.php
├── database/
│   ├── migrations/                  # One migration per table, ordered by module
│   ├── factories/  seeders/
├── resources/
│   ├── js/
│   │   ├── pages/{app,portal,warehouse,platform,auth}/...
│   │   ├── layouts/
│   │   ├── components/ui/           # shadcn/ui primitives
│   │   ├── components/app/          # DataTable, StatCard, Timeline, KanbanBoard, StatusBadge ...
│   │   ├── features/                # page-specific composites (orders/, production/, ...)
│   │   ├── hooks/  lib/  types/ (generated enums & DTOs)
│   │   └── app.tsx
│   ├── css/app.css
│   └── views/app.blade.php, pdf/ (sheet & report templates)
├── tests/
│   ├── Unit/  Feature/{Orders,Production,...}/  Integration/{Shopify,Razorpay,BlueDart}/
│   ├── TenantIsolation/  Concurrency/  Fixtures/{shopify,razorpay,bluedart}/
│   └── e2e/ (Playwright)
├── docker/{php,nginx,mysql}/  docker-compose.yml  Dockerfile
├── docs/  (this documentation)
├── .github/workflows/
├── README.md  DEVELOPMENT_STATUS.md  CHANGELOG.md  .env.example
```

Conventions: `Domain` modules may depend on other modules' **Actions, Events, Enums and read models**, never on their internal Models for writes. A Larastan/Deptrac rule enforces module boundaries in CI.

---

## 16. Architecture Decision Record (summary)

| #      | Decision                                                                                                                                                         | Alternatives considered                      | Reason                                                                                                                                               |
| ------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------- |
| ADR-1  | Modular monolith                                                                                                                                                 | Microservices                                | Team size, transactional integrity across order/production/inventory, operational simplicity.                                                        |
| ADR-2  | Inertia + React                                                                                                                                                  | Separate SPA + REST                          | Less duplication, session security, faster delivery; REST API still provided for external use.                                                       |
| ADR-3  | Shared-schema tenancy with composite FKs                                                                                                                         | DB-per-tenant                                | Operational cost; composite FKs give DB-level isolation guarantees.                                                                                  |
| ADR-4  | Path-based tenant URLs                                                                                                                                           | Subdomains                                   | Business switcher, multi-tab, no wildcard TLS.                                                                                                       |
| ADR-5  | Quantity-based allocation ledger for traceability                                                                                                                | Per-unit rows                                | Exact traceability of every unit to an order line with far fewer rows; per-unit serials can be added later (barcodes).                               |
| ADR-6  | Stock ledger (`inventory_movements`) + locked balance rows                                                                                                       | Balance-only                                 | Auditable history + fast reads; rows locked `FOR UPDATE` inside transactions to prevent overselling.                                                 |
| ADR-7  | Webhook "store-then-process", unique per integration + provider event ID                                                                                         | Inline processing; global event uniqueness   | Fast ACK, replayable, idempotent; no cross-tenant collisions.                                                                                        |
| ADR-8  | Shopify GraphQL Admin API                                                                                                                                        | REST Admin API                               | Shopify designates the REST Admin API as legacy; new public apps must use GraphQL.                                                                   |
| ADR-9  | Separate platform-admin guard/table                                                                                                                              | Super-admin as tenant role                   | Blast-radius isolation.                                                                                                                              |
| ADR-10 | SaaS billing fully separate from tenant payment reconciliation                                                                                                   | Shared payments tables                       | Required by spec; different owners, keys and ledgers.                                                                                                |
| ADR-11 | Stage quantities per batch item × stage, with an append-only event log as the source of truth                                                                    | Batch-level stage status only                | Partial production across stages; auditability; rejected/rework units can't reach stock.                                                             |
| ADR-12 | Daily sheets as snapshots; quantity consumed only by approval-time allocation under row locks                                                                    | Sheet "owns" requirements                    | Backlog carries over visibly without double planning.                                                                                                |
| ADR-13 | Fulfilment strategy + `requires_production` snapshotted per order line                                                                                           | Read live from catalogue                     | Catalogue changes don't alter confirmed orders.                                                                                                      |
| ADR-14 | One authoritative refund initiation route per payment arrangement                                                                                                | Refund via whichever API is available        | Prevents duplicate refunds across Shopify and Razorpay.                                                                                              |
| ADR-15 | COD tracked as receivables (expected → collected → remitted → credited) plus bank-credit matching                                                                | Single COD status                            | Courier-held cash is never reported as money in the bank.                                                                                            |
| ADR-16 | Three tenant portals (Owner/Admin, Manufacturer, Warehouse/Dispatch) plus a separate platform admin interface, in one application                                | Separate apps per portal                     | Shared domain logic and design system; strong boundaries (routes, layouts, middleware, portal access, guards) without operating several deployments. |
| ADR-17 | No table partitioning; retention purges for high-volume logs                                                                                                     | Monthly partitions                           | MySQL partitioning is incompatible with the required unique keys and FKs.                                                                            |
| ADR-18 | RTO/return effects on production recorded as quantity-level impacts (hold / auto-release / action required), linked to order lines, requirements and allocations | Cancel requirements or batches automatically | Partial RTOs/returns must not cancel whole requirements; in-production work must not disappear silently; full audit trail.                           |
