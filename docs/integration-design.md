# Integration Design

> Status: **Revision 2 approved by the owner on 2026-12-10.** Incorporates owner decisions A2–A5. Provider facts verified against official documentation are marked **Verified** with links in §11; everything else is **Pending** and must not be relied on until verified.
> Rule from `CLAUDE.md`: never invent endpoints or capabilities. Provider details marked **Pending** or **[pending]** must be confirmed against the provider's official documentation and the pilot merchant's actual account before implementation. Nothing in this document is implemented yet, and no integration may be described as complete while it is mocked.

---

## 1. Principles

1. **Adapters behind contracts.** Domain code depends on interfaces (`CommerceChannel`, `PaymentGateway`, `ShippingCarrier`, `SettlementSource`, `CodRemittanceSource`, `NotificationChannel`). Each provider is a separate adapter; no `if ($provider === 'bluedart')` in domain code.
2. **Capabilities, not assumptions.** Each adapter declares a capability set (`supportsWebhooks`, `supportsReversePickup`, `supportsNdrActions`, `supportsLabelApi`, `supportsCodRemittanceApi`, `supportsServiceability`, …). The UI and workflows branch on capabilities, so a courier without an NDR API simply shows a manual NDR action.
3. **Store first, process later.** Inbound webhooks are verified, persisted and acknowledged before any processing.
4. **Webhook = notification, API = truth (where cheap).** For high-value resources (orders), the processor may re-fetch the latest state from the provider before applying it, which neutralises dropped, duplicated or out-of-order webhooks.
5. **Reconciliation as a safety net.** Every webhook-driven sync has a scheduled polling/reconciliation fallback with a high-water mark (`sync_cursors`).
6. **Outbound calls only in queued jobs**, with timeouts, retries with exponential backoff + jitter, rate limiting per integration, and circuit breaking after consecutive failures (integration marked `error`, tenant notified, jobs paused rather than hammering the provider).
7. **Idempotency on both sides.** Inbound: unique event keys. Outbound: idempotency keys/reference IDs passed to the provider where supported; otherwise "check-before-create" (look up by our reference before creating again).
8. **Redaction.** Credentials, tokens, full card/bank data and unnecessary PII are never logged. `api_call_logs` stores metadata, not bodies.
9. **Sandbox first.** Each adapter ships with recorded-fixture tests (`Http::fake`) and a documented sandbox test runbook.

---

## 2. Adapter Architecture

```mermaid
classDiagram
    class CommerceChannel {
        <<interface>>
        +connect(tenant, params) Integration
        +fetchOrder(externalId) OrderData
        +listOrdersUpdatedSince(cursor) Page~OrderData~
        +fetchProduct(externalId) ProductData
        +createFulfillment(FulfillmentRequest) FulfillmentResult
        +updateTracking(FulfillmentTrackingUpdate)
        +parseWebhook(Request) WebhookEnvelope
        +capabilities() Capabilities
    }
    class ShippingCarrier {
        <<interface>>
        +checkServiceability(pincodes, paymentMode) Serviceability
        +createShipment(ShipmentRequest) BookingResult
        +findShipmentByReference(ref) BookingResult
        +fetchLabel(awb) LabelFile
        +cancelShipment(awb)
        +schedulePickup(PickupRequest) PickupResult
        +track(awbs[]) TrackingEvent[]
        +createReversePickup(ReverseRequest) BookingResult
        +submitNdrAction(NdrAction)
        +parseWebhook(Request) WebhookEnvelope
        +capabilities() Capabilities
    }
    class PaymentGateway {
        <<interface>>
        +fetchPayment(id) PaymentData
        +fetchPaymentsByOrderRef(ref) PaymentData[]
        +createRefund(RefundRequest) RefundResult
        +fetchRefund(id) RefundData
        +listSettlements(range) SettlementData[]
        +fetchSettlementRecon(date) SettlementItemData[]
        +parseWebhook(Request) WebhookEnvelope
        +capabilities() Capabilities
    }
    CommerceChannel <|.. ShopifyAdapter
    ShippingCarrier <|.. BlueDartAdapter
    ShippingCarrier <|.. ShiprocketAdapter
    ShippingCarrier <|.. DelhiveryAdapter
    PaymentGateway <|.. RazorpayAdapter
```

- Adapters return **provider-neutral DTOs** (`OrderData`, `TrackingEvent`, `PaymentData`, …). Mapping code lives in `Integrations/{Provider}/Mappers` and is unit-tested against real (sanitised) fixtures.
- `IntegrationManager` resolves the adapter from an `integrations` row and injects decrypted credentials from the **credential vault** (never from config/env for tenant credentials).
- Each adapter has its own HTTP client configuration: base URL per environment (sandbox/production), timeouts (connect 5s, total 30s default), retry policy for idempotent requests only, logging middleware with redaction, rate limiter key `integration:{id}`.

### 2.1 Credential vault

