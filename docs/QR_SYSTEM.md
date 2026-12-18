# Restaurant OS — Dynamic QR Code & Floor Table Architecture

## 1. Floor Table Management
- **Tenant Isolation**: Every row in `restaurant_tables` uses `BelongsToRestaurant` and `RestaurantTablePolicy` (`tables.view` / `tables.manage`).
- **Quota Governance**: `PlanQuotaService::assertCanAddTable()` enforces the restaurant plan's `max_tables` boundary.
- **Attributes & Operational Controls**:
  - `code` (`UNIQUE(restaurant_id, code)`), normalized uppercase, reclaimed cleanly on soft delete.
  - `zone` floor area grouping (e.g., Main Dining, Patio Terrace, Rooftop).
  - `capacity` seating capacity (`1..30`).
  - `status` (`available`, `occupied`, `reserved`, `disabled`) plus `is_active` toggle.
  - Soft-deleting a table via `TableManagementService::delete()` atomically revokes any active QR codes targeting that table.

## 2. Dynamic QR Token Architecture
- **Unguessable Tokens**: `QrCodeService` generates cryptographically random 64-hex-character tokens (`bin2hex(random_bytes(32))`) bound to `/q/{token}`. Internal numeric `restaurant_id`, `table_id`, and `menu_id` are never exposed inside QR URLs or public resolution JSON.
- **QR Types**:
  - `restaurant`: Opens restaurant's published default (or assigned) menu for browsing / takeaway / pickup.
  - `table`: Binds to a specific active restaurant table and unlocks server-verified `dine_in` ordering (`table_label_snapshot` stored immutably on checkout).
  - `takeaway`: Locks public takeaway / pickup ordering counter flow.
  - `campaign`: Targets promotional QR campaigns linked to published menus.
- **Lifecycle Controls**:
  - **Regenerate (`POST /api/v1/restaurant/qr-codes/{qrCode}/regenerate`)**: Rotates `token`, reactivates the QR code, invalidates previous printed tokens immediately (`404` on `/q/{oldToken}`), and records an audit event.
  - **Revoke (`POST /api/v1/restaurant/qr-codes/{qrCode}/revoke`)**: Immediately blocks resolution and checkout without losing scan history.

## 3. Pure-PHP QR Generation (SVG & PNG)
- `App\Services\QrMatrixEncoder` implements ISO/IEC 18004 Byte-mode QR encoding (Versions 1..10, Reed-Solomon ECC Level `M`, automated mask penalty selection).
- Generates crisp scalable `<svg>` XML (`image/svg+xml`) and true PNG raster binaries via PHP's built-in `gd` extension (`image/png`) without relying on external CLI tools or remote APIs, ensuring InfinityFree and offline compatibility.
- Printable card modals in `RestaurantQrCodesView.vue` render inline `data:image/svg+xml` previews (zero `v-html` usage) ready for native `@media print`.

## 4. Privacy-Preserving Scan Telemetry
- Every valid `/api/v1/public/qr/{token}` scan increments `qr_codes.scan_count` and records a row in `qr_scan_logs` storing an HMAC-SHA256 `ip_hash` keyed with `config('app.key')` alongside normalized locale and truncated user-agent.
