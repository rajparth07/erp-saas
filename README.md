# E-Commerce ERP SaaS Platform

A multi-tenant ERP for e-commerce brands — initially fashion and apparel — covering Shopify order sync, automatic daily manufacturing sheets, production tracking, inventory, shipping (Blue Dart first), payments and reconciliation (Razorpay first), RTO, returns and refunds, and business analytics.

> **Current stage: Phase 2 – Project Foundation. Milestone 2.1 (application skeleton) is complete. Architecture revision 2 was approved on 2026-12-10. Code is in the private GitHub repository `rajparth07/erp-saas` (first commit 2026-12-11). CI runs on every push and pull request. Milestone 2.2 (tenancy core) is merged; milestone 2.3 (identity, RBAC and portals) is merged; milestone 2.4 (audit and status infrastructure) is merged; milestone 2.5 (app shell and design system) is in progress.**
> The Laravel 13 + React starter kit is running in Docker. No ERP business modules exist yet. See [DEVELOPMENT_STATUS.md](DEVELOPMENT_STATUS.md).

## Documentation

| Document                                                   | Contents                                                                                                                                                                                                                                                  |
| ---------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| [docs/system-architecture.md](docs/system-architecture.md) | Technology stack, system architecture, modules, multi-tenancy, auth/RBAC, API, automation engine, queues, security, front end, testing, deployment, folder structure, ADRs                                                                                |
| [docs/database-design.md](docs/database-design.md)         | Conventions, Mermaid ER diagrams, full table definitions (stage-level production quantities, requirements and sheets, fulfilment strategies, refunds, COD and bank credits), state machines, integrity/concurrency guarantees, MySQL 8.4 notes, retention |
| [docs/integration-design.md](docs/integration-design.md)   | Adapter architecture, webhook pipeline, Shopify, Razorpay, Blue Dart, other couriers, COD remittance, bank statement import, SaaS billing, integration testing, provider verification register                                                            |
| [docs/workflows.md](docs/workflows.md)                     | Order intake, fulfilment strategies, daily sheets with backlog, stage-level production, inventory, pick/pack, shipping, RTO, returns, refunds, COD collection → remittance → bank credit, metric definitions                                              |
| [docs/roadmap.md](docs/roadmap.md)                         | Phased development plan with exit criteria                                                                                                                                                                                                                |
| [docs/risks-and-decisions.md](docs/risks-and-decisions.md) | Technical risks, missing requirements, decisions, decision log, open items from the architecture review                                                                                                                                                   |
| [CHANGELOG.md](CHANGELOG.md)                               | Change history                                                                                                                                                                                                                                            |

## Technology

Laravel 13 (PHP 8.4) · Inertia.js 3 · React 19 + TypeScript · Tailwind CSS 4 + shadcn/ui · Vite+ · MySQL 8.4 · Redis 7.4 (+ Horizon later) · Docker · Pest 4 · Vitest.

## Setup

### Prerequisites (Windows)

1. **WSL2.** In an administrator PowerShell, run `wsl --install`, then restart the computer.
2. **Docker Desktop** with the WSL2 backend, from the official Docker website or with `winget install Docker.DockerDesktop`.
3. **Git.**
4. Keep the repository at `D:\ERP`, outside OneDrive-synced folders. (It moved from `C:\dev\erp` on 2026-12-10 to save space on C:. Docker mounts are relative and the Compose project name is fixed as `erp`, so the existing volumes and database are reused.)
5. Optional: Docker Desktop keeps images and volumes in its own disk image (about 5.6 GB, under `%LOCALAPPDATA%\Docker\wsl` by default). To move it off C:, use Docker Desktop → Settings → Resources → Advanced → Disk image location.

### Continuous integration

`.github/workflows/ci.yml` runs on every push to `main` and every pull request:

| Job      | Checks                                                                                                                  |
| -------- | ----------------------------------------------------------------------------------------------------------------------- |
| Backend  | `composer validate`, Pint, PHPStan level 8, Pest on MySQL 8.4 (same server flags as Docker), `composer audit`           |
| Frontend | Vite build (generates Wayfinder types), Oxlint + Oxfmt (`npm run check`), `tsc`, Vitest, `npm audit --audit-level=high` |

Actions are pinned to commit SHAs. The workflow has read-only permissions and uses no secrets. Dependabot (`.github/dependabot.yml`) opens weekly update PRs for Actions, Composer and npm.

### Local stack

| Service                | Purpose                                         | Host port       |
| ---------------------- | ----------------------------------------------- | --------------- |
| `app`                  | PHP 8.4-FPM (Laravel)                           | —               |
| `nginx`                | Web server                                      | `8080`          |
| `mysql`                | MySQL 8.4 (`erp` and `erp_testing` databases)   | `3307`          |
| `redis`                | Cache, queues, locks                            | `6380`          |
| `mailpit`              | Catches outgoing email locally                  | `8025` (web UI) |
| `vite`                 | Front-end dev server (profile `frontend`)       | `5173`          |
| `horizon`, `scheduler` | Queue workers and scheduler (profile `workers`) | —               |

PHP dependencies (`vendor/`) and `node_modules/` are kept in Docker named volumes for speed. They are therefore not visible on the Windows side.

