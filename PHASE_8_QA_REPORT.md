# RestoFlow — Phase 8 QA Report
## Invoicing, Credit Notes, Subscription Billing & Payment Gateways

- **Branch**: `feat/phase-8-invoicing-subscriptions` (branched from `feat/phase-7-restoflow-pos` `7e04abd`)
- **Date**: 2026-12-18
- **Status**: Verified and Passing (web invoicing, credit notes, PDF generation, subscription billing, payment gateway adapters & webhook ingestion)

## 1. Delivered Scope

- **Domain A — Customer Invoicing & Credit Notes**:
  - Atomic tenant/type/year sequence engine (`InvoiceSequenceService`, configurable `{PREFIX}-{YYYY}-{SEQ:6}`).
  - Immutable customer invoices (`invoices`, `invoice_items`, `invoice_payment_allocations`), zero `PUT`/`PATCH`/`DELETE` routes, ORM `LogicException` mutation/delete guards, and legal/multilingual snapshots (`restaurant_snapshot`, `customer_snapshot`, `legal_snapshot`, `tax_breakdown`, `payment_snapshot`).
  - Full, partial, and item-level corrective credit notes (`credit_notes`, `credit_note_items`) with pending-approval reservation against concurrent over-crediting and optional `pos_refund_id` linkage.
- **PDF & Thermal Receipt Engine (`mpdf/mpdf v8.3.2` + `QrMatrixEncoder`)**:
  - Five formats: `a4`, `thermal_80mm`, `thermal_58mm`, `credit_note`, and `platform_invoice`.
  - Arabic RTL (`xbriyaz`), French LTR (`dejavusans`), and English LTR (`dejavusans`) with private tenant-safe storage and `X-PDF-SHA256` checksums.
- **Domain B — Platform Subscription Billing & Payment Gateways**:
  - Strict separation from restaurant POS customer invoices (`PLAT-YYYY-NNNNNN` sequence, `/api/v1/platform/*`, `/api/v1/developer/billing/*`).
  - Lifecycle statuses: `trial`, `pending`, `approved`, `active`, `past_due`, `grace_period`, `suspended`, `cancelled`, `expired`.
  - Month-end & leap-year safe cycle engine (`SubscriptionBillingService::computePeriodEnd`), unique `billing_cycles` period/idempotency constraints, scheduled downgrades, and `php artisan billing:process-cycles` hourly command.
  - Provider-neutral `SubscriptionPaymentGatewayInterface` with `SandboxTestGateway`, `ManualTransferGateway`, and `ChargilyPayV2Gateway` (marked `pending_credentials` locally).
  - Public HMAC-SHA256 webhook receiver (`POST /api/v1/webhooks/payments/{provider}`) with raw-body verification, timestamp replay tolerance, atomic deduplication (`payment_webhook_events`), and amount/currency verification.
- **Vue 3 / TypeScript UI**:
  - Views: `InvoiceListView`, `InvoiceDetailsView`, `InvoiceIssueView`, `CreditNoteView`, `SubscriptionOverviewView`, `SubscriptionPlansView`, `BillingHistoryView`.
  - Components: `InvoicePreview`, `InvoicePrintLayout`, `InvoiceFormatSelector`, `PlanComparison`, `SubscriptionStatus`.
  - Complete EN / FR / AR RTL localization with Lucide SVG icons exclusively.

## 2. Executed Verification Matrix

| Check | Result | Exact Observed Output |
| --- | --- | --- |
| PHPUnit SQLite (PHP 8.4.28) | PASS | `OK (106 tests, 1118 assertions)` |
| PHPUnit SQLite (PHP 8.2.4) | PASS | `OK (106 tests, 1118 assertions)` |
| PHPUnit MySQL 8.4 (PHP 8.4.28) | PASS | `OK (106 tests, 1118 assertions)` |
| PHPUnit MySQL 8.4 (PHP 8.2.4) | PASS | `OK (106 tests, 1118 assertions)` |
| Phase 8 Billing Suite (SQLite, PHP 8.4.28) | PASS | `OK (20 tests, 131 assertions)` |
| Vitest (`npm run test:ui`) | PASS | `22 passed (22)` files, `37 passed (37)` tests, `0` errors |
| TypeScript (`npx vue-tsc --noEmit`) | PASS | Exit code `0` |
| Vite Production Build (`npm run build`) | PASS | `✓ built in 2.08s` (`app-BfOBvdRo.js`, `app-BGe_wlN8.css`) |
| Laravel Pint (`--test`) | PASS | `{"tool":"pint","result":"passed"}` |
| Composer Security Audit | PASS | `No security vulnerability advisories found.` |
| Unicode Emoji Scan | PASS | `EMOJI_HITS: 0` |

