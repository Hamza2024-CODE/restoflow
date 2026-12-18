# Restaurant OS — Customer Ordering Engine & Order Lifecycle

## 1. Public Ordering Flow (`/q/{token}` and `/m/{restaurantSlug}/{menuSlug?}`)
- **No Account Required**: Guests scan a table or restaurant QR code (`/q/{token}`) or open a published digital menu (`/m/{slug}`), browse localized categories and items (`en`, `fr`, `ar` RTL), customize variations/extras/notes, apply coupon codes, and submit orders.
- **Reusable Renderer Composition**: `MenuRenderer.vue` supports optional `orderable` mode while keeping `MenuStudioView.vue` previews pure and side-effect free. `CustomerOrderingExperience.vue` manages cart state, coupon preview requests (`POST /api/v1/public/orders/preview-totals`), and idempotent checkout (`POST /api/v1/public/orders`).

## 2. Authoritative Server-Side Pricing & Anti-Tampering
- `PublicOrderRequest` explicitly marks `restaurant_id`, `table_id`, `subtotal_minor`, `discount_minor`, `tax_minor`, `service_charge_minor`, `total_minor`, `unit_price_minor`, and line price overrides as **`prohibited` (`422`)**.
- `OrderCalculationService` resolves:
  - Target restaurant & table exclusively from validated `qr_token` (or operational `restaurant_slug` for takeaway/pickup). Client-submitted `dine_in` without a valid active table QR is rejected.
  - Products by `uuid` or `id` strictly scoped to `$restaurant->id`, verifying `is_available = true`, category active state, and visibility in the active published menu's `menu_products` / `menu_categories`.
  - Variations belonging to that exact product (`override` or `delta` integer minor-unit math).
  - Extras belonging to that exact product (`1..max_quantity`, zero duplicate IDs in a line).
  - Active coupons (`percentage_bps` with optional `max_discount_minor`, or `fixed_minor`, respecting `min_order_minor` and atomic SQL `used_count < usage_limit` increment inside `DB::transaction()`).
  - Taxes (`tax_rate_bps` exclusive or inclusive) and service charges (`service_charge_bps`) from `restaurant_settings`.
- **Immutable Snapshots**: Product names, variation names, extras names/prices, and table labels are copied as JSON/string snapshots on `order_items` and `orders` so future price or catalog edits never alter past orders.

## 3. Idempotency & Duplicate Submission Protection
- Public checkout accepts `Idempotency-Key` header or `idempotency_key` body field normalized per `(restaurant_id, idempotency_key)` with a SHA-256 intent hash (`idempotency_hash`):
  - Exact retry with identical cart returns `200 OK` (`idempotent_replay: true`) with the already persisted order without charging coupons or inserting duplicate rows.
  - Reusing the same key with a modified cart returns `409 Conflict`.

## 4. Server-Validated Order Lifecycle & Guest Tracking
- `OrderStatus` state machine enforces legal transitions (`pending -> accepted|rejected|cancelled`, `accepted -> preparing|ready|cancelled`, `preparing -> ready|cancelled`, `ready -> completed|cancelled`, terminal states immutable).
- Role separation via `OrderPolicy` and `RestaurantOrderController`:
  - `kitchen_staff` (`kitchen.view`, `kitchen.update`) may advance kitchen states (`accepted`, `preparing`, `ready`) while final management/closure states (`rejected`, `cancelled`, `completed`) require `orders.manage`.
- Guests track orders at `/track/{trackingToken}` (`/api/v1/public/orders/track/{trackingToken}`) using an unpredictable 64-char `tracking_token` (`customer_phone` masked, zero numeric IDs leaked), with guest cancellation restricted solely to `pending` orders.
- **Notification Integration Points**: `OrderNotificationService` writes synchronous tenant notifications into `notifications` (`database` table) compatible with XAMPP, InfinityFree, and VPS polling without requiring WebSockets or background daemon queues; external email/FCM/webhook transports can be attached cleanly inside this service boundary.
