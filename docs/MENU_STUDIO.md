# Restaurant OS — MENU STUDIO Architecture & Public Digital Menu Engine

## Overview

Phase 4 introduces **Menu Studio**, a multi-tenant visual builder and public rendering engine allowing each restaurant to customize, version, preview across screen targets, and publish multiple digital menus without writing HTML/CSS/JavaScript and without mutating its global product catalog.

## Backend Architecture

### Database Extensions (`2026_12_18_200001_add_menu_studio_fields_and_pivots.php`)
- **`menus` additions**: `status` (`draft | published | archived`), `default_locale`, `availability_schedule` (JSON), `seo_meta` (JSON), and composite index `(restaurant_id, status, is_active)`.
- **`menu_categories`**: Tenant-scoped pivot (`restaurant_id`, `menu_id`, `category_id`, `sort_order`, `is_visible`) keeping per-menu category order and visibility isolated from global `categories`.
- **`menu_products`**: Tenant-scoped pivot (`restaurant_id`, `menu_id`, `category_id`, `product_id`, `sort_order`, `is_visible`, `is_featured`) keeping per-menu product ordering, hiding, and chef-highlight flags isolated from global `products`.

### Services & Security
- **`MenuStudioSchemaValidator`**: Enforces strict schema version `1`, validates 6-digit `#RRGGBB` hex palette tokens, restricts font families to vetted typography lists (including `Cairo` & `Tajawal` for Arabic), constrains section/card/layout enums, blocks forbidden payload keys (`custom_css`, `custom_js`, `raw_html`, `script`, `onclick`, `onerror`, `onload`), blocks `<script` or `javascript:` values, rejects traversal/unsafe image paths, and sanitizes localized text maps via `strip_tags`.
- **`MenuStudioService`**: Manages menu workspace loading (`syncMissingCatalogItems`), unique per-tenant slug collision generation, menu duplication, validated draft saving with revision history snapshots (`menu_versions`), catalog ordering (`applyCatalogOrdering`) verifying tenant ownership of every `category_id` and `product_id`, publish/unpublish/archive transitions, version restoration, secure hero banner upload via `FileUploadService`, and security audit logging (`audit_logs`).
- **`PlanQuotaService`**: Enforces `max_menus` limits per restaurant subscription plan and restricts `tier === 'pro'` themes (`bistro_noir`) to plans with `menu_studio_pro = true`.
- **`MenuRenderingService` & `PublicMenuWebController`**: Resolves public requests at `/m/{restaurantSlug}/{menuSlug?}` (SSR SEO `<title>`, `<meta name="description">`, `og:*`, `<link rel="canonical">`) and `/api/v1/public/menus/{restaurantSlug}/{menuSlug?}`. Enforces operational restaurant status (`active`/`approved`), `published` + `is_active` menu state, active `availability_schedule` window in the restaurant's timezone, and strips private restaurant/internal fields.

## Frontend Architecture

- **`MenuRenderer.vue`** (`resources/js/components/menu/MenuRenderer.vue`): Reusable XSS-safe responsive renderer (360px through 4K 16:9) driven purely by CSS custom properties and Vue text interpolation. Supports Arabic RTL (`dir="rtl"`) & French/English LTR, live search filtering, category navigation (`sticky_pills`, `tabs_underline`, `sidebar_list`), configurable card styles and image placement, controlled GSAP entrance animations, and an accessible Product Detail modal displaying variations and extras.
- **`RestaurantMenusView.vue`** (`resources/js/views/restaurant/RestaurantMenusView.vue`): Manage restaurant menus, create from standard/pro themes respecting plan quotas, duplicate, publish/unpublish, archive, and launch Menu Studio.
- **`MenuStudioView.vue`** (`resources/js/views/restaurant/MenuStudioView.vue`): Interactive split-pane builder with 5 workspaces (`Design`, `Sections`, `Menu Items`, `SEO & Schedule`, `Versions`), drag-and-drop plus accessible arrow-button reordering, hero banner upload, and live multi-device (`390px` Mobile, `768px` Tablet, `1280px` Desktop, `4K 16:9`) + `EN`/`FR`/`AR` preview toolbar.
- **`PublicMenuView.vue`** (`resources/js/views/public/PublicMenuView.vue`): Public digital menu SPA view supporting multilingual switching, menu switching, SEO document title syncing, loading skeleton, and clean 404 unavailable states.