- Stored in `integration_credentials.ciphertext`, encrypted with a dedicated key ring (`INTEGRATIONS_KEYRING` — a list of versioned keys; newest used for encryption, all usable for decryption). Rotation: add key → re-encrypt job → retire old key.
- Production option: AWS KMS envelope encryption (data key per tenant).
- Credentials are write-only in the UI (shown as `••••1234`), changing them requires password re-confirmation and writes an audit log.
- Expiring tokens (OAuth refresh, courier JWTs) are refreshed by the adapter under a Redis lock to avoid refresh stampedes.

### 2.2 Inbound webhook pipeline

```mermaid
sequenceDiagram
    participant P as Provider
    participant W as WebhookController
    participant DB as MySQL
    participant Q as Queue (webhooks)
    participant H as Topic handler

    P->>W: POST /webhooks/{provider}/{integration_key}
    W->>W: read RAW body, resolve integration (key or shop domain)
    W->>W: verify signature (HMAC, constant-time)
    alt invalid signature or unknown integration
        W->>DB: INSERT webhook_rejections (no dedupe, never processed)
        W-->>P: 401
    else valid
        W->>DB: INSERT webhook_events, unique (tenant, integration, provider, dedupe_key)
        alt duplicate key
            W->>DB: duplicate_count + 1
            W-->>P: 200 (already stored)
        else new
            W->>Q: ProcessWebhookEvent(id), dispatched after commit
            W-->>P: 200
        end
    end
    Q->>DB: claim lease (status processing, locked_until)
    Q->>H: handle(event) with TenantContext restored
    H->>DB: one transaction: idempotent business writes + status processed
    alt handler error
        Q->>DB: status failed, next_attempt_at = backoff
    end
```

| Concern                            | Design                                                                                                                                                                                                                                                                                                                                                                                                                                  |
| ---------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Signature verification**         | Raw body + provider secret, `hash_equals`; timestamp/replay window where the provider sends one. Failures are stored in `webhook_rejections` only. A forged request therefore can't "reserve" a genuine event ID.                                                                                                                                                                                                                       |
| **Event storage**                  | `webhook_events` (tenant-scoped, `integration_id` NOT NULL): allow-listed headers, payload (purged after 90 days), `payload_sha256`.                                                                                                                                                                                                                                                                                                    |
| **Event identity**                 | `dedupe_key` is the identifier each provider documents for duplicate detection (Shopify `X-Shopify-Webhook-Id`, Razorpay `x-razorpay-event-id`; see §11). The provider's correlation ID (e.g. `X-Shopify-Event-Id`) is kept in `provider_event_id`. Providers without one get a derived key from normalised fields (database design §6.2). Unique on `(tenant_id, integration_id, provider, dedupe_key)`, never on provider + ID alone. |
| **Duplicate detection**            | Unique-key collision → `duplicate_count++`, `200`, no processing. Business-level unique keys catch the same fact arriving through another path (e.g. reconciliation poll + webhook).                                                                                                                                                                                                                                                    |
| **Processing status**              | `received → processing → processed / ignored`; `failed` (retrying) → `dead` (exhausted).                                                                                                                                                                                                                                                                                                                                                |
| **Concurrency**                    | Lease claim by atomic `UPDATE … WHERE status IN (received, failed) AND lease expired`; only one worker processes an event.                                                                                                                                                                                                                                                                                                              |
| **Retry**                          | Backoff 10 s, 1 min, 5 min, 30 min, 2 h, 6 h (`next_attempt_at`); a scheduler sweep re-queues due `failed` events and expired leases.                                                                                                                                                                                                                                                                                                   |
| **Failed events**                  | `dead` after the final attempt → alert + **Integrations → Sync issues** page with payload summary, error and "Reprocess" (permission `integrations.manage`).                                                                                                                                                                                                                                                                            |
| **Idempotent business operations** | Orders (channel + external ID), shipments (AWB, booking key), tracking events (hash), payment transactions (source + external ID), refunds (provider refund IDs, initiation key), inventory movements (idempotency key).                                                                                                                                                                                                                |
| **Audit**                          | Manual reprocess, ignore or delete-payload actions write `audit_logs`; rejections are retained 30 days for security review.                                                                                                                                                                                                                                                                                                             |
| **Platform events**                | SaaS billing webhooks use `platform_webhook_events` (same pipeline, platform scope).                                                                                                                                                                                                                                                                                                                                                    |

## 3. Shopify (Commerce Channel)

### 3.1 App model

| Topic                                 | Design                                                                                                                                                                                                                                                                                                                                                                                                                                    |
| ------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| App type                              | **Shopify app created in the Partner/Dev Dashboard with OAuth**, so each tenant connects its own store with one click. A single-merchant custom app is acceptable for the pilot only if OAuth app distribution is not ready. **[pending]** Shopify's current rules on custom-app creation (legacy custom apps created in the store admin are being phased out) and distribution options (public listed vs. unlisted/custom distribution). |
| API                                   | **GraphQL Admin API**, pinned version (e.g. `2026-10`) stored in `integrations.config.api_version`; upgraded deliberately each quarter. REST Admin API is legacy and not used for new work.                                                                                                                                                                                                                                               |
| Scopes (minimum) **[pending]**        | `read_orders`, `write_fulfillments` / `write_merchant_managed_fulfillment_orders` (fulfillment push), `read_products`, `read_customers`, `read_inventory` (+ `write_inventory` only if inventory push is approved), `read_returns` (if Shopify returns are synced), `read_all_orders` (only for historical backfill beyond the default window; requires Shopify approval).                                                                |
| Protected customer data **[pending]** | Reading customer name/address/email/phone requires Shopify's **protected customer data** access request and compliance commitments. This must be requested early — it can block the pilot.                                                                                                                                                                                                                                                |
| Mandatory compliance webhooks         | `customers/data_request`, `customers/redact`, `shop/redact` handled by the Customers/Tenancy modules (required for apps distributed via the Partner programme).                                                                                                                                                                                                                                                                           |
| Uninstall                             | `app/uninstalled` → integration `revoked`, token wiped, tenant notified; historical ERP data retained.                                                                                                                                                                                                                                                                                                                                    |

