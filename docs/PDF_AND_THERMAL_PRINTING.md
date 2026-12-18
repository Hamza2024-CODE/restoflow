# RestoFlow — PDF Generation & Thermal Printing

## Rendering Engine

PDF generation is implemented in `App\Services\PdfDocumentService` using **`mpdf/mpdf` (`v8.3.2`)** with pure-PHP QR matrix embedding via `App\Services\QrMatrixEncoder` (zero external network calls, zero headless Chromium binaries, compatible with PHP 8.2+ and shared hosting with `gd`, `mbstring`, and `zlib`).

## Supported Formats

| Format Key | Page Size | Use Case | Margins (L/R/T/B) |
| --- | --- | --- | --- |
| `a4` | `210 × 297 mm` (A4) | Commercial invoice, multipage header/footer (`Page X / Y`) | `14 / 14 / 22 / 18 mm` |
| `thermal_80mm` | `80 × 297 mm` | Compact thermal receipt PDF & browser print | `4 / 4 / 5 / 5 mm` |
| `thermal_58mm` | `58 × 297 mm` | Narrow thermal receipt PDF & browser print | `3 / 3 / 4 / 4 mm` |
| `credit_note` | `A4` | Corrective credit note referencing original invoice | `14 / 14 / 22 / 18 mm` |
| `platform_invoice` | `A4` | B2B SaaS subscription invoice (`PLAT-YYYY-NNNNNN`) | `14 / 14 / 22 / 18 mm` |

## Multilingual & Arabic RTL Shaping

- **English (`en`)** and **French (`fr`)**: `ltr`, font `dejavusans`.
- **Arabic (`ar`)**: `rtl` (`SetDirectionality('rtl')`, `autoScriptToLang`, `autoLangToFont`, `biDirectional`), bundled TrueType Arabic shaping font `xbriyaz` (`XB Riyaz.ttf`) with `dejavusans` fallback.
- Every document reads from immutable JSON snapshots (`product_name`, `restaurant_snapshot`, `legal_snapshot`, `customer_snapshot`), so subsequent catalog edits or translation updates never rewrite historical documents.

## Storage & Integrity Hashing

Generated PDFs are stored on Laravel's private `local` disk (`storage/app/private/...`) partitioned by `restaurant_id` and `year`:
- `private/invoices/{restaurant_id}/{year}/{uuid}_{format}.pdf`
- `private/credit-notes/{restaurant_id}/{year}/{uuid}.pdf`
- `private/platform-invoices/{restaurant_id}/{year}/{uuid}.pdf`

Each response streams bytes through authenticated tenant-authorized API routes with `Cache-Control: private, no-store` and includes the SHA-256 checksum header `X-PDF-SHA256` matching `pdf_hash_sha256` in the database.

## Thermal Printing Limitation

RestoFlow provides compact **58mm and 80mm browser-printable layouts** (`InvoicePrintLayout.vue` using `window.print()`) and matching **PDF exports**. Direct native **ESC/POS** USB/Bluetooth/network hardware printer drivers are **not bundled** in Phase 8.
