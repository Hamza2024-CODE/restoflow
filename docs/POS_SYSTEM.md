# RestoFlow POS — Point of Sale Architecture & Financial Specification

## 1. Overview
RestoFlow POS (`/restaurant/pos`) provides a touch-first multi-tenant cashier terminal supporting `dine_in` and `takeaway` workflows, held/resumed carts, server-authoritative financial calculations, split tenders, printable browser receipts, daily sales summaries, and direct synchronization with **RestoFlow Kitchen (KDS)**.

## 2. Authoritative Financial Precision Model (`MoneyMath` & `FinancialCalculationService`)
- All monetary arithmetic executes in **integer minor units** (`int`) using deterministic half-up integer division (`MoneyMath::halfUpDiv`) without IEEE-754 floating-point drift.
- Multi-currency precision honors `restaurants.currency_code` and `restaurants.currency_minor_unit` (e.g., `2` for DZD/EUR, `3` for TND/KWD, `0` for zero-decimal currencies) and snapshots these parameters on each order (`currency_minor_unit_snapshot`, `tax_inclusive_snapshot`, `tax_rate_bps_snapshot`, `service_charge_bps_snapshot`).

### Tax-Exclusive vs. Tax-Inclusive Formulas
Given `subtotal_minor = sum((unit_price_minor + extras_unit_minor) * quantity)` and `taxable_base = max(0, subtotal_minor - discount_minor)`:
- **Tax-Exclusive (`tax_inclusive = false`)**:
  - `tax_minor = round_half_up(taxable_base * tax_rate_bps / 10000)`
  - `service_charge_minor = round_half_up(taxable_base * service_charge_bps / 10000)`
  - `total_minor = taxable_base + tax_minor + service_charge_minor`
- **Tax-Inclusive (`tax_inclusive = true`)**:
  - `net_before_tax = round_half_up(taxable_base * 10000 / (10000 + tax_rate_bps))`
  - `tax_minor = taxable_base - net_before_tax`
  - `service_charge_minor = round_half_up(taxable_base * service_charge_bps / 10000)`
  - `total_minor = taxable_base + service_charge_minor`

## 3. Order Types, Table Concurrency & KDS Integration
- `PosCheckoutService::checkout` executes inside `DB::transaction` with `Idempotency-Key` payload hashing (`409` on mismatch, `200` idempotent replay on identical retry).
- `dine_in` orders acquire a `lockForUpdate()` row lock on `restaurant_tables`: disabled or reserved tables are rejected (`422`), and already `occupied` tables reject concurrent assignment unless `allow_occupied_table: true` is explicitly passed. Newly assigned `available` tables transition atomically to `occupied`.
- All POS orders create immutable `OrderItem` snapshots (product, variation, extras, and `KitchenStationService` station routing) and transition immediately to `OrderStatus::ACCEPTED` + `OrderNotificationService::notifyOrderCreated`, appearing live on `/restaurant/kitchen`.

## 4. Known Limitations (Receipt Printing Foundation)
- Phase 7 delivers structured receipt data (`receipt` payload + `PosReceiptPreview.vue` browser `window.print()` CSS ticket).
- Direct ESC/POS hardware drivers, thermal 58/80mm byte-stream rendering, server PDF invoice generation, and immutable fiscal `invoices` sequences remain scheduled for the dedicated Invoicing phase.
