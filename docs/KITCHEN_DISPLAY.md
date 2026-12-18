# RestoFlow Kitchen Display System (KDS) — Phase 6 Architecture

## 1. Overview
RestoFlow Kitchen (`/restaurant/kitchen`) is a responsive, high-contrast kitchen operations surface built for FHD (`1920x1080`), QHD (`2560x1440`), 4K UHD (`3840x2160`), tablet, and laptop displays in English LTR, French LTR, and Arabic RTL.

## 2. Board Structure & Order Lifecycle
Active orders are organized into four server-sorted columns while finished orders (`completed`, `cancelled`, `rejected`) automatically leave active board lanes:

1. **New Orders (`new` / `pending`)**: Freshly placed QR/counter orders awaiting kitchen acknowledgement or direct start.
2. **Confirmed (`confirmed` / `accepted`)**: Accepted tickets queued for kitchen stations.
3. **Preparing (`preparing`)**: Tickets actively being cooked; item-level timers track each dish.
4. **Ready (`ready`)**: Completed tickets awaiting floor pickup or handover.

### Strictly Enforced Ready Gate
- Completing an individual item (`POST /api/v1/restaurant/kitchen/items/{item}/complete`) sets `prep_duration_seconds` and updates item completion counts, **without** automatically flipping the parent order to `ready`.
- `POST /api/v1/restaurant/kitchen/orders/{order}/ready` requires all `requires_kitchen = true` items to have `kitchen_status = 'completed'`.
- Only an authorized manager/owner with `kitchen.manage` may supply `override_incomplete: true`, which marks incomplete kitchen items completed with override audit metadata in `order_status_history` and `audit_logs`.

## 3. Server-Authoritative Priority & Timing Engine (`KitchenPriorityService`)
The server calculates priority scores, priority labels, SLA delay detection, and timers using authoritative server UTC timestamps:

- **Manual Urgency**: `priority = 'urgent'` (`manual_urgent`) always receives top priority (`400+`).
- **Critical Overdue**: Delay `>= 5` minutes or elapsed time `>= 115%` of `estimated_prep_minutes` escalates automatically to `urgent` (`overdue_critical`).
- **High Priority**: Delay `> 0` (`delayed`), `manual_high`, or elapsed time `>= 70%` of `estimated_prep_minutes` (`approaching_sla`).
- **Dine-In Boost**: Dine-in tickets receive `+15` score prioritization ahead of identical-age takeaway tickets.
- **Frozen Clocks**: Once an order enters `ready`, `completed`, `cancelled`, or `rejected`, its waiting/preparation elapsed counters freeze at `ready_at`/`completed_at`/`cancelled_at` so page refreshes never inflate completed duration.

## 4. Controlled Polling Transport & Sound Alerts
- **Default Driver**: Polling via `useKitchenPolling` (`GET /api/v1/restaurant/kitchen/board`) works cleanly across XAMPP, InfinityFree shared hosting, and VPS environments without requiring Redis, Supervisor, or persistent WebSockets.
- **Adaptive Backoff & Overlap Protection**: Default interval from `restaurant_settings.kds_auto_refresh_seconds` (clamped `2s..60s`), exponential backoff on network errors (`max 30s`), slower interval when tab is `hidden`, immediate recovery fetch on tab return, and single in-flight mutex lock.
- **Synthesized Web Audio (`useKitchenSound`)**: Disabled until explicitly unlocked by user gesture; uses local Web Audio API oscillators (zero external sound APIs) and bounded `Set<string>` event deduplication keyed by ticket UUID + alert type (`new_order`, `urgent_order`, `delayed_order`, `cancelled_order`).

## 5. Display Modes & Deployment Compatibility
- Dark mode is enabled by default for high legibility under kitchen lighting, alongside a Light mode toggle, Comfortable/Compact density selector, Browser Fullscreen API toggle with graceful unsupported fallback banner, Screen Wake Lock progressive guard, and persistent Offline retry alert.
- Shared hosting profiles require only standard HTTPS + PHP/MySQL; WebSockets may optionally be plugged behind `restaurant_os.realtime.kds_driver` on VPS deployments.
