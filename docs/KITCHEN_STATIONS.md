# RestoFlow Kitchen Stations & Routing — Phase 6 Architecture

## 1. Overview
Kitchen stations partition order tickets across physical prep lines (`GENERAL`, `GRILL`, `PIZZA`, `HOT_KITCHEN`, `COLD_KITCHEN`, `DESSERT`, `DRINKS`, or custom tenant stations) strictly scoped by `restaurant_id`.

## 2. Database Ownership & Fallback Resolution
- Each station lives in `kitchen_stations` (`UNIQUE(restaurant_id, code)` where active, UUID public routing, color hex `#RRGGBB`, Lucide icon identifier, `is_default`, `is_active`, `sort_order`).
- Every restaurant automatically provisions a default `GENERAL` fallback station (`is_default = true`, `is_active = true`).
- Both `categories.kitchen_station_id` and `products.kitchen_station_id` support optional routing with `nullOnDelete()` so removing a station never deletes menu catalog items.
- **Precedence at Checkout (`KitchenStationService::resolveForProduct`)**:
  1. Product-level `products.kitchen_station_id` (if active in the same restaurant).
  2. Category-level `categories.kitchen_station_id` (if active in the same restaurant).
  3. Restaurant default `is_default = true` station (`GENERAL`).
- At checkout, `OrderCalculationService` snapshots `order_items.kitchen_station_id` and `order_items.station_name_snapshot` so historical tickets remain intact if stations are later renamed or deleted.

## 3. Station Permissions (`KitchenStationPolicy` & `RolesAndPermissionsSeeder`)
- `kitchen.stations.view`: View station tabs & station filters (`restaurant_owner`, `restaurant_manager`, `kitchen_manager`, `kitchen_staff`, read-only `cashier`).
- `kitchen.stations.manage` / `kitchen.manage`: Create, edit, activate/deactivate, soft-delete non-last stations, and assign categories/products (`restaurant_owner`, `restaurant_manager`, `kitchen_manager`).
- Assignment endpoint (`PUT /api/v1/restaurant/kitchen/stations/{station}/assignments`) validates that every category and product ID belongs strictly to the authenticated restaurant, deduplicates arrays, and updates assignments inside a database transaction with audit logging.
