# Restaurant OS — REST API (`/api/v1`) Specification

## Base Headers
- `Accept: application/json`
- `X-Locale`: `en` | `fr` | `ar` (or `?lang=ar`)
- `Authorization: Bearer <sanctum-token>` (for protected endpoints)
- `X-Restaurant-Id: <id>` (for multi-restaurant tenant isolation)

## Public Endpoints
- `GET /api/v1/health` — Service health, API version, resolved locale, RTL/LTR direction, and KDS transport driver.
- `GET /api/v1/public/plans` — Active SaaS subscription plans with localized names, quotas, and minor-unit formatted pricing.
- `GET /api/v1/public/demos` — Database-backed restaurant catalog demonstrations with categories, products, variations, and extras.
- `GET /api/v1/public/menus/{restaurantSlug}/{menuSlug?}` — Public digital menu payload for operational restaurants and published/visible/scheduled menus (excludes unpublished drafts and private tenant fields), plus public ordering capability flags.
- `GET /api/v1/public/qr/{token}` — Resolves active non-revoked 64-char QR token into published menu payload, sanitized table label context, ordering capabilities, and privacy-preserving scan telemetry (`throttle:public-qr`).
- `POST /api/v1/public/orders/preview-totals` — Server-side cart price, variation/extra, coupon discount, tax, and service charge calculation without persisting an order (`throttle:public-order`).
- `POST /api/v1/public/orders` — Transactional idempotent public checkout supporting `Idempotency-Key`, strict anti-tamper validation, immutable `order_items` snapshots, and customer upsert (`throttle:public-order`).
- `GET /api/v1/public/orders/track/{trackingToken}` — Public guest order tracking payload keyed by unpredictable 64-char token (masks phone digits, omits internal numeric IDs).
- `POST /api/v1/public/orders/track/{trackingToken}/cancel` — Allows guest cancellation strictly while status is `pending` (`throttle:public-order`).
- `POST /api/v1/public/contact` — Validates and persists public contact inquiries (`contact_inquiries`).

## Tenant & Mobile Authentication (`/api/v1/auth/*`)
- `POST /api/v1/auth/register-restaurant` — Atomically provisions owner user, restaurant (`pending_approval`), settings, `restaurant_owner` membership, and initial trial/pending subscription.
- `POST /api/v1/auth/login` — Authenticates `tenant_member` accounts for `web`, `manager_android`, or `kitchen_android` (enforcing app-specific role separation and token tenant pinning).
- `GET /api/v1/auth/me` — Authenticated tenant user profile and active restaurant memberships.
- `POST /api/v1/auth/logout` — Revokes `ApiTokenSession` and deletes current Sanctum token.

## Developer Portal Authentication (`/api/v1/developer/auth/*`)
- `POST /api/v1/developer/auth/login` — Validates `platform_developer` credentials and issues an `mfa:setup` or `mfa:challenge` token.
- `POST /api/v1/developer/auth/mfa/setup` — Confirms initial TOTP code, enables MFA, and returns 8 single-use recovery codes.
- `POST /api/v1/developer/auth/mfa/verify` — Validates TOTP (with replay protection) or recovery code and issues an operational `platform:access` token.
- `POST /api/v1/developer/auth/logout` — Closes developer session.

## Protected Developer Portal Endpoints (`/api/v1/developer/*`)
Requires `auth:sanctum` + `developer` (`EnsurePlatformDeveloper`) + granular `permission:*`:
- `GET /api/v1/developer/me`, `GET /api/v1/developer/system/health`, `GET /api/v1/developer/dashboard`
- `GET /api/v1/developer/restaurants`, `GET /api/v1/developer/restaurants/{restaurant}`
- `POST /api/v1/developer/restaurants/{restaurant}/approve|reject|suspend|reactivate`
- `GET|POST /api/v1/developer/subscriptions`, `PATCH /api/v1/developer/subscriptions/{subscription}`
- `GET /api/v1/developer/plans`, `PATCH /api/v1/developer/plans/{plan}`
- `GET /api/v1/developer/payments`, `POST /api/v1/developer/payments/{subscriptionPayment}/verify|reject`
- `GET /api/v1/developer/users`, `PATCH /api/v1/developer/users/{user}/status`
- `GET /api/v1/developer/audit-logs`, `GET /api/v1/developer/security-events`, `GET /api/v1/developer/login-attempts`
- `GET /api/v1/developer/support/tickets`, `POST /api/v1/developer/support/tickets/{supportTicket}/reply`, `PATCH /api/v1/developer/support/tickets/{supportTicket}/status`
- `GET /api/v1/developer/support/inquiries`, `PATCH /api/v1/developer/support/inquiries/{contactInquiry}`
- `GET|PATCH /api/v1/developer/settings`

