# Development Status

_Last updated: 2026-12-12_

## Current implementation stage

**Phase 2 – Project Foundation.** Milestones 2.1 (application skeleton), 2.2 (tenancy core) and 2.3 (identity, RBAC and portals) are complete. **Architecture revision 2 was approved by the owner on 2026-12-10.** The first commit was pushed to the private GitHub repository [`rajparth07/erp-saas`](https://github.com/rajparth07/erp-saas) on 2026-12-11. **Milestone 2.2 was merged into `main` on 2026-12-11** ([PR #6](https://github.com/rajparth07/erp-saas/pull/6), merge commit `e562df6`; CI green on the PR and on `main`). **Milestone 2.3 was merged into `main` on 2026-12-11** ([PR #7](https://github.com/rajparth07/erp-saas/pull/7), merge commit `c8f21d9`, after an independent pre-merge review whose critical and high findings were fixed in the PR). The review's medium findings (M1–M6) were fixed in a follow-up merged on 2026-12-11 ([PR #8](https://github.com/rajparth07/erp-saas/pull/8), merge commit `1b95b39`). **Milestone 2.4 (audit and status infrastructure) is implemented on `feature/2.4-audit-status` and in review**; it is not merged.

## Completed

| Item                             | Notes                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                       |
| -------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Phase 1: Architecture & Planning | Revision 1 approved 2026-12-10. Revision 2 (architecture review: stage quantities, webhook idempotency, `requires_production`, backlog sheets, fulfilment strategies, refunds, COD/bank credits, schema validation, three portals) **approved 2026-12-10**. No open decisions ([docs/risks-and-decisions.md](docs/risks-and-decisions.md) §5).                                                                                                                                                                                                                                                                              |
| 2.0 Environment                  | Project at `D:\ERP` (moved from `C:\dev\erp` on 2026-12-10; copy verified file by file, all checks re-run from D:), Git repository on `main`, remote `origin` = private GitHub repository `rajparth07/erp-saas` (first commit `86c5680`, 203 files, pushed 2026-12-11 after a secrets scan). Docker stack built and running: PHP 8.4-FPM with Node 24, nginx, MySQL 8.4, Redis 7.4, Mailpit, plus the optional Vite dev server.                                                                                                                                                                                             |
| 2.1 Application skeleton         | Laravel 13.46.0 from the official React starter kit (pinned commit `528c23b`): Inertia 3, React 19, TypeScript, Tailwind CSS 4, shadcn/ui, Fortify auth (registration, email verification, 2FA, passkeys, password confirmation), Wayfinder. Configured for MySQL (`erp`) and Redis (cache and queue); sessions in the database; mail sent to Mailpit.                                                                                                                                                                                                                                                                      |
| 2.2 Tenancy core ✅              | `tenants`, `tenant_user`, `tenant_sequences`; `TenantContext` (scoped, fail-closed, logged bypass); `BelongsToTenant` + global scope; `ResolveTenant` middleware (404 for unknown business or non-member, 403 for a suspended business, members only); composite-FK migration helpers (RESTRICT only); tenant-aware jobs; tenant cache/lock/path helper; `TenantRule`; `CreateTenant` and `NextSequenceNumber`; local seeder with two sample businesses. 99 new tests, including an architecture rule against raw database access outside reviewed files.                                                                   |
| 2.3 Identity, RBAC & portals ✅  | Merged 2026-12-11 (PR #7, `c8f21d9`). spatie/laravel-permission (teams = `tenant_id`), 60-permission catalogue with staff-only flags, 10 default roles per business, policies base, `EnsurePortalAccess` and three portal shells with server-built navigation, platform admin (own table, guard, cookie, mandatory 2FA, console-only creation), invitations, team management with owner protection, per-business 2FA requirement, sign-up creates the business, `/businesses` landing. Pre-merge review fixes C1, H1–H3 applied; follow-ups M1–M6 merged in PR #8 (`1b95b39`). 257 PHP tests. See system architecture §6.4. |
| Testing tooling                  | Pest 4 running on MySQL (`erp_testing`), Pest architecture tests, Larastan level 8, Pint, Vitest 5 + React Testing Library (via Vite+), Oxlint/Oxfmt, `tsc`.                                                                                                                                                                                                                                                                                                                                                                                                                                                                |

## Verification results (2026-12-10)

| Check                                               | Result                                                                                           |
| --------------------------------------------------- | ------------------------------------------------------------------------------------------------ |
| `docker compose config` / image build               | ✅                                                                                               |
| MySQL, Redis, Mailpit health checks                 | ✅ healthy                                                                                       |
| Migrations on MySQL                                 | ✅ 5 starter migrations ran (users, cache, jobs, passkeys, two-factor columns)                   |
| HTTP: `/`, `/login`, `/register`, `/up`             | ✅ 200; `/dashboard` → 302 to `/login` for guests                                                |
| Browser render of `/login` (in-app browser)         | ✅ rendered, no console errors                                                                   |
| Vite dev server in Docker (HMR on `localhost:5173`) | ✅ serves assets; `public/hot` is removed on stop                                                |
| Production asset build (`npm run build`)            | ✅                                                                                               |
| Redis cache round-trip and `PING`                   | ✅                                                                                               |
| Pest (PHP)                                          | ✅ 47 passed (157 assertions), including 5 architecture tests and 5 database-configuration tests |
| Vitest (front end)                                  | ✅ 6 passed (2 files)                                                                            |
| Larastan level 8                                    | ✅ no errors (after fixing 10 nullable-user issues in starter kit controllers)                   |
| Pint                                                | ✅                                                                                               |
| `vp check` (format + lint)                          | ✅                                                                                               |
| `tsc --noEmit`                                      | ✅                                                                                               |

## Pending

- **Architecture review:** ✅ revision 2 approved 2026-12-10 (decisions A1–A9, Q15, Q16; final verification of portals, RTO/return lots, daily sheet and traceability).
- **Capacity:** pilot volumes are **provisional, configurable assumptions** ([docs/risks-and-decisions.md](docs/risks-and-decisions.md) §6), to be replaced by measured data after the historical import (3.2) and the first month of live use. Scaling path in §7.
- **Operational prerequisites (per integration milestone, not blocking other work):** Shopify Partner account + dev store (3.2); Blue Dart documentation and credentials (4.2); Razorpay test keys and dev-store test transactions (4.4); sample COD remittance files and masked bank statements (4.5); platform Razorpay Subscriptions account (5.2). See [docs/roadmap.md](docs/roadmap.md).
- **Provider verification (before the related milestones):** V-S2, V-S5, V-R5, V-R6, V-B1 to V-B4 ([docs/integration-design.md](docs/integration-design.md) §11).
- **2.0:** private GitHub repository and first commit ✅ (2026-12-11). CI pipeline ✅ (`.github/workflows/ci.yml`, merged in PR #1; green on `main`). Dependabot active.
- **2.2:** ✅ merged 2026-12-11 (PR #6, merge commit `e562df6`). 146 PHP tests pass in CI.
- **2.3:** ✅ merged 2026-12-11 (PR #7, merge commit `c8f21d9`). Review follow-ups M1–M6 merged in PR #8 (`1b95b39`). Deferred by decision: warehouse scoping (`user_warehouse_access`, `EnsureWarehouseScope`) to 3.8, `EnsureSubscriptionActive` to 5.2, role editor and custom roles later.
- **2.4 🔄 (in review):** audit log, status history and state-machine base, request IDs, idempotency keys, attachments, notifications and the Activity page; see system architecture §6.5. Owner decisions: comments deferred to 3.4; the read-only Activity page is included; audit entries kept indefinitely (archiving later); failed sign-ins, including unknown emails, recorded as platform events. An independent pre-merge review found one high (H1) and five medium (M1–M5) issues, all fixed on the branch with regression tests. A final review found two more small issues (an idempotency check that read validation errors left over from the previous request; docs overstating the status guard), fixed in the PR. **Known limits:** the audit log and status history are append-only at application level only: database access (SQL console, migrations, code that goes around the architecture tests) can still change them, and the status guard doesn't stop `saveQuietly()`, `withoutEvents()`, bulk updates or raw SQL (no production model uses it yet). **Open decision before production:** database-level append-only enforcement (MySQL triggers need `log_bin_trust_function_creators=1`, or an application database user without UPDATE/DELETE on the audit tables). **Not yet working end to end:** queued notifications are not delivered in any environment until a queue worker for the `notifications` queue exists (Horizon is not installed yet). Not merged until the owner approves the PR. Deferred from the reviews: trusted-proxy configuration, needed before the per-IP audit limits work behind a load balancer (deployment); a decision on a morph map for stored model types, before production data exists (the tables are append-only); an architecture rule banning `saveQuietly()`/`withoutEvents()` on state-machine models (with the first one, 3.x); a `job` actor type (queues); auditing recovery-code regeneration and account disabling; a per-IP sign-in limit across many emails (pre-existing; security hardening); re-checking permissions on idempotent replays and keeping flash messages on replayed redirects; RESTRICT links from `attachments.uploaded_by` and `notification_preferences.user_id` that will block account deletion; non-ASCII S3 download filenames; the `audit.view` data migration's use of app constants. Deferred: notification bell and list UI (2.5), notification routes in the manufacturer and warehouse portals (with the bell), upload endpoints (each module adds its own), ClamAV scanning (production option), audit archiving, a platform-wide audit viewer (platform console).
- **2.5–2.6:** app shell and design system (ERP navigation and branding, notification bell), integration framework (including Horizon).
- **Phases 3–6:** all business modules, as listed in [docs/roadmap.md](docs/roadmap.md).

## Outstanding integrations

No integration is implemented or verified. "Checked against documentation" means the design was compared with the provider's official docs; it isn't a test. No fake credentials are used outside automated tests.

| Integration                           | Status                                                                                                                                                                                                                                                           |
| ------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Shopify                               | Not started. Webhook headers, HMAC, retry policy and `refundCreate` idempotency checked against the official documentation (2026-12-10); **not integration-tested**. Needs a Partner account, a development store, and a protected customer data access request. |
| Razorpay (tenant payments)            | Not started. Webhook headers, refund idempotency and settlement recon checked against the official documentation (2026-12-10); **not integration-tested**. Shopify-initiated refund flow and transaction linking still need an integration test (V-R5, V-R6).    |
| Blue Dart                             | Not started. No public API documentation; access, COD collection and remittance data must be obtained through the pilot business's Blue Dart account (V-B1 to V-B4).                                                                                             |
| Razorpay Subscriptions (SaaS billing) | Not started. Needs the platform Razorpay account (milestone 5.2).                                                                                                                                                                                                |

## Known issues

- The starter kit's default UI (Laravel logo, "Laravel" branding in places) is still in place; the sample dashboard was replaced by the portal homes in 2.3. It will be replaced by the ERP app shell in milestone 2.5.
- Wayfinder's generated TypeScript (`resources/js/{actions,routes,wayfinder}`) is git-ignored. It must be generated (by `npm run build`, the dev server, or `php artisan wayfinder:generate`) before `npm run types:check` on a fresh clone. CI will need this step.
- Fixed 2026-12-11: MySQL had been ignoring `docker/mysql/my.cnf` since 2.1 (Windows bind mounts are world-writable, and MySQL skips such files), so the local server ran at REPEATABLE READ. Settings are now `mysqld` flags in `docker-compose.yml` and per-session in `config/database.php`. The five starter tables in the local `erp` database were created with `utf8mb4_unicode_ci`; new tables use `utf8mb4_0900_ai_ci`. The test database is rebuilt on every run, so it is unaffected.
- `horizon` and `scheduler` services (profile `workers`) aren't usable until Laravel Horizon is installed in milestone 2.6.

## Environment

- Development machine: Windows 11, WSL2, Docker Desktop (engine 29.10.1, Compose v5.8.1), Git 2.55. PHP, Composer, MySQL and Node run inside Docker.
- Docker Desktop is installed per-user at `%LOCALAPPDATA%\Programs\DockerDesktop`. Terminals opened before the installation need restarting to find `docker`.

## Required environment variables

See `.env.example`. Local values match `docker-compose.yml`:

- **Database:** `DB_CONNECTION=mysql`, `DB_HOST=mysql`, `DB_DATABASE=erp`, `DB_USERNAME`/`DB_PASSWORD`
- **Redis, cache, queue:** `REDIS_HOST=redis`, `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`
- **Mail:** `MAIL_HOST=mailpit`, `MAIL_PORT=1025`
- **App:** `APP_URL=http://localhost:8080`

Variables still to come in later milestones:

- `INTEGRATIONS_KEYRING`
- `SHOPIFY_APP_CLIENT_ID`, `SHOPIFY_APP_CLIENT_SECRET`, `SHOPIFY_API_VERSION`
- `SAAS_BILLING_RAZORPAY_*`
- `SENTRY_LARAVEL_DSN`

## Tests executed

See "Verification results" above. All checks were run inside the `app` container on 2026-12-10.