### 3.2 Webhook subscriptions (registered via API on connect) **[pending V-S5: verify topic names against the pinned version]**

| Topic                                                                                          | ERP effect                                                                      |
| ---------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------- |
| `orders/create`                                                                                | Upsert order (+ customer, product/variant stubs if missing).                    |
| `orders/updated`                                                                               | Re-sync order fields; detect line changes, address changes, tag/notes.          |
| `orders/edited`                                                                                | Recompute `quantity_removed` / added lines → requirement deltas.                |
| `orders/cancelled`                                                                             | Cancel order → release reservations, cancel/release requirements & allocations. |
| `orders/paid`                                                                                  | Payment summary refresh.                                                        |
| `orders/fulfilled`, `orders/partially_fulfilled`, `fulfillments/create`, `fulfillments/update` | Reconcile fulfillments created outside the ERP.                                 |
| `refunds/create`                                                                               | Create/match refund record.                                                     |
| `products/create`, `products/update`, `products/delete`                                        | Catalog sync (soft delete).                                                     |
| `customers/create`, `customers/update`                                                         | Customer upsert with de-duplication.                                            |
| `app/uninstalled` + compliance topics                                                          | As above.                                                                       |

### 3.3 Verification & idempotency

Verified against Shopify's official documentation on 2026-12-10 (references in §11, V-S1 to V-S4):

- **Headers on HTTPS deliveries:** `X-Shopify-Topic`, `X-Shopify-Hmac-Sha256`, `X-Shopify-Shop-Domain`, `X-Shopify-API-Version`, `X-Shopify-Webhook-Id`, `X-Shopify-Triggered-At`, `X-Shopify-Event-Id`, and optionally `X-Shopify-Name`. Header names are treated case-insensitively (HTTP/2 lowercases them).
- **Signature:** `X-Shopify-Hmac-Sha256` is base64(HMAC-SHA256(raw request body, app client secret)), compared timing-safely. The raw body is captured before any JSON parsing. After a client-secret rotation, Shopify may sign with the old secret for up to an hour, so both secrets are accepted during that window.
- **Shop resolution:** `X-Shopify-Shop-Domain` → active `integrations.external_account_id`; unknown shops → `webhook_rejections`.
- **Duplicate detection:** `dedupe_key = X-Shopify-Webhook-Id`, which Shopify documents as the per-delivery key for deduplication. `X-Shopify-Event-Id` is stored as `provider_event_id`: it is shared by deliveries produced by one merchant action, e.g. when several subscriptions exist for one topic. The ERP registers one subscription per topic per integration. **Pending (V-S2):** Shopify doesn't state explicitly that a retried delivery keeps the same `X-Shopify-Webhook-Id`; a forced-failure retry test in the dev store must confirm it. Business-level unique keys protect against duplicates either way.
- **Ordering:** not guaranteed within or across topics. The handler compares payload `updated_at` (or `X-Shopify-Triggered-At`) with `orders.external_updated_at`, and may re-fetch the order before applying it.
- **Delivery policy:** Shopify uses a one-second connection timeout and five seconds for the whole request; any non-2xx (including 3xx) is a failure; it retries 8 times over 4 hours; after 8 consecutive failures, a subscription created via the Admin API is deleted. Hence store-then-process, a fast `200`, a scheduled subscription health check that re-registers missing subscriptions, and reconciliation polling (Shopify itself advises apps not to rely on webhooks alone).
- **API version:** the docs currently show `2026-10`. The exact version is pinned in `integrations.config.api_version` when milestone 3.2 starts, after checking Shopify's versioning page (**pending, V-S5**).

### 3.4 Order mapping