## Tenant-Isolated Restaurant Endpoints (`/api/v1/restaurant/*`)
Requires `auth:sanctum` + `tenant` (`ResolveTenantContext`) + `permission:*`:
- `GET /api/v1/restaurant/context` — Resolved restaurant details, active role, permissions, and active subscription summary.
- `GET /api/v1/restaurant/dashboard` — KPIs, active subscription, and plan usage quotas.
- `GET|PATCH /api/v1/restaurant/profile`, `POST /api/v1/restaurant/profile/media` — Profile, opening hours, legal/tax IDs, and secure logo/cover uploads.
- `GET|PATCH /api/v1/restaurant/settings` — Tax/service bps, order modes, KDS sound/polling, thermal paper width (`58`/`80` mm), locales.
- `GET /api/v1/restaurant/staff`, `GET /api/v1/restaurant/staff/roles`, `POST /api/v1/restaurant/staff`, `PATCH|DELETE /api/v1/restaurant/staff/{membership}`
- `GET|POST /api/v1/restaurant/categories`, `PATCH|DELETE /api/v1/restaurant/categories/{category}`
- `GET|POST /api/v1/restaurant/products`, `GET|PATCH|DELETE /api/v1/restaurant/products/{product}`, `PATCH /api/v1/restaurant/products/{product}/availability`
- `POST|DELETE /api/v1/restaurant/products/{product}/images`, `PATCH /api/v1/restaurant/products/{product}/images/{image}/primary`
- `POST|PATCH|DELETE /api/v1/restaurant/products/{product}/variations/{variation}` and `/extras/{extra}`
- `GET|POST /api/v1/restaurant/discounts`, `PATCH|DELETE /api/v1/restaurant/discounts/{discount}`
- `GET /api/v1/restaurant/audit-logs` — Paginated, tenant-scoped, read-only restaurant audit history.
- `GET /api/v1/restaurant/subscription`, `POST /api/v1/restaurant/subscription/payments`
- `GET|POST /api/v1/restaurant/support/tickets`, `POST /api/v1/restaurant/support/tickets/{supportTicket}/reply`
- `GET /api/v1/restaurant/menus` — Lists tenant digital menus with theme summary, version count, and menu-specific item counts (`menu.manage`).
- `GET /api/v1/restaurant/menu-themes` — Lists active Menu Studio themes with plan entitlement flag `allowed_for_plan` (`menu.manage`).
- `POST /api/v1/restaurant/menus` — Creates a new draft menu bounded by `PlanQuotaService` `max_menus` and `menu_studio_pro` theme tier (`tenant.operational`, `menu.manage`).
- `GET /api/v1/restaurant/menus/{menu}` — Returns Menu Studio workspace (`menu`, `versions`, `menu_categories`, `menu_products`, `themes`) (`menu.manage`).
- `PATCH /api/v1/restaurant/menus/{menu}/draft` — Validates and sanitizes `draft_config` via `MenuStudioSchemaValidator`, saves menu metadata/SEO/schedule, and records a `MenuVersion` snapshot (`menu.studio.edit`).
- `PATCH /api/v1/restaurant/menus/{menu}/catalog-order` — Updates `menu_categories` and `menu_products` sort order, visibility, and featured flags without mutating global catalog tables (`menu.studio.edit`).
- `POST /api/v1/restaurant/menus/{menu}/publish` — Promotes validated draft config to `published_config`, sets status `published`, bumps `published_version`, creates a published `MenuVersion`, and audits (`tenant.operational`, `menu.publish`).
- `POST /api/v1/restaurant/menus/{menu}/unpublish` — Reverts published menu back to `draft` (`menu.publish`).
- `POST /api/v1/restaurant/menus/{menu}/archive` — Archives a menu and removes default/active public visibility (`menu.manage`).
- `POST /api/v1/restaurant/menus/{menu}/duplicate` — Duplicates config and menu-specific category/product pivots into a new draft menu subject to `max_menus` (`tenant.operational`, `menu.manage`).
- `POST /api/v1/restaurant/menus/{menu}/versions/{version}/restore` — Restores a historical `MenuVersion` belonging to the same menu back into `draft_config` (`menu.studio.edit`).
- `POST /api/v1/restaurant/menus/{menu}/banner` — Securely uploads hero banner image into tenant storage and updates `draft_config.branding.banner_image_path` (`tenant.operational`, `menu.studio.edit`).
- `DELETE /api/v1/restaurant/menus/{menu}` — Soft-deletes a restaurant menu and records an audit event (`menu.manage`).
- `GET|POST /api/v1/restaurant/tables`, `PATCH|DELETE /api/v1/restaurant/tables/{table}` — Tenant-isolated floor zone/table CRUD, occupancy status, active toggle, quota enforcement, and cascade QR revocation (`tables.view` / `tables.manage`).
- `GET|POST /api/v1/restaurant/qr-codes`, `POST /api/v1/restaurant/qr-codes/{qrCode}/regenerate|revoke`, `GET /api/v1/restaurant/qr-codes/{qrCode}/download?format=svg|png` — Dynamic QR token generation, SVG/PNG downloads, token rotation, and revocation (`qr.view` / `qr.manage`).
- `GET /api/v1/restaurant/orders`, `GET /api/v1/restaurant/orders/{order}`, `PATCH /api/v1/restaurant/orders/{order}/status` — Tenant-scoped order list, item snapshots, timeline history, and server-validated `OrderStatus` lifecycle transitions (`orders.view`, `orders.manage`, `kitchen.view`, `kitchen.update`).

