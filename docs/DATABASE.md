# Restaurant OS — Database Architecture (MySQL 8 / InnoDB / UTF8MB4)

## Design Standards
- **Engine & Charset**: InnoDB, `utf8mb4`, `utf8mb4_unicode_ci`.
- **Monetary Values**: Stored exclusively as `BIGINT UNSIGNED` minor currency units (e.g., centimes/cents) alongside ISO-4217 `currency_code` (`CHAR(3)`). Tax/service rates stored in basis points (`INT UNSIGNED`, e.g. `1900` = `19.00%`).
- **Multilingual Content**: Translatable labels (`name`, `description`, `alt_text`) stored as validated JSON objects (`{"ar": "...", "fr": "...", "en": "..."}`).
- **Tenant Ownership**: Every tenant-owned table includes `restaurant_id` indexed and constrained with foreign keys.
- **Immutable Financial Snapshots**: `invoices` and `invoice_items` snapshot restaurant legal info, tax IDs, customer data, and item pricing at issue time so subsequent catalog or profile updates never mutate issued invoices.

---

## Entity Relationship Diagram (ERD)

```mermaid
erDiagram
    USERS ||--o{ USER_PLATFORM_ROLES : holds
    ROLES ||--o{ USER_PLATFORM_ROLES : assigned
    ROLES ||--o{ ROLE_PERMISSIONS : grants
    PERMISSIONS ||--o{ ROLE_PERMISSIONS : included_in
    USERS ||--o{ LOGIN_ATTEMPTS : logs
    USERS ||--o{ API_TOKEN_SESSIONS : owns

    RESTAURANTS ||--|| RESTAURANT_SETTINGS : configures
    RESTAURANTS ||--o{ RESTAURANT_MEMBERSHIPS : employs
    USERS ||--o{ RESTAURANT_MEMBERSHIPS : joins
    ROLES ||--o{ RESTAURANT_MEMBERSHIPS : scopes

    PLANS ||--o{ SUBSCRIPTIONS : defines
    RESTAURANTS ||--o{ SUBSCRIPTIONS : subscribes
    SUBSCRIPTIONS ||--o{ SUBSCRIPTION_PAYMENTS : settles

    MENU_THEMES ||--o{ MENUS : styles
    RESTAURANTS ||--o{ MENUS : owns
    MENUS ||--o{ MENU_VERSIONS : snapshots
    MENUS ||--o{ MENU_CATEGORIES : orders
    CATEGORIES ||--o{ MENU_CATEGORIES : referenced_in
    MENUS ||--o{ MENU_PRODUCTS : selects
    PRODUCTS ||--o{ MENU_PRODUCTS : featured_in
    RESTAURANTS ||--o{ CATEGORIES : organizes
    MENUS ||--o{ CATEGORIES : contains
    CATEGORIES ||--o{ PRODUCTS : groups
    PRODUCTS ||--o{ PRODUCT_IMAGES : displays
    PRODUCTS ||--o{ PRODUCT_VARIATIONS : sizes
    PRODUCTS ||--o{ PRODUCT_EXTRAS : modifies

    RESTAURANTS ||--o{ RESTAURANT_TABLES : manages
    RESTAURANTS ||--o{ DISCOUNTS : offers
    RESTAURANTS ||--o{ PROMOTIONAL_CAMPAIGNS : runs
    RESTAURANTS ||--o{ QR_CODES : issues
    RESTAURANT_TABLES ||--o{ QR_CODES : targets
    QR_CODES ||--o{ QR_SCAN_LOGS : records

    RESTAURANTS ||--o{ CUSTOMERS : serves
    RESTAURANTS ||--o{ ORDERS : receives
    CUSTOMERS ||--o{ ORDERS : places
    RESTAURANT_TABLES ||--o{ ORDERS : hosts
    ORDERS ||--o{ ORDER_ITEMS : contains
    ORDERS ||--o{ ORDER_STATUS_HISTORY : tracks
    ORDERS ||--|| INVOICES : bills
    INVOICES ||--o{ INVOICE_ITEMS : itemizes
    ORDERS ||--o{ PAYMENTS : collects
    PAYMENTS ||--o{ PAYMENT_TRANSACTIONS : logs

    RESTAURANTS ||--o{ SUPPORT_TICKETS : opens
    SUPPORT_TICKETS ||--o{ SUPPORT_TICKET_MESSAGES : threads
    USERS ||--o{ AUDIT_LOGS : triggers
    USERS ||--o{ SECURITY_EVENTS : audited
```

---

## Entity Groups (51 Tables incl. Laravel Infrastructure)