## 3. Sample PDF Byte & Font Inspection

Generated locally in `/tmp/restoflow_pdf_inspect` using `PdfDocumentService` (zero external binaries/network):

| Sample | Bytes | Pages | Header | MediaBox (pt) | Embedded Fonts |
| --- | --- | --- | --- | --- | --- |
| `a4_ar` | 45,496 | 1 | `%PDF-1.4` | `0 0 595.280 841.890` | `MPDFAA+XBRiyaz`, `MPDFAA+XBRiyaz-Bold` |
| `a4_fr` | 78,815 | 1 | `%PDF-1.4` | `0 0 595.280 841.890` | `MPDFAA+DejaVuSans`, `MPDFAA+DejaVuSans-Bold`, `MPDFAA+XBRiyaz-Bold`, `MPDFAA+XBRiyaz` |
| `80mm_en` | 59,042 | 1 | `%PDF-1.4` | `0 0 226.772 841.890` | `MPDFAA+DejaVuSans`, `MPDFAA+DejaVuSans-Bold`, `MPDFAA+XBRiyaz` |
| `58mm_ar` | 41,156 | 1 | `%PDF-1.4` | `0 0 164.409 841.890` | `MPDFAA+XBRiyaz`, `MPDFAA+XBRiyaz-Bold` |

*Visual inspection*: Rendered `a4_ar.pdf` was inspected visually. Inspection identified an mPDF inheritance quirk where `color:#FFFFFF` on `<tr>` did not propagate to `<th>` cells, leaving dark table header text invisible. Fixed by setting explicit `background:#0F172A;color:#FFFFFF;` directly on every `<th>` element across A4, Credit Note, and Platform Invoice templates in `PdfDocumentService.php`, regenerated `a4_ar_fixed.pdf` (`47,048` bytes), and confirmed crisp white Arabic RTL column headers (`الصنف | الكمية | سعر الوحدة | المبلغ`), proper glyph shaping, QR rendering, and footer pagination (`صفحة 1 / 1`).

## 4. Documented Limitations & Honest Disclosures

- **Fiscal Compliance**: Invoice and receipt layouts are configurable commercial templates aligned with Decree 05-468 / Law 04-02 data fields (`RC`, `NIF`, `NIS`, `AI`, tax regime) and remain pending local statutory fiscal authority validation prior to live commercial deployment.
- **Thermal Printing**: Supports 58mm and 80mm browser-printable layouts and PDF exports. Direct native ESC/POS USB/Bluetooth/network drivers are not bundled.
- **Payment Gateways**: `ChargilyPayV2Gateway` is implemented against Chargily Pay API v2 specs and remains `pending_credentials` locally because live/test merchant API keys are not provisioned. `SandboxTestGateway` and `ManualTransferGateway` are active.
- **Database Triggers**: Because shared hosting (e.g., InfinityFree) frequently lacks MySQL `TRIGGER` / `SUPER` privileges, immutability is enforced via HTTP route omission, Policies, Service checks, and Eloquent lifecycle `LogicException` guards rather than DB-level triggers.
- **Recurring Billing Scheduler**: `billing:process-cycles` is scheduled hourly in `routes/console.php`, requiring cron (`php artisan schedule:run`) on VPS hosting; shared hosting environments without cron must invoke it manually or via the developer admin trigger endpoint.
- **Flutter Mobile Apps**: Restaurant Manager and Kitchen Display Flutter applications remain deferred to the mobile phases.