### Restaurant Portal Endpoints (Phase 6 — Kitchen Display System & Stations)
- `GET /api/v1/restaurant/kitchen/board` — Bounded active KDS board sorted by `priority_score` and order age (`kitchen.view` / `kitchen.orders.view`). Query params: `station_uuid`, `order_type` (`dine_in|takeaway|pickup`), `priority` (`normal|high|urgent`), `status` (`pending|accepted|preparing|ready`), `limit` (`10..200`).
- `GET /api/v1/restaurant/kitchen/statistics` — Lightweight board counters (`board_version`, `server_now`, `statistics`).
- `GET /api/v1/restaurant/kitchen/metrics` — Aggregated daily order counts and average per-station item prep times (`kitchen.metrics.view` / `kitchen.manage` / `reports.view`).
- `GET /api/v1/restaurant/kitchen/stations` — List tenant kitchen stations with assigned category/product relations (`kitchen.stations.view`).
- `POST /api/v1/restaurant/kitchen/stations` — Create kitchen station (`kitchen.stations.manage`).
- `PUT|PATCH /api/v1/restaurant/kitchen/stations/{station}` — Update station metadata or default flag by UUID or ID (`kitchen.stations.manage`).
- `DELETE /api/v1/restaurant/kitchen/stations/{station}` — Soft-delete non-last station while safely clearing category/product foreign keys (`kitchen.stations.manage`).
- `PUT /api/v1/restaurant/kitchen/stations/{station}/assignments` — Atomically assign deduplicated tenant-owned `category_ids` and `product_ids` to station (`kitchen.stations.manage`).
- `POST /api/v1/restaurant/kitchen/orders/{order}/confirm|start|ready|deliver` — Transactional server-validated KDS order state transitions (`kitchen.orders.update`). `/ready` requires all `requires_kitchen` items to be `completed` unless `override_incomplete: true` with `kitchen.manage`.
- `POST /api/v1/restaurant/kitchen/orders/{order}/cancel` — Manager-authorized KDS cancellation requiring `reason` (`kitchen.manage`).
- `POST /api/v1/restaurant/kitchen/items/{item}/start` — Start item timer and advance `pending`/`accepted` parent order once (`kitchen.items.update`).
- `POST /api/v1/restaurant/kitchen/items/{item}/complete` — Record `completed_at`, `completed_by`, and `prep_duration_seconds`; blocks duplicate completion (`422`) without auto-finishing the parent order (`kitchen.items.update`).
- `POST /api/v1/restaurant/kitchen/items/{item}/reopen` — Authorized reopen of completed item; reverts `ready` parent order back to `preparing` (`kitchen.manage`).