### 1. Identity, RBAC & Security
- `users`: Platform developers and restaurant staff accounts (`uuid`, `account_scope`, TOTP MFA fields, `locale`, `status`, `failed_login_count`, `locked_until`).
- `roles`: Named platform & restaurant roles (`platform_owner`, `platform_support`, `restaurant_owner`, `restaurant_manager`, `cashier`, `waiter`, `kitchen_staff`, `menu_editor`).
- `permissions`: Granular `module.action` permissions separated by `guard_scope` (`platform` vs `restaurant`).
- `role_permissions`: Composite-PK pivot connecting roles and permissions.
- `user_platform_roles`: Platform-level role bindings for developer/platform staff.
- `login_attempts`: Forensic tracking of all login attempts across `developer`, `restaurant`, `mobile_manager`, `mobile_kitchen`.
- `personal_access_tokens` & `api_token_sessions`: Sanctum tokens plus client app metadata (`web`, `manager_android`, `kitchen_android`), tenant pinning, and revocation timestamps.
- `audit_logs`: Immutable audit trail with `actor_id`, `restaurant_id`, `action`, `old_values`, `new_values`, IP, and request UUID.
- `security_events`: High-signal security incidents (`cross_tenant_blocked`, `mfa_failed`, `privilege_escalation_attempt`, `invalid_login_scope`, etc.).

### 2. Multi-Tenant Restaurants & Billing
- `restaurants`: Core tenant record (`uuid`, `slug`, `status`, legal/tax identifiers, `currency_code`, `default_locale`, `opening_hours` JSON, `metadata` JSON).
- `restaurant_memberships`: Unique `(restaurant_id, user_id)` linking users to restaurants with `role_id`, `status`, and optional permission overrides.
- `restaurant_settings`: 1:1 configuration per restaurant (tax bps, service charge bps, order prefix, KDS sound/polling config, thermal width, allowed order types, `future_modules`).
- `plans`: Configurable SaaS plans (`free_trial`, `basic`, `professional`, `enterprise`) with numeric quotas and feature flags.
- `subscriptions`: Tenant subscription lifecycle (`pending`, `approved`, `active`, `expired`, `suspended`, `cancelled`), activation method, and `plan_snapshot`.
- `subscription_payments`: Manual transfer/cash receipts and online gateway records verified by developer admins.

### 3. Menu Studio & Catalog
- `menu_themes`: Built-in curated theme schemas for Menu Studio (standard & `pro` tier schemas).
- `menus`: Restaurant menus with `status` (`draft`, `published`, `archived`), `default_locale`, `availability_schedule` JSON, `seo_meta` JSON, `draft_config` JSON, `published_config` JSON, `published_version`, and `display_mode` (`standard`, `tv_signage`, `kiosk`), indexed by `(restaurant_id, status, is_active)`.
- `menu_versions`: Versioned snapshots of Menu Studio JSON configs (`UNIQUE(menu_id, version_number)`).
- `menu_categories`: Tenant-scoped pivot (`restaurant_id`, `menu_id`, `category_id`, `sort_order`, `is_visible`) with `UNIQUE(menu_id, category_id)` enabling menu-specific category visibility and ordering without mutating `categories`.
- `menu_products`: Tenant-scoped pivot (`restaurant_id`, `menu_id`, `category_id`, `product_id`, `sort_order`, `is_visible`, `is_featured`) with `UNIQUE(menu_id, product_id)` enabling menu-specific dish ordering, hiding, and featuring without mutating `products`.
- `categories`: Ordered global menu categories with availability schedules and optional `kitchen_station_id` routing.
- `products`: Global menu items with minor-unit pricing, prep time, calories, allergens, tags, availability flags, and optional `kitchen_station_id` override.
- `product_images`, `product_variations`, `product_extras`: Normalized media, size pricing (`override`/`delta`), and modifiers.

### 4. Tables, QR Codes & Campaigns
- `restaurant_tables`: Physical tables/zones with `UNIQUE(restaurant_id, code)`, `status` (`available`, `occupied`, `reserved`, `disabled`), `is_active` toggle, and composite `(restaurant_id, is_active, sort_order)` index.
- `qr_codes`: Cryptographically random 64-char tokens for `restaurant`, `table`, `takeaway`, and `campaign` QR targets.
- `qr_scan_logs`: Privacy-preserving scan telemetry (`ip_hash`, `user_agent`, `scanned_at`).
- `promotional_campaigns`: Time-boxed promotions targeting QR, menu banners, and TV signage displays.