### First-time setup (fresh clone)

The repository already contains the scaffolded application. `docker/scripts/bootstrap-laravel.sh` is only for recreating it from the starter kit.

```powershell
copy .env.example .env
docker compose build
docker compose up -d
docker compose exec app composer install
docker compose exec app npm install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate
docker compose exec app npm run build
```

Then open http://localhost:8080 for the app and http://localhost:8025 for Mailpit, which catches outgoing email such as verification and password-reset messages.

> If `docker` is not recognised right after installing Docker Desktop, open a new terminal so it picks up the updated PATH.

### Everyday commands

| Task                                                  | Command                                                                                                                                                               |
| ----------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Start / stop the stack                                | `docker compose up -d` / `docker compose stop`                                                                                                                        |
| Front-end dev server with hot reload                  | `docker compose --profile frontend up -d vite` (stop it with `docker compose stop vite`)                                                                              |
| Production asset build                                | `docker compose exec app npm run build`                                                                                                                               |
| Shell in the app container                            | `docker compose exec app sh`                                                                                                                                          |
| Artisan                                               | `docker compose exec app php artisan <command>`                                                                                                                       |
| PHP tests (Pest, on the `erp_testing` MySQL database) | `docker compose exec app ./vendor/bin/pest`                                                                                                                           |
| Front-end tests (Vitest)                              | `docker compose exec app npm test`                                                                                                                                    |
| PHP static analysis (Larastan level 8)                | `docker compose exec app ./vendor/bin/phpstan analyse --memory-limit=1G`                                                                                              |
| PHP code style (Pint)                                 | `docker compose exec app ./vendor/bin/pint` (`--test` to check only)                                                                                                  |
| Front-end lint + format (Oxlint/Oxfmt)                | `docker compose exec app npm run check` (`check:fix` to fix)                                                                                                          |
| TypeScript check                                      | `docker compose exec app npm run types:check`                                                                                                                         |
| Sample businesses (local only)                        | `docker compose exec app php artisan db:seed` (adds Demo Apparel and Sample Threads; skips existing ones)                                                             |
| Default roles for existing businesses                 | `docker compose exec app php artisan identity:seed-default-roles` (additive; never removes or changes roles)                                                          |
| Regenerate TypeScript enums from PHP enums            | `docker compose exec app php artisan enums:typescript` (`--check` to verify only; the test suite runs the check)                                                      |
| Delete expired idempotency keys (scheduled daily)     | `docker compose exec app php artisan idempotency:prune`                                                                                                               |
| Create a platform admin                               | `docker compose exec app php artisan platform:create-admin you@example.com --name="Your Name"` (prompts for the password; prints the 2FA key and recovery codes once) |
| Debug with Xdebug                                     | set `XDEBUG_MODE=debug` in `.env`, then `docker compose up -d app`                                                                                                    |

The seeder creates `test@example.com` plus one owner per sample business (`owner@demo-apparel.test`, `owner@sample-threads.test`); their password is the `UserFactory` default. Signing in opens the business (`/app/{slug}`), or a chooser at `/businesses` for members of several. The internal platform interface is at `/platform` with its own sign-in. The seeder refuses to run outside the local and testing environments.

### Multi-tenancy in code

Every business-owned table uses `$table->tenantOwned()` and references other business-owned tables with `$table->tenantForeignId(...)` (composite foreign key, RESTRICT). Its model uses `BelongsToTenant`. Tenant routes go in `routes/app.php`, `routes/portal.php` or `routes/warehouse.php` (the portal middleware is applied there) and must be added to `tests/TenantIsolation/registry.php`, or CI fails. Check permissions through policies (extend `Identity\Policies\TenantPolicy`); read roles only through `Identity\Support\Roles` and `MemberRoles`. Queued jobs that touch business data implement `TenantAware` with `InteractsWithTenant`. Don't use raw queries (`DB::table`, `DB::select`, `whereRaw`, …) in `app/` or `routes/`: an architecture test fails unless the file is on its reviewed allowlist with a reason. Use `TenantCache` and `TenantRule` instead of the plain cache and `exists`/`unique` rules. See system architecture §5.2.1.

### Audit, status changes, files and notifications in code

Record security- and business-critical actions with `Audit\Actions\RecordAudit` (it redacts secrets and adds the actor, IP address and request ID); never write `audit_logs` or `status_transitions` directly. Give every status column a string enum that implements `Audit\Contracts\StateMachineStatus` (use `HasTransitions`); the model implements `Audit\Contracts\StateMachineModel` with the `HasStateMachine` trait and lists the column in `stateMachineFields()`. Change the column only with `Audit\Actions\TransitionStatus`, which validates the move, locks the row and writes the history in one transaction; never with `saveQuietly()`, `withoutEvents()`, bulk query updates or raw SQL, which skip the guard. Store uploads with `Attachments\Actions\StoreAttachment` and link to them through `/app/{tenant}/attachments/{ulid}` (policy check, then a 5-minute signed link). Notifications about a business's work extend `Notifications\Support\BusinessNotification`. Clients that may retry a POST send an `Idempotency-Key` header. See system architecture §6.5.

Connect a local database client to MySQL at `127.0.0.1:3307` (user `erp`, password from `.env`).