### Restaurant Portal Endpoints (Phase 7 — RestoFlow POS, Payments, Registers & Refunds)
- `GET /api/v1/restaurant/pos/catalog` — Categories, products (with variations/extras/images), currency config, and restaurant POS settings (`pos.view`). Supports `category_id`, `search` (name/SKU), `available_only`.
- `GET|POST /api/v1/restaurant/pos/customers` — Tenant-scoped customer directory lookup & quick registration (`pos.view` / `pos.sell`).
- `GET /api/v1/restaurant/pos/tables` — Active restaurant tables with open dine-in order summaries (`pos.view`).
- `POST /api/v1/restaurant/pos/preview` — Server-side integer minor-unit cart totals preview (`pos.view`).
- `POST /api/v1/restaurant/pos/checkout` — Idempotent transactional POS checkout (`pos.sell`, supports `Idempotency-Key`, split/cash/manual card/manual other tenders, `dine_in`/`takeaway`, KDS dispatch).
- `GET|POST /api/v1/restaurant/pos/held-carts`, `DELETE /api/v1/restaurant/pos/held-carts/{heldCart}` — Hold, list, and resume/discard cashier-scoped carts.
- `GET /api/v1/restaurant/pos/orders`, `GET /api/v1/restaurant/pos/orders/{order}` — Paginated POS & order sales history plus printable receipt payload (`pos.view`).
- `POST /api/v1/restaurant/pos/orders/{order}/payments` — Collect full, partial, or split balance payment against an unpaid/partially-paid order (`pos.sell` / `payments.manage`).
- `POST /api/v1/restaurant/pos/orders/{order}/refunds` — Initiate full, partial, or item-level refund (`pos.refunds.create`).
- `GET /api/v1/restaurant/pos/refunds`, `POST /api/v1/restaurant/pos/refunds/{refund}/approve` — List and manager-approve pending refunds with ledger compensation (`pos.refunds.approve`).
- `GET|POST /api/v1/restaurant/pos/registers`, `POST /api/v1/restaurant/pos/registers/{register}/open|close` — Cash register directory, shift opening with `Idempotency-Key`, and closing with variance reconciliation.
- `GET /api/v1/restaurant/pos/register-sessions`, `POST /api/v1/restaurant/pos/register-sessions/{session}/cash-in|cash-out`, `GET /api/v1/restaurant/pos/register-sessions/{session}/report` — Shift history, drawer cash movements, and immutable Z-report breakdown.
- `GET /api/v1/restaurant/pos/reports/daily` — Tenant-scoped daily POS sales report with explicit gross/net sales, discounts, refunds, tax totals, and cashier/register/method breakdowns (`pos.reports.view` / `reports.view`).

