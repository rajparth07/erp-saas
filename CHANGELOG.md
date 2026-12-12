# Changelog

All notable changes to this project are documented here. Format based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

### Added — 2026-12-12 — Milestone 2.5: app shell and design system

- Four separate layouts — Owner/Admin, Manufacturer, Warehouse/Dispatch and Platform Admin — plus an account layout, each with a collapsible sidebar and top bar; navigation still comes from the server per portal and permission.
- Business and portal switcher, loaded on demand from `GET /businesses/switcher` (own active memberships only; one audited bypass per load; rate-limited).
- Command palette (⌘K / Ctrl+K) for pages, switching business or portal, theme, settings and sign-out.
- Notification bell and list in all three business portals (list, mark read, mark all read); notifications now store one fixed format (`NotificationMessage`: title, body, path), and links open only inside the current business.
- Design-system components: `PageHeader`, `DataTable`, `FilterBar`, `StatCard`, `StatusBadge`, `EmptyState`, `ErrorState`, `ConfirmDialog`, skeleton states. The Activity, Team, Roles, Security and Businesses pages use them; Team uses confirmation dialogs instead of browser prompts.
- `php artisan enums:typescript`: an in-house PHP enum → TypeScript generator (labels and badge tones), with an up-to-date check in the test suite.
- Dashboards with live figures only (Owner/Admin team and activity, platform businesses by status).
- Theme: zinc neutrals with an indigo accent, light and dark tokens, badge tone tokens, bundled Inter font (`@fontsource-variable/inter`); command palette uses `cmdk`.
- Temporary branding: app name from configuration and a monogram; new favicon and touch icon.
- Tests: Pest for shells, dashboards, switcher, notification lists and links, enum generation; Vitest for DataTable, StatusBadge, StatCard, empty/error states, ConfirmDialog, command palette, switcher and bell.

### Changed — 2026-12-12 — Milestone 2.5

- Removed the starter kit's layouts, sidebar, header, Laravel logo, `favicon.ico` and its font CDN.
- `BusinessNotification` subclasses implement `toMessage()` instead of `toArray()`.

### Fixed — 2026-12-12 — Milestone 2.5

- The new notification link check used a regular-expression delimiter that also appeared in the pattern; caught by the new tests before any use.

### Merged — 2026-12-12 — Milestone 2.4: audit and status infrastructure