| Shopify                                                                                                                   | ERP                                                                              |
| ------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------- |
| Order GID / legacy id                                                                                                     | `orders.external_order_id` (unique per channel)                                  |
| `name` (#1001)                                                                                                            | `orders.external_order_name`                                                     |
| —                                                                                                                         | `orders.order_number` (ERP sequence)                                             |
| Line items (id, variant, sku, qty, price, discount allocations, tax lines, properties)                                    | `order_items` + `order_tax_lines`                                                |
| Shipping / billing address                                                                                                | `order_addresses` (snapshot) + `customer_addresses` (de-duplicated)              |
| Customer                                                                                                                  | `customers` via `external_references` (fallback match on normalised email/phone) |
| Financial status, transactions (gateway, amount, kind, authorization/receipt)                                             | `external_financial_status` (raw), `payments` + `payment_transactions`           |
| Payment gateway names containing "Cash on Delivery (COD)" **[pending: verify how the pilot store's COD method is named]** | `payment_method_type = cod`                                                      |
| Cancellation (`cancelled_at`, `cancel_reason`)                                                                            | `orders.status = cancelled`                                                      |
| Fulfillments + tracking                                                                                                   | Reconciled with ERP `shipments`                                                  |

Variants not yet mapped to an ERP variant (or missing SKU) create the order normally but mark the requirement `blocked: unmapped_variant` and surface a fix-up task.

### 3.5 Outbound to Shopify

- **Fulfillment push** when an ERP shipment is booked: create fulfillment on the relevant fulfillment order(s) with tracking company, number and URL; update tracking on changes. Retries are idempotent by checking existing fulfillments for the tracking number first.
- **Inventory push** (optional, pending decision — see risks-and-decisions): ERP `available` → Shopify location inventory.
- **Rate limits:** GraphQL uses a cost-based leaky bucket per store. The client reads `extensions.cost.throttleStatus` and throttles proactively; on `THROTTLED` it backs off until enough points restore. Bulk operations (`bulkOperationRunQuery`) are used for historical backfill.

### 3.6 Reconciliation

- Every 15 minutes: query orders with `updated_at >= synced_until − 10 min overlap`, upsert, advance `sync_cursors`.
- Nightly: product/variant full diff; webhook subscription health check (re-register missing topics).
- Manual "Re-sync order" action per order.

---

## 4. Razorpay (Payment Gateway & Settlements)

### 4.1 Role in the pilot

In a typical Shopify store, Razorpay is installed as a **Shopify payment app**: customers pay on Shopify checkout, Shopify records the transaction, and Razorpay holds the payment/settlement truth. The ERP therefore does **not** create payments; it **links and reconciles**:

1. Shopify order transactions → ERP `payments` (gateway = razorpay).
2. Razorpay payment records (fetched by ID or reference) → fees, tax, status, method.
3. Razorpay settlements + settlement reconciliation report → `gateway_settlements` / `gateway_settlement_items` → `payments.settlement_status`.

**Pending (V-R6):** exactly which identifier the pilot store's Razorpay–Shopify integration writes into the Shopify transaction (payment id in `authorization`/receipt, or only a Razorpay order/receipt reference). This determines the matching key and must be confirmed with real test transactions before building matching logic.

### 4.2 Credentials & webhooks

- Tenant-provided API Key ID + Key Secret (Basic auth) and a **webhook secret** configured in the Razorpay dashboard (distinct from the API key secret). Test-mode and live-mode keys are separate integrations.
- Verified against Razorpay's official documentation on 2026-12-10 (§11, V-R1 to V-R3):
    - Signature: `X-Razorpay-Signature` = HMAC-SHA256 of the **raw** body with the webhook secret; the docs label it a hex digest. After a secret rotation, older retried requests are validated with the old secret.
    - Duplicate detection: `dedupe_key = x-razorpay-event-id`, documented as unique per event. Delivery is at-least-once.
    - Ordering isn't guaranteed (e.g. `payment.authorized` may arrive after `payment.captured`); handlers apply status-rank guards.
    - Retries: non-2xx is a failure; retried with exponential backoff for 24 hours; a webhook failing for 24 hours is **disabled** and must be re-enabled in the dashboard. The ERP's integration health check alerts when no events have arrived for an active integration. Responses should come within 5 seconds.
    - Webhook URLs must use port 443 (or 80) and TLS 1.2+.
- Webhook URL per tenant: `/webhooks/razorpay/{integration_public_key}` (secret differs per tenant).

| Event (verified names)                                                        | ERP effect                                                                                                                                                                                                                                                                                                                       |
| ----------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `payment.authorized`, `payment.captured`, `payment.failed`                    | Update/match `payments`, append `payment_transactions`.                                                                                                                                                                                                                                                                          |
| `refund.created`, `refund.processed`, `refund.failed`, `refund.speed_changed` | Update `refunds.gateway_status`; `processed` is Razorpay's final success state. There is no `refund.pending` event.                                                                                                                                                                                                              |
| `settlement.processed`                                                        | Fetch settlement + recon items, reconcile. Razorpay states that `processed` means the transfer was initiated, not that funds are credited, so `gateway_settlements.bank_credit_status` stays `awaiting_credit` until a matching bank credit is found. Failed settlements send no event, so the daily job also lists settlements. |
| `order.paid`                                                                  | Link Razorpay order to payment.                                                                                                                                                                                                                                                                                                  |

### 4.3 Refunds

**Owner decision A2 (2026-12-10):** refunds for Shopify orders are initiated through Shopify. The ERP synchronises refund records and statuses with Shopify and, where applicable, Razorpay. Duplicate initiation is prevented. The exact payment-provider flow must pass integration testing before production use.

| Payment arrangement                                                 | Refund initiated through                                                                                     | Synchronised from                                                                                                                                                                                                                   |
| ------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Shopify order paid via the Razorpay Shopify payment app (**pilot**) | **Shopify Admin GraphQL `refundCreate`** only. The ERP never calls Razorpay's refund API for these payments. | Shopify refund + transaction status (`refunds/create` webhook, order query); Razorpay refund records by payment ID (fetch + `refund.*` webhooks if they fire for app-initiated refunds) and settlement recon rows of type `refund`. |
| Shopify order paid via Shopify Payments                             | Shopify `refundCreate`                                                                                       | Shopify                                                                                                                                                                                                                             |
| Razorpay direct (ERP payment links, future)                         | Razorpay Refunds API `POST /v1/payments/:id/refund`                                                          | Razorpay webhooks + fetch                                                                                                                                                                                                           |
| COD / manual bank                                                   | Manual payout recorded by finance (UTR/UPI reference) or store credit                                        | Bank statement (payout debit)                                                                                                                                                                                                       |

Duplicate prevention:

- **Shopify:** `refundCreate` supports the `@idempotent(key: …)` directive. Shopify's docs state it is optional from API version 2026-01 and **required from 2026-04** (verified 2026-12-10, V-S4). The ERP sends `refunds.initiation_key`. A retry with the same key can't create a second refund.
- **Razorpay direct:** `X-Refund-Idempotency` header (≥ 10 characters; documented for India) plus `receipt` = `initiation_key`, which Razorpay treats as unique per payment (verified, V-R4).
- **Before any retry** after a timeout, the job queries the provider for a refund carrying our key/reference and links it instead of calling again.
- Refunds created directly in the Shopify admin (Razorpay's Shopify docs describe this as the standard way to refund) or in the Razorpay dashboard are imported with `origin` set and matched, so they are counted once.

Status synchronisation: `refunds.status` follows the authoritative route (Shopify for the pilot). `shopify_status` and `gateway_status` record what each provider last reported. `sync_state = awaiting_gateway` while Shopify shows success but Razorpay hasn't confirmed; `conflict` raises a `refund_status_conflict` discrepancy. A refund is only `succeeded` when the authoritative provider confirms it; `initiated` and `pending` are reported separately.

**Pending provider verification (must pass before production use):**

- V-R5: Does a refund created through Shopify for a Razorpay-app payment reach Razorpay, and does it emit `refund.*` webhooks and carry any reference to the Shopify refund? Razorpay's Shopify pages don't say.
- V-R6: Which identifier links the Shopify transaction to the Razorpay payment for the pilot store (Razorpay's Shopify reconciliation guide matches the Shopify "payment id" to the Razorpay "Order Id" column).
- Both are tested in a Shopify development store with Razorpay test mode; results are recorded in §11 and the integration's runbook.

### 4.4 Settlement reconciliation

Daily job per Razorpay integration:

1. List settlements for the period (this also finds failed settlements, which emit no webhook); upsert `gateway_settlements`.
2. Fetch the combined settlement reconciliation report, `GET /v1/settlements/recon/combined` (`year`, `month`, optional `day`, paged by `count`/`skip`). Rows carry `entity_id`, `type` (`payment`/`refund`/`transfer`/`adjustment`), `settlement_id`, `settlement_utr`, `payment_id`, `order_id`, `fee`, `tax`, `amount`, `settled`, `settled_at` (verified, V-R3; documented as India only). Upsert `gateway_settlement_items`.
3. Match items to `payments` / `refunds` by external ID; mark `settlement_status`; record fee/tax. Razorpay's settled-amount formula (payment ± adjustment − refunds − fee − tax − transfer) is used to verify each settlement total.
4. Match settlements to `bank_credits` by `utr` (§7). Raise `reconciliation_discrepancies` for unsettled captured payments beyond T+N days, amount mismatches, refunds missing in the ERP, unknown settled payments, and settlements not credited.

---

## 5. Blue Dart (Initial Shipping Carrier)

### 5.1 What is published vs. what must be verified

**Checked on 2026-12-10 (V-B1 to V-B4).** Blue Dart's public website (bluedart.com) describes these integration options for business customers, without public API reference documentation: **PackTrack** and **ShopTrack** (tracking by waybill / order number; XML, text or HTML output; account number required), **InternetDart** (registered-customer tracking and scheduled reports, last 90 days), **ShipDart** (on-premise package), **ImageDart** (POD and delivery challans about 48 hours after delivery), web tools for waybill generation and pickup scheduling, and a business-integrations application form (standard or customised integration). The address `apigateway.bluedart.com` returned 404, and no public developer portal or endpoint documentation was found. **No public Blue Dart page mentions COD collection status, COD remittance data, or remittance frequency.**

So, under `CLAUDE.md` ("never invent API endpoints"), the Blue Dart adapter is **designed against capabilities, not endpoints**. Nothing below is assumed until Blue Dart's documentation, received through the pilot's account, confirms it.

| Item                                                                                                                                    | Status                                                                         | Why it matters                                                                                          |
| --------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------- |
| API access route, credentials and documentation (via the business-integrations application or the pilot's account manager), sandbox/UAT | **Pending (V-B1)**                                                             | Blocks the integration entirely if missing.                                                             |
| API style and operations for waybill generation, cancellation, pickup registration, tracking                                            | **Pending (V-B1)**                                                             | Client implementation.                                                                                  |
| Label: returned by the API or generated by us in Blue Dart's mandated format                                                            | **Pending**                                                                    | Label generation design.                                                                                |
| Tracking: push/webhook availability vs polling; scan code list                                                                          | **Pending**; design assumes polling (PackTrack/ShopTrack are request/response) | Polling schedule and status mapping.                                                                    |
| **COD collection status separate from delivery** (tracking, POD, report)                                                                | **Pending (V-B2)**                                                             | Whether `cod_receivables` can move to `collected` from courier data, or needs manual confirmation (§7). |
| **COD remittance data**: API, MIS report or statement file; format and frequency                                                        | **Pending (V-B3)**                                                             | `cod_remittances.source`; import parser.                                                                |
| Reverse pickup, NDR reasons and actions via API                                                                                         | **Pending**                                                                    | Returns and NDR workflow capabilities.                                                                  |
| Product codes (Apex/Surfaceline, COD vs prepaid), pickup timing rules, rate limits, error codes                                         | **Pending**                                                                    | Booking payload, retry policy.                                                                          |

### 5.2 Adapter behaviour

- **Booking**: queued job `BookShipment` → `checkServiceability` → `createShipment` with our `shipment_number` as the reference → store AWB, label (as attachment), expected delivery date → push fulfillment to Shopify. On timeout, the job first calls `findShipmentByReference` (if supported) before re-creating to avoid duplicate AWBs; if not supported, the shipment is put in `booking_state = failed` for human review rather than blindly retrying.
- **Tracking** (polling assumed until V-B4 is resolved): adaptive frequency (`next_poll_at`): every 2h in transit, 30 min when out-for-delivery, stop at terminal status; batched AWB queries where the API allows. Webhooks used if Blue Dart offers them for the account.
- **Status normalisation** through `courier_status_mappings` (provider-specific scan codes → ERP status enum). Unknown codes are stored raw, mapped to `in_transit` only if explicitly configured, and raise an alert — never silently guessed.
- **Manifests/pickups**: daily pickup registration per pickup location.

---

## 6. Additional Carriers (future adapters)

| Carrier    | Notes **[pending verification]**                                                                                                                                                                 |
| ---------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Shiprocket | Aggregator; token-based auth via API user; supports order creation, AWB assignment, labels, pickups, tracking, returns; webhook for tracking updates. Useful as a fallback multi-courier option. |
| Delhivery  | Token-based API: serviceability, waybill, order creation, pickup, tracking, label; webhooks available on request.                                                                                |
| DTDC       | API access via account onboarding; capabilities vary by contract.                                                                                                                                |

Every new carrier = one adapter + status mapping seed + fixtures + sandbox runbook. No domain changes required.

---

## 7. COD Collection, Remittance and Bank Credit

**Owner decision A4 (2026-12-10):** COD isn't treated as collected just because a shipment is delivered. Four separate states are tracked per COD shipment in `cod_receivables` (database design §3.14; worked example in workflows §10), each set only from its own evidence:

| State                    | Evidence that sets it                                                                                                                                                                                                     | If the courier provides no such data                                                                                                                                                                                      |
| ------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Delivered**            | Shipment `delivered` tracking event                                                                                                                                                                                       | — (tracking is always available)                                                                                                                                                                                          |
| **Collected by courier** | Courier API/report field showing COD collected (if Blue Dart provides one, V-B2), or a matched remittance line for the AWB                                                                                                | Finance confirms manually per AWB or in bulk, with a reason and evidence (e.g. courier MIS screenshot/file); writes `reconciliation_actions`. A `cod_collection_unconfirmed` discrepancy is raised N days after delivery. |
| **Remitted by courier**  | Courier remittance via API (if any) or **statement/MIS file import** into `cod_remittances` + `cod_remittance_lines`, matched by AWB, with deductions per line. Duplicate statements rejected by reference and file hash. | Manual remittance entry with evidence attachment; audited.                                                                                                                                                                |
| **Credited to bank**     | `bank_credits` from a bank statement import, matched to the remittance by UTR, then amount + date                                                                                                                         | Manual bank credit entry with evidence; audited.                                                                                                                                                                          |

Discrepancies are raised for collection unconfirmed, remittance overdue (`cod_remittance_overdue_days`), short remittance, unexplained deductions, and remittances not credited. Every manual decision, match and reversal is recorded in `reconciliation_actions`, which is append-only.

### 7.1 Bank statement import

**Owner decision A5 (2026-12-10):** CSV import with configurable column mapping for the pilot, extensible to other formats.

- `BankStatementParser` contract with a registry keyed by `bank_statement_formats.parser`. The pilot implements `csv_mapped`: delimiter, encoding, header row, footer rows to skip, date format, decimal separator, and column mapping (date, value date, narration, reference, UTR, debit/credit columns or one signed amount column, balance). Later formats (XLSX, MT940, CAMT.053, bank APIs) are added as new parsers without schema changes.
- Mapping is set up once per bank account format with a preview of the first rows; a format change creates a new version.
- Import flow: upload (stored as an attachment, `file_sha256`) → parse and validate → preview with row counts (credits, debits skipped, duplicates, errors) → confirm → rows written as `bank_credits` → automatic matching (UTR, then amount + date window) → unmatched rows queued for finance.
- Duplicate detection at three levels: the same file (hash), the same row across overlapping statements (row `fingerprint`), and probable duplicates (same date, amount and UTR but different narration), which are held for review. Database design §3.14.
- Imports can be rolled back while none of their rows is allocated. Every import, rollback, manual entry and match is written to `reconciliation_actions`.
- UTR extraction from narration uses configurable patterns per format, because many banks only put the UTR in the narration text.

## 8. SaaS Billing Integration (platform level)

- Completely separate from tenant integrations: platform-owned gateway account, platform `.env` credentials, separate webhook endpoint `/webhooks/billing/{gateway}`, separate tables (`subscriptions`, `subscription_invoices`, `subscription_payments`).
- Recommended gateway: **Razorpay Subscriptions** (INR, Indian cards/UPI mandates/e-mandate) under the platform's own Razorpay account **[pending: verify recurring-payment support for UPI AutoPay/cards under current RBI e-mandate rules]**. Stripe can be added for international tenants later via the same `BillingGateway` contract.
- Failure handling: `subscription.charged` → active; payment failure → `past_due` → grace period (configurable, e.g. 7 days, in-app banners + emails) → `suspended` (read-only access, integrations paused, data retained) → `expired`/`cancelled`.
- GST-compliant SaaS invoices generated by the platform (sequence, GSTIN, HSN/SAC, CGST/SGST vs IGST by place of supply).

---

## 9. Notifications & Communication

| Channel                                         | Phase  | Notes                                                                                                        |
| ----------------------------------------------- | ------ | ------------------------------------------------------------------------------------------------------------ |
| In-app (database notifications + toasts)        | 2      |                                                                                                              |
| Email (SMTP/SES; Mailpit locally)               | 2      | Invitations, password reset, batch assignment, alerts.                                                       |
| WhatsApp Business (Cloud API via Meta or a BSP) | Future | Production sheets to manufacturers, COD confirmation. Requires business verification and approved templates. |
| SMS                                             | Future | DLT-registered templates required in India.                                                                  |

---

## 10. Testing Integrations

### 10.1 Automated (CI, no network)

- `Http::fake()` with recorded, sanitised fixtures in `tests/Fixtures/{provider}/`.
- Signature tests compute real HMACs with test secrets.
- Scenarios per adapter: success, 4xx validation, 401 credential failure (→ integration `error`), 429 rate limit (→ backoff), 5xx/timeouts (→ retry), malformed payload (→ failed event, no partial writes), duplicate delivery, out-of-order delivery.
- All fakes are clearly named `Fake*`/fixtures and are **never** wired in non-test environments.

### 10.2 Sandbox runbooks (manual, documented per module in Phase 3/4)

| Provider              | Sandbox                                                                                                                                                                              |
| --------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Shopify               | Development store under a Partner account; install the app via OAuth; place test orders (Bogus Gateway / test mode), edit, cancel, refund; verify ERP state and webhook log.         |
| Razorpay              | Test mode keys + dashboard webhook to a tunnel (e.g. ngrok/Cloudflare Tunnel) or staging URL; test cards/UPI; refunds; settlements are simulated/limited in test mode **[pending]**. |
| Blue Dart             | Staging/UAT credentials from Blue Dart **[pending V-B1]**; book, label, cancel; tracking fixture replay.                                                                             |
| Courier COD statement | Upload sample statement files provided by the pilot business.                                                                                                                        |

### 10.3 Pilot go-live checklist (per integration)

1. Credentials stored in vault, connection test passes.
2. Webhooks registered and receiving (signature-valid ratio 100%).
3. Reconciliation job running and cursor advancing.
4. 50+ real orders compared ERP vs Shopify with zero unexplained differences.
5. Alerts verified (forced failure test).

## 11. Provider Verification Register

**Verified** in this register means _confirmed in the provider's official documentation_. It doesn't mean integration-tested: no integration has been tested against a real provider yet (owner decision Q15). Per owner decision A3 (2026-12-10), provider headers, identifiers and capabilities are taken only from official documentation. Unverified items stay **pending** until verified; the related code isn't merged until its item is verified or a documented fallback is approved.

| ID   | Provider           | Item                                                                                                                                                                                                                                                     | Status                                                                                 | Source (official)                                                                                                                                                               | Checked                        |
| ---- | ------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------ |
| V-S1 | Shopify            | HTTPS webhook headers (`X-Shopify-Topic`, `-Hmac-Sha256`, `-Shop-Domain`, `-API-Version`, `-Webhook-Id`, `-Triggered-At`, `-Event-Id`, optional `-Name`); case-insensitive                                                                               | **Verified**                                                                           | https://shopify.dev/docs/apps/build/webhooks/delivery-structure                                                                                                                 | 2026-12-10                     |
| V-S2 | Shopify            | Dedupe with `X-Shopify-Webhook-Id`; `X-Shopify-Event-Id` shared across subscriptions for one action. Retry keeps the same Webhook-Id?                                                                                                                    | **Verified** (dedupe guidance) / **Pending** (retry behaviour, needs a dev-store test) | https://shopify.dev/docs/apps/build/webhooks/verify-deliveries                                                                                                                  | 2026-12-10                     |
| V-S3 | Shopify            | HMAC: base64 HMAC-SHA256 of the raw body with the client secret; up to 1 h with the old secret after rotation; retries 8× over 4 h; 1 s connect / 5 s total timeout; Admin-API subscriptions deleted after 8 consecutive failures; no ordering guarantee | **Verified**                                                                           | https://shopify.dev/docs/apps/build/webhooks/verify-deliveries · https://shopify.dev/docs/apps/build/webhooks                                                                   | 2026-12-10                     |
| V-S4 | Shopify            | `refundCreate` `@idempotent(key:)`: optional from 2026-01, required from 2026-04                                                                                                                                                                         | **Verified**                                                                           | https://shopify.dev/docs/api/admin-graphql/latest/mutations/refundCreate                                                                                                        | 2026-12-10                     |
| V-S5 | Shopify            | API version to pin (docs show 2026-10); webhook topic names and access scopes for that version; protected customer data requirements                                                                                                                     | **Pending** (milestone 3.2 start)                                                      | https://shopify.dev/docs/api/usage/versioning                                                                                                                                   | —                              |
| V-R1 | Razorpay           | `X-Razorpay-Signature` (HMAC-SHA256, raw body, webhook secret, hex digest); `x-razorpay-event-id` unique per event for dedupe; at-least-once; no ordering guarantee                                                                                      | **Verified**                                                                           | https://razorpay.com/docs/webhooks/validate-test/ · https://razorpay.com/docs/webhooks/best-practices/                                                                          | 2026-12-10                     |
| V-R2 | Razorpay           | Retries with exponential backoff for 24 h; webhook disabled after 24 h of failures; 5 s response; ports 80/443; refund events `refund.created/processed/failed/speed_changed`; refund statuses `pending/processed/failed`                                | **Verified**                                                                           | https://razorpay.com/docs/webhooks/best-practices/ · https://razorpay.com/docs/webhooks/payloads/refunds/ · https://razorpay.com/docs/api/refunds/create-normal.md              | 2026-12-10                     |
| V-R3 | Razorpay           | `settlement.processed` means transfer initiated, not credited; failed settlements send no event; recon via `GET /v1/settlements/recon/combined`                                                                                                          | **Verified**                                                                           | https://razorpay.com/docs/webhooks/settlements.md · https://razorpay.com/docs/payments/settlements/reconciliation.md · https://razorpay.com/docs/api/settlements/fetch-recon.md | 2026-12-10                     |
| V-R4 | Razorpay           | Refund idempotency: `X-Refund-Idempotency` header (≥ 10 chars, India/Malaysia); `receipt` unique per payment                                                                                                                                             | **Verified**                                                                           | https://razorpay.com/docs/api/refunds/create-normal.md                                                                                                                          | 2026-12-10                     |
| V-R5 | Razorpay + Shopify | Shopify-initiated refund for a Razorpay-app payment: reaches Razorpay? emits `refund.*`? any cross-reference?                                                                                                                                            | **Pending** (integration test)                                                         | https://razorpay.com/docs/payments/payment-gateway/ecommerce-plugins/shopify/initiate-refunds.md (silent on these points)                                                       | —                              |
| V-R6 | Razorpay + Shopify | Identifier linking the Shopify transaction to the Razorpay payment for the pilot store                                                                                                                                                                   | **Pending** (test transactions)                                                        | https://razorpay.com/docs/payments/payment-gateway/ecommerce-plugins/shopify/reconcile-payments.md                                                                              | —                              |
| V-B1 | Blue Dart          | API access route, documentation, sandbox, operations (waybill, cancel, pickup, tracking)                                                                                                                                                                 | **Pending** (via pilot's account / business-integrations application)                  | https://www.bluedart.com/business-integrations · https://www.bluedart.com/e-commerce-initiatives                                                                                | 2026-12-10 (public pages only) |
| V-B2 | Blue Dart          | COD collection status separate from delivery                                                                                                                                                                                                             | **Pending**; not mentioned on public pages                                             | —                                                                                                                                                                               | 2026-12-10                     |
| V-B3 | Blue Dart          | COD remittance data source, format and frequency                                                                                                                                                                                                         | **Pending**; not mentioned on public pages                                             | —                                                                                                                                                                               | 2026-12-10                     |
| V-B4 | Blue Dart          | Push tracking/webhooks                                                                                                                                                                                                                                   | **Pending**; public pages describe request/response tracking only                      | https://www.bluedart.com/e-commerce-initiatives                                                                                                                                 | 2026-12-10                     |

Each verification is re-checked when an API version is upgraded or a provider changes its documentation. The date and link are updated here, and a CHANGELOG entry is added.