### Domain A: Customer Invoices & Credit Notes (Phase 8 — No `PUT`/`PATCH`/`DELETE`)
- `GET /api/v1/restaurant/invoices` — Tenant-scoped paginated list of issued customer invoices (`invoices.view`). Supports `search`, `document_status`, `invoice_type`.
- `POST /api/v1/restaurant/invoices/issue` — Issue immutable sequential invoice from an order (`invoices.issue`). Idempotent per order.
- `GET /api/v1/restaurant/invoices/{invoice}` — Detailed immutable invoice with items, credit notes, and payment allocations (`invoices.view`).
- `GET /api/v1/restaurant/invoices/{invoice}/receipt` — Structured thermal receipt payload (`58mm`/`80mm` browser print metadata).
- `GET /api/v1/restaurant/invoices/{invoice}/pdf?format=a4|thermal_80mm|thermal_58mm&locale=en|fr|ar` — Stream private PDF with `X-PDF-SHA256` checksum header (`invoices.download`).
- `GET /api/v1/restaurant/invoices/{invoice}/credit-notes` — List corrective credit notes for an invoice (`invoices.view`).
- `POST /api/v1/restaurant/invoices/{invoice}/credit-notes` — Create `full`, `partial`, or `item` credit note (`invoices.credit_notes.create`; auto-issued if actor holds `invoices.credit_notes.approve`, else `pending_approval`).
- `POST /api/v1/restaurant/credit-notes/{creditNote}/approve` — Approve pending credit note (`invoices.credit_notes.approve`).
- `GET /api/v1/restaurant/credit-notes/{creditNote}/pdf?locale=en|fr|ar` — Stream credit note PDF (`invoices.download`).

### Domain B: Platform Subscription Billing & Webhooks (Phase 8 — Strictly Isolated from POS)
- `GET /api/v1/platform/plans`, `GET /api/v1/platform/gateways` — Active SaaS plans and safe gateway catalog (`sandbox`, `manual`, `pending_credentials`).
- `GET /api/v1/platform/subscription` — Active subscription, quota usage/limits, pending scheduled changes, and recent events (`billing.view`). Accessible during `past_due`/`grace_period`/`suspended`.
- `POST /api/v1/platform/subscription/subscribe` — Subscribe to a plan and initialize checkout session (`billing.subscribe`).
- `POST /api/v1/platform/subscription/change-plan` — Immediate upgrade invoice or period-end scheduled downgrade (`billing.change_plan`).
- `POST /api/v1/platform/subscription/cancel` — Disable auto-renewal or cancel subscription (`billing.cancel`).
- `GET /api/v1/platform/billing/invoices`, `GET /api/v1/platform/billing/invoices/{platformInvoice}`, `GET /api/v1/platform/billing/invoices/{platformInvoice}/pdf` — Separate `PLAT-YYYY-NNNNNN` platform invoices & PDF downloads (`billing.invoices.view`).
- `GET /api/v1/platform/billing/payments`, `GET /api/v1/platform/billing/cycles` — Subscription payments and billing cycles (`billing.payments.view`).
- `POST /api/v1/webhooks/payments/{provider}` — Public HMAC-SHA256 signed webhook receiver with timestamp replay protection & atomic deduplication.
- Developer Admin (`/api/v1/developer/billing/*`): `GET /invoices`, `POST /invoices/{platformInvoice}/mark-paid`, `GET /webhooks`, `POST /process-cycles` (`platform.billing.*`).

### Phase 9 & 10: Mobile Distribution, 4K TV Signage & Executive Analytics
- `GET /api/v1/public/apps`, `GET /api/v1/public/apps/{app}/download` — App distribution metadata (Android APK artifact status + SHA-256 + iOS/Android PWA install details) and binary APK download when uploaded.
- `GET /api/v1/public/display/{token}` — Public 1080p/1440p/4K TV signage display payload resolving unguessable `tv_*` token cleanly (categories, dish imagery, slides, optional kitchen ready strip; zero PII).
- `GET|POST /api/v1/restaurant/signage/screens`, `PATCH|DELETE /api/v1/restaurant/signage/screens/{screen}`, `POST /api/v1/restaurant/signage/screens/{screen}/rotate-token`, `POST /api/v1/restaurant/signage/screens/{screen}/slides`, `DELETE /api/v1/restaurant/signage/screens/{screen}/slides/{slide}` — Tenant-scoped signage management (`signage.view` / `signage.manage`).
- `GET /api/v1/restaurant/analytics/overview?range=today|7d|30d|90d` — Tenant-scoped executive revenue, channel mix, payment breakdown, top products, hourly demand, KDS prep average, and QR conversion metrics (`reports.view` / `pos.reports.view`).