- [PR #9](https://github.com/rajparth07/erp-saas/pull/9) merged into `main` (merge commit `58e11b1`), including the fixes from both pre-merge reviews.

### Added — 2026-12-12 — Milestone 2.4: audit and status infrastructure

- Tables: `audit_logs` (append-only; `tenant_id` NULL for platform events), `status_transitions` (append-only), `idempotency_keys`, `attachments`, `notifications` (Laravel's, with `tenant_id`) and `notification_preferences`.
- Request IDs: `AssignRequestId` keeps a valid incoming `X-Request-Id` or generates one, returns it on every response, and adds it to logs, queued jobs, audit entries and status history.
- `app/Domain/Audit`: `RecordAudit` (actor, IP address, user agent, request ID; secrets and hidden fields redacted), append-only `AuditLog`, `AuditLogs::forCurrentBusiness()`. Recorded: sign-in success, failure (unknown emails included), refusal, lockout and sign-out; password reset and change; 2FA on/off, rejected codes, used recovery codes; invitations sent, revoked, accepted; member access changes, suspension, reactivation; business security settings; platform admin sign-in, failures, sign-out and creation; every `TenantContext::bypass()` (replaces the log line).
- State machines: `StateMachineStatus` contract and `HasTransitions` trait (transition map, terminal statuses, required reasons); `TransitionStatus` (row lock, validation against the stored status, history row, `StatusChanged` after commit; illegal moves refused and logged).
- `app/Domain/Idempotency`: `idempotent` middleware on all portal routes (replay, 422 on a different request, 409 while running, 24-hour keys, keys released on errors) and the daily `idempotency:prune` command.
- `app/Domain/Attachments`: `StoreAttachment` (category allow-lists, content-type detection, size limit, random names under `tenants/{ulid}/…`, SHA-256), `AttachmentPolicy`, 5-minute signed download links, private `attachments` disk (S3 in production via `ATTACHMENTS_DISK`).
- `app/Domain/Notifications`: `BusinessNotification` base (`notifications` queue, delivered as its business, database and mail channels), preferences, tenant-filtered `User::notifications()`, unread count shared with portal pages, mark-read routes.
- Activity page (`/app/{tenant}/activity`, new permission `audit.view` for Business Owner and Business Admin): read-only, newest first, filter by event. An additive data migration grants `audit.view` to the Owner and Admin roles of existing businesses.
- Tests: audit log, redaction, authentication events, request IDs, state machine (including a multi-process concurrency test), idempotency, attachments, notifications, Activity page; new routes in the isolation harness; architecture rule for the Audit module; schema conventions updated for `audit_logs`.

### Fixed — 2026-12-12 — Milestone 2.4 pre-merge review

- **H1:** people who weren't signed in could add unlimited rows to the permanent audit log (failed sign-ins with changing emails, unthrottled invitation-link lookups), and a non-email identifier (possibly a password) was stored as typed. Failed sign-in and lockout entries are now capped per IP address, a lockout is recorded once per identifier and IP per minute, non-email identifiers are stored only as a keyed hash, anonymous bypass entries are recorded once per reason and IP per hour, and the invitation link is rate-limited.
- **M1:** bulk updates and deletes of `audit_logs` and `status_transitions` were possible through the query builder. Refused now (`AppendOnlyBuilder`), with an architecture rule against the base query builder on audit queries.
- **M2:** a status column could be changed with a plain save, without history. `HasStateMachine` refuses that; an architecture test requires it on every state-machine column.
- **M3:** business notifications reached suspended members and non-members, including by email. Only active members of the business receive them.
- **M4:** idempotency stored temporary outcomes (password-confirmation redirects, 403, 429, validation failures), blocking the retry for 24 hours, and a key left "processing" by a crashed request blocked it too. Only final outcomes are stored, abandoned keys can be taken over after 5 minutes, and stored redirects replay as redirects.
- **M5:** `TransitionStatus` silently discarded other unsaved changes on the record. It refuses such a record now.
- Final review: a successful request that directly followed a failed form wasn't stored, because validation errors left over from the previous request were read as its own, so a retry with the same key ran the action again. Only errors flashed by the current request count now. The docs no longer claim the status guard stops `saveQuietly()`, `withoutEvents()`, bulk updates or raw SQL, and they list the limits of application-level append-only protection.
- Low: reasons over 500 characters gave a database error (now a validation error); redaction matched parts of words (`passport`, `bypass`) and missed `pin`, account numbers, session IDs and bearer tokens (now whole-word matching with those added).

### Changed — 2026-12-12 — Milestone 2.4

- The sign-in rate limiter records a lockout in the audit log before returning the usual 429.
- The isolation harness builds record URLs with the model's route key (attachments are addressed by ULID).
- Membership policy gains `view` (`team.view`), used by attachments on member records.

### Merged — 2026-12-11 — Milestone 2.3 review follow-ups

- [PR #8](https://github.com/rajparth07/erp-saas/pull/8) merged into `main` as `1b95b39` (M1–M6).

### Merged — 2026-12-11 — Milestone 2.3: identity, RBAC and portals

- [PR #7](https://github.com/rajparth07/erp-saas/pull/7) merged into `main` as `c8f21d9` after CI passed and an independent pre-merge review (critical finding C1 and high findings H1–H3 fixed in the PR).

### Added — 2026-12-11 — Milestone 2.3: identity, RBAC and portals

- spatie/laravel-permission 8.6 in teams mode (`team_foreign_key = tenant_id`), with the business taken from `TenantContext` (`TenantTeamResolver`). Own migration: `roles` is tenant-owned with `UNIQUE(tenant_id, id)`; pivots carry `tenant_id` (RESTRICT) and composite keys.
- `app/Domain/Identity`: permission catalogue (60 permissions, staff-only flags), `SystemRole` (10 default roles), role seeding on business creation (`TenantCreated` event), `identity:seed-default-roles` command, access rules (staff-only never on manufacturer members, manufacturer portal exclusive, last owner protected, no self-suspension), invitations (signed 7-day links, hashed tokens, queued email), team actions, `TenantPolicy` base and policies.
- Portals: `EnsurePortalAccess`, `routes/app.php`, `routes/portal.php`, `routes/warehouse.php`, server-built navigation, Owner/Admin, Manufacturer and Warehouse/Dispatch home pages (no figures yet), team, roles (read-only) and business security pages.
- `app/Domain/Platform`: `platform_admins` table, `platform` guard, `/platform` with its own session cookie, password + TOTP/recovery-code sign-in, `platform:create-admin` command.
- Account: `users.status`, `last_login_at`, `locale`; disabled accounts are signed out; per-business 2FA requirement; `/businesses` landing and chooser; invitation acceptance and sign-up from an invitation link.
- Tests: roles and permissions per business, access rules, portal separation, platform sign-in and session separation, invitations, team management, sign-up, landing, account security, portal architecture; all new tenant routes in the isolation harness, which now runs each route as the role that uses it.

### Fixed — 2026-12-11 — Milestone 2.3 review follow-ups (M1–M6)

- **M1:** a disabled platform admin kept their session. The platform middleware group now signs them out on the next request (`EnsurePlatformAdminActive`). New `PlatformAdmin` objects default to `active` before reloading.
- **M2:** an owner or admin could move a manufacturer member onto staff portals and roles. Manufacturer and staff memberships can no longer be converted into each other.
- **M3:** queue workers kept the permission package's in-memory permission list for their whole life. It is now dropped before every job.
- **M4:** an unverified account could accept an invitation. The accept route now requires a verified email.
- **M5:** disabled users could complete password sign-in (and got `last_login_at`) before being signed out. Password sign-in now refuses them, without revealing the status to a wrong password.
- **M6:** removed the production password composition rules (mixed case, numbers, symbols), which went beyond the approved scope; 12 characters plus the breached-password check remain.

### Fixed — 2026-12-11 — Milestone 2.3 review (before merge)

- **C1:** a Business Admin could promote themselves to Business Owner, invite owners, and suspend or lock out the real owner. Now nobody changes their own membership, only a Business Owner gives the owner role or changes an owner's membership, and owners keep the Owner/Admin portal. The team page offers only allowed changes.
- **H1:** a `User` object reused across businesses kept the first business's loaded roles. Roles and permissions relations now reload when the business changes; they are also hidden from serialisation.
- **H2:** the permission package's gate hook let an ability named like a permission skip the policy's business check. Turned off.
- **H3:** deleting an account that belongs to a business failed with a database error. It's now refused with a clear message.

### Changed — 2026-12-11 — Milestone 2.3

- Sign-up asks for a business name and creates the business with the new user as Business Owner (owner decision, option A).
- Fortify home is `/businesses`; `/dashboard` redirects there. The starter dashboard page was removed.
- Passwords: minimum 12 characters everywhere; production adds the breached-password check.
- `BelongsToTenant` split: the write guards moved to `GuardsTenantWrites`, used on its own by `Role` (documented exception: no global scope, reads only through the Identity module, enforced by an architecture test).
- Schema convention test: the two package delete-cascades (role and permission assignment rows) are named exceptions.

### Merged — 2026-12-11 — Milestone 2.2: tenancy core

- [PR #6](https://github.com/rajparth07/erp-saas/pull/6) merged into `main` as `e562df6` after CI passed (146 PHP tests, Vitest, build, lint, types, audits) and owner review. The feature branch was deleted.

### Added — 2026-12-11 — Milestone 2.2: tenancy core

- Migrations: `tenants` [G][SD], `tenant_user` [T], `tenant_sequences` [T]. Blueprint macros `tenantOwned()`, `tenantForeignId()` (composite FK, RESTRICT), `timestampsMs()`, `softDeletesMs()`.
- `app/Domain/Tenancy`: `TenantContext` (scoped singleton, fails closed, `runAs()`, logged `bypass()`), `BelongsToTenant` trait and `TenantScope`, models `Tenant`, `TenantMembership`, `TenantSequence`, enums, `CreateTenant` and `NextSequenceNumber` actions, tenant-aware job support, `TenantCache`, `TenantRule`.
- `ResolveTenant` middleware (alias `tenant`), running before route model binding.
- `User::memberships()`.
- `LocalTenantSeeder`: two sample businesses, local and testing environments only.
- Tests: context, scope, composite-FK rejection (test-only fixture tables), schema conventions for every tenant-owned table, middleware statuses, route binding, jobs (including a real queue worker and failed jobs), cache/locks/paths, validation, onboarding, sequences, multi-process sequence concurrency, reusable tenant isolation harness with route coverage check, architecture rules (including no raw database access in `app/` or `routes/` outside a reviewed allowlist).

### Fixed — 2026-12-11

- `tests/Arch` was not listed in `phpunit.xml`, so the architecture tests never ran in `php artisan test` or CI. Added the `Arch`, `TenantIsolation` and `Concurrency` suites.
- `DatabaseSeeder` no longer disables model events (tenant-owned rows get `tenant_id` and ULIDs from them).

### Changed — 2026-12-11 — Terminology check before milestone 2.2 (documentation only)

- Confirmed `tenant_id` is the only business identifier in the docs and code (no `business_id` or alternatives). Added the terminology rule to system architecture §5.1 and database design §1.2: tenant in code and schema, business in the UI.
- Portal URL placeholders standardised to `{tenant}` (previously `{business}` in some places); duplicate Warehouse/Dispatch row removed from the API table; two prose uses of "brand" changed to "business".

### Added — 2026-12-11 — CI pipeline

- `.github/workflows/ci.yml`: backend job (composer validate, Pint, PHPStan level 8, Pest on MySQL 8.4, composer audit) and frontend job (Vite build, Oxlint/Oxfmt, tsc, Vitest, npm audit). Actions pinned to commit SHAs; read-only permissions; no secrets.
- `.github/dependabot.yml`: weekly grouped updates for GitHub Actions, Composer and npm.
- `tests/Feature/Infrastructure/DatabaseConfigurationTest.php`: asserts MySQL 8.4+, READ COMMITTED, UTC, strict SQL mode, utf8mb4_0900_ai_ci.

### Fixed — 2026-12-11

- MySQL ignored `docker/mysql/my.cnf` (world-writable Windows bind mount), so the local server ran at REPEATABLE READ with default timeouts. Settings moved to `mysqld` flags in `docker-compose.yml`; `my.cnf` removed.
- `config/database.php` (mysql): session `isolation_level` READ COMMITTED and `timezone` +00:00; default collation `utf8mb4_0900_ai_ci` (was `utf8mb4_unicode_ci`), matching the database design.
- Feature tests no longer depend on compiled frontend assets (`withoutVite()` in `TestCase`); they failed on a fresh checkout.

### Added — 2026-12-11 — GitHub repository

- First commit (`86c5680`, 203 files) pushed to the private GitHub repository `rajparth07/erp-saas` after a secrets scan. `.env`, dependencies, build output, logs, caches and database files excluded.

### Approved — 2026-12-10 — Architecture revision 2

- The owner approved architecture revision 2, including the make-to-order returned-stock decision gate. All design documents marked approved. No open architecture decisions.

### Changed — 2026-12-10 — Project moved to `D:\ERP`

- Copied `C:\dev\erp` to `D:\ERP` with robocopy (367 files; SHA-256 identical). Git repository (no commits yet) and `.env` preserved; `.env` still ignored.
- No configuration changes needed: Docker bind mounts are relative and the Compose project name is fixed (`erp`), so named volumes (MySQL data, `vendor`, `node_modules`, Redis) are reused.
- Verified from D:: Docker stack healthy, migrations intact, Pest 42 passed, Vitest 6 passed, PHPStan level 8, Pint, `tsc`, Vite build, `/up` returns 200.
- The original `C:\dev\erp` is kept until the owner approves deleting it.

### Changed — 2026-12-10 — Final verification before approval (documentation only)

- System architecture §5.4.1: separate dashboard, navigation and layout per portal; backend enforcement chain; portal-separation tests extended.
- Database design: `returned_stock_lots` (one per RTO/return order line, inspection-gated usable quantity, CK against over-allocation), `inventory_reservations.returned_stock_lot_id`, returned-stock sheet-line columns, lot state machine, lock order, guarantees and integrity checks; traceability chain extended to reuse.
- Workflows §3.2, §3.3 step 3, §3.4, new §3.7 (returned-stock lots on the sheet, make-to-order decision gate) and §3.8 (end-to-end traceability); §8.1 example.
- Permissions `returned_stock.view`, `returned_stock.view_assigned`, `returned_stock.apply` (staff-only); tests, roadmap (2.5, 3.5, 3.8, 4.3, 4.6) and risk R27.

### Changed — 2026-12-10 — Decisions Q15 and Q16 (documentation only)

- Q16: no hard-coded volumes; configurable plan limits with per-tenant overrides (`tenant_feature_overrides`); provisional capacity assumptions and a staged scaling path (risks-and-decisions §6–§7). Incoming Shopify orders are never rejected for limits.
- Q15: provider credentials, account access and sample statements are operational prerequisites of their integration milestones (risks-and-decisions §8, roadmap cross-cutting rules). Status wording clarified: provider details are checked against documentation, not integration-tested.
- No architecture decisions remain open.

### Changed — 2026-12-10 — Decision A8: reassigning released work (documentation only)

- Released WIP is reassigned automatically only on an exact match of product, variant, size, colour, design and production specification (`spec_hash`), and never for customer-specific or personalised items.
- `products.is_customer_specific`; requirement `personalisation_hash` and `is_customer_specific` snapshot; batch item `is_customer_specific`, `active_allocated_qty`, `released_capacity_qty`; `production_allocations.allocation_source`.
- New `production_reallocation_requests` (Owner/Admin approval, `production.reallocation.approve`, staff-only).
- Workflows §3.3, §3.5, §3.6 (new) and §8.1, tests and risks-and-decisions updated.

### Changed — 2026-12-10 — RTO/returns integrated with production (documentation only)

- Requirements keep an immutable snapshot of the Shopify order ID and name, order-line ID, variant, SKU, size, colour, design and original quantity; `quantity_held` added.
- New `rto_items`; `return_items` and `rto_items` link to the requirement; `inspection_items.rto_item_id`; `batch_manufacturer_assignments` history; `production_allocations.production_sheet_line_id`.
- New `production_impacts`, `production_impact_allocations` and append-only `production_impact_actions`; `v_order_line_trace` view.
- Daily sheet generation checks every included order line for RTO/return records, holds affected unplanned quantity, and shows `held_qty`, impact flag, affected quantity and references per line; approval can't allocate held quantity.
- Unsent batch allocations are released automatically; in-production quantity needs an owner/planner decision (continue for order, continue as stock, reduce batch, stop production) and is never cancelled silently.
- Manufacturer portal shows and lets manufacturers acknowledge impacts on their own batches without customer PII; new permissions `production.impacts.*` (decide is staff-only).
- Returned/RTO goods stay in quarantine until inspection and are never used automatically for make-to-order demand (decision A7).
- Tests, ADR-18, roadmap milestones 3.5, 3.7, 4.3 and 4.6, risks R23–R24 updated.

### Changed — 2026-12-10 — Owner decisions A1–A6 (documentation only)

- **A1:** three tenant portals (Owner/Admin, Manufacturer, Warehouse/Dispatch) plus a separate platform admin interface; `tenant_user.portal_access`, `user_warehouse_access`, QC Inspector and Warehouse/Dispatch Staff roles, staff-only permissions.
- **A2:** refunds for Shopify orders initiated through Shopify `refundCreate` with an idempotency key; `shopify_status`, `gateway_status` and `sync_state` on refunds; integration test gate before production.
- **A3:** Shopify and Razorpay webhook headers, signatures, retry policies and refund idempotency verified against official documentation; webhook dedupe key changed to the provider-documented key (`X-Shopify-Webhook-Id`, `x-razorpay-event-id`) with `X-Shopify-Event-Id` kept for correlation; provider verification register (integration design §11).
- **A4:** COD `delivered` state separate from `collected`; collection inference removed; manual confirmation with evidence; `reconciliation_actions` audit log. Blue Dart COD capabilities marked pending (nothing published).
- **A5:** bank statement formats (configurable CSV mapping, extensible parsers), statement imports with file-hash and row-fingerprint duplicate detection, possible-duplicate review, rollback.
- **A6:** QC-gate submissions by manufacturers and approval only by holders of `production.qc.approve`; approval audit trail.
- Risks and decisions §5 split into confirmed decisions, provider verification items and open items; roadmap, README and status updated.

### Changed — 2026-12-10 — Architecture review (design revision 2, documentation only)

- **Database design** rewritten: per batch item × stage quantities (`production_item_stages`, append-only `production_stage_events`, QC gates, corrections); webhook uniqueness per tenant + integration + provider event ID, `webhook_rejections`, `platform_webhook_events`; `requires_production` and fulfilment strategy with variant overrides, snapshotted on order lines; quantity-based requirement lifecycle, snapshot daily sheets with backlog/WIP/cancellation buckets, `production_allocations` (removed the `current_sheet_id` cycle); refunds with `initiation_route`, `refund_items`, `refund_attempts`; `cod_receivables`, `bank_accounts`, `bank_credits`, `bank_credit_allocations`; `replenishment_rules`, `pick_lists`; MySQL 8.4 review (RESTRICT-only composite FKs, CHECKs, generated keys, no partitioning); integrity verification jobs.
- **Workflows** rewritten for fulfilment strategies, backlog-aware sheets, stage-level production, refunds and COD, with the worked examples (100 T-shirts, Monday/Tuesday backlog, ₹2,000 COD).
- **System architecture**: three portals (§5.4), module and status ownership, automations, testing strategy, ADR-11 to ADR-17.
- **Integration design**: webhook pipeline, Shopify verification, refund routing, COD remittance and bank credits.
- **Roadmap, risks and decisions, README, development status** updated. No application code changed.

### Changed — 2026-12-10 — Secrets hygiene

- `.gitignore` now also excludes private keys/certificates (`*.pem`, `*.key`, `*.p12`, …), credential/secret JSON files, `secrets/` directories, database dumps and private storage files. `.env.example` is labelled as a template with local-only defaults.

### Added — 2026-12-10 — Phase 2.1: Application skeleton

- Laravel 13.46.0 application from the official Laravel React starter kit (pinned commit `528c23b`): Inertia 3, React 19, TypeScript, Tailwind CSS 4, shadcn/ui, Fortify (registration, email verification, 2FA, passkeys, password confirmation), Wayfinder, Vite+.
- Pest 4 + `pest-plugin-laravel`; `tests/Pest.php`; architecture tests (`tests/Arch`): no debug calls, PHP and security presets, controller and model rules.
- Front-end testing: Vitest (via Vite+), React Testing Library, jsdom; sample tests for `cn`/`toUrl` and `Button`; `npm test` / `npm run test:watch`.
- README setup instructions and everyday commands.

### Changed — 2026-12-10

- `.env.example` and `phpunit.xml`: MySQL (`erp` and `erp_testing`), Redis cache and queue, Mailpit, `APP_URL` on port 8080. Tests now run on MySQL instead of SQLite.
- Larastan raised from level 7 to level 8. Fixed nullable-user handling in `ProfileController`, `SecurityController` and `ProfileUpdateRequest` using `#[CurrentUser]` injection.
- Docker image: Node 24 added (the Wayfinder Vite plugin needs PHP during builds); `git safe.directory`, npm cache and psysh config directories set; `node_modules` named volume.
- Vite dev server runs from the app image (profile `frontend`) with Docker-aware HMR settings. It is stopped with SIGINT so `public/hot` is cleaned up.
- `.gitignore`: generated Wayfinder files, SSR build, fonts manifest.
- Docs: architecture and roadmap updated to the actual tooling (Inertia 3; Vite+ Oxlint/Oxfmt replacing ESLint/Prettier; Vitest via Vite+; pinned starter kit).

### Added — 2026-12-10 — Phase 2.0: Environment

- Docker development stack: `docker-compose.yml` (app, nginx, mysql 8.4, redis 7.4, mailpit, plus optional vite, horizon and scheduler profiles), `docker/php/Dockerfile` (PHP 8.4-FPM with the required extensions, Composer and Xdebug), nginx/PHP/MySQL configuration, `erp_testing` database init script, `docker/scripts/bootstrap-laravel.sh`.
- `.gitignore`, `.gitattributes` (LF line endings), `.editorconfig`.
- Decision log (`docs/risks-and-decisions.md` §4).

### Changed — 2026-12-10

- Architecture approved by the owner; all documents marked approved; Laravel pinned to 13.x.
- Project moved from the OneDrive folder to `C:\dev\erp`; Git repository initialised.
- Local file storage uses Laravel's private local disk instead of a MinIO container.

### Added — 2026-12-09 — Phase 1: Architecture & Planning

- `docs/system-architecture.md`: stack, modular-monolith architecture, multi-tenancy model, RBAC, API, automation engine, queues, security, front end, testing, deployment, folder structure, ADRs.
- `docs/database-design.md`: conventions, Mermaid ER diagrams, table definitions for all modules, state machines, integrity and concurrency guarantees, retention.
- `docs/integration-design.md`: adapter contracts, webhook pipeline, Shopify, Razorpay, Blue Dart, other couriers, COD remittance, SaaS billing, integration testing.
- `docs/workflows.md`: order → manufacturing → delivery, inventory, shipping, payments, RTO, returns/refunds, dashboard metric definitions.
- `docs/roadmap.md`: phased roadmap with exit criteria.
- `docs/risks-and-decisions.md`: risks, missing requirements, decisions needed.
- `README.md`, `DEVELOPMENT_STATUS.md`, `CHANGELOG.md`.