### 5. Customers, Discounts, Orders & Kitchen Display
- `customers`: Restaurant-scoped customer records keyed uniquely by `(restaurant_id, phone)`.
- `discounts`: Percentage/fixed discounts and coupon codes (`UNIQUE(restaurant_id, code)`).
- `kitchen_stations`: Tenant-scoped KDS prep lines (`UNIQUE(restaurant_id, code)`), color/icon metadata, default `GENERAL` fallback flag, and `(restaurant_id, is_active, sort_order)` index.
- `orders`: Authoritative server-calculated orders with `UNIQUE(restaurant_id, order_number)`, unpredictable 64-char `tracking_token`, `menu_id` reference, `UNIQUE(restaurant_id, idempotency_key)` + `idempotency_hash` replay protection, `order_type`, `status`, server `priority`/`priority_score`/`priority_reason`, `kitchen_received_at`, `delay_minutes`, `is_delayed`, `kds_updated_at`, lifecycle timestamps, and `orders_kds_priority_idx`.
- `order_items`: Snapshot of ordered product, variation, extras, station (`kitchen_station_id`, `station_name_snapshot`), `kitchen_status` (`pending|preparing|completed`), `requires_kitchen`, `started_at`, `completed_at`, `prep_duration_seconds`, operator user FKs (`started_by`, `completed_by`), unit prices, and line totals indexed by `order_items_kds_station_idx`.
- `order_status_history`: Full transition log for KDS metrics and public order tracking.

### 6. POS Cash Registers, Shifts, Refunds, Invoices & Support
- `cash_registers`: Physical/logical POS drawers (`UNIQUE(restaurant_id, code)`, `requires_shift`).
- `cash_register_sessions`: Shift lifecycle (`open`, `closed`, `reconciled`), opening/expected/actual/difference minor balances, closing snapshot JSON, and `UNIQUE(restaurant_id, idempotency_key)`.
- `cash_register_transactions`: Immutable append-only ledger (`opening`, `cash_in`, `cash_out`, `sale`, `refund`, `adjustment`) with `balance_after_minor` running drawer totals; updates/deletes are blocked in ORM (`LogicException`).
- `pos_refunds`: Compensating refund requests/settlements (`full`, `partial`, `item`), `tax_reversed_minor`, `service_reversed_minor`, `is_manual_settlement`, requester/approver audit FKs, and `UNIQUE(restaurant_id, idempotency_key)`.
- `pos_held_carts`: Cashier-scoped parked carts awaiting resume.
- `invoices` & `invoice_items`: Immutable fiscal snapshots (`UNIQUE(restaurant_id, invoice_number)`, `UNIQUE(restaurant_id, invoice_type, sequence_year, sequence_number)`, `paid_minor`, `remaining_minor`, `credited_minor`, `document_status`, `legal_snapshot`, `payment_snapshot`, `pdf_hash_sha256`, `is_immutable`).
- `invoice_sequences`: Atomic tenant/type/year counters (`UNIQUE(restaurant_id, document_type, sequence_year)`).
- `credit_notes` & `credit_note_items`: Immutable corrective credit notes referencing `invoices` (`UNIQUE(restaurant_id, credit_note_number)`, optional `pos_refund_id` link).
- `invoice_payment_allocations`: Pivot linking captured `payments` to issued `invoices` (`UNIQUE(invoice_id, payment_id)`).
- `subscription_items`, `billing_cycles` (`UNIQUE(subscription_id, period_start, period_end)` & unique `idempotency_key`), `platform_invoices` (unique `PLAT-YYYY-NNNNNN` sequence isolated from POS), `subscription_events`, `subscription_usage_snapshots`, and `payment_webhook_events` (`UNIQUE(provider, external_event_id)`).
- `restaurant_settings`: Extended with `legal_entity_form`, `statistical_id_nis`, `tax_article_number`, `share_capital_text`, `tax_regime`, `invoice_prefix`, `credit_note_prefix`, `invoice_number_format`, `legal_footer_note`.
- `subscriptions`: Extended with `past_due_at`, `grace_ends_at`, `pending_plan_id`, `pending_billing_cycle`, `scheduled_change_at`, `auto_renew`, `billing_retry_count`, `last_retry_at`, `next_billing_at`.
- `signage_screens` & `signage_slides` (Phase 10): Tenant-scoped 1080p/1440p/4K digital signage screens (`UNIQUE(restaurant_id, code)`, unique 64-char `public_token`) and playlist slides referencing categories/products and promo banners.
- `payments` & `payment_transactions`: Idempotent payment adapter records (`UNIQUE(idempotency_key)`), POS session/cashier linkage, `received_minor`, `change_due_minor`, and sanitized transaction logs.
- `notifications`: Tenant-indexed Laravel notifications.
- `support_tickets` & `support_ticket_messages`: Restaurant-to-developer support ticketing.
- `contact_inquiries`: Public website contact form submissions persisted for developer triage.
- `platform_settings`: Global platform configuration keys.
