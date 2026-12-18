# Restaurant OS — 10-Phase Delivery Roadmap

| Phase | Scope | Status |
|---|---|---|
| **Phase 1** | Architecture, project initialization, full MySQL 8 schema & seeders, authentication, mandatory Developer MFA, RBAC roles/permissions, tenant isolation foundation, `/api/v1` base contracts, Vue 3/TS/Tailwind/i18n/Lucide SPA shell, and security/auth test suite. | Completed |
| **Phase 2** | Public Website (13 pages, interactive demos, registration) & Protected Developer Administration Portal (MFA login, dashboard, restaurant approval/rejection/suspension, plan & subscription management, manual payment verification, support, audit/security/health logs). | Completed |
| **Phase 3** | Restaurant Management Portal & Strict Multi-Tenant Isolation (profile, branding, opening hours, staff & RBAC permissions, catalog categories/products/variations/extras/images, availability, discounts/coupons, settings). | Completed |
| **Phase 4** | MENU STUDIO Visual Menu Builder (drag-and-drop section & catalog ordering, theme presets, Pro quota enforcement, live 390px/768px/1280px/4K & AR/FR/EN preview, hero banner upload, drafts, publishing, version history/restore, SEO & schedules) & Public Digital Menu Rendering Engine (`/m/{restaurantSlug}/{menuSlug?}` SSR SEO/OG metadata + `/api/v1/public/menus/*`). | Completed |
| **Phase 5** | Dynamic QR System (Restaurant/Table/Takeaway/Campaign PNG/SVG/PDF/print labels, scan analytics, token revocation), Table Management, Customer Cart/Checkout & Unpredictable Token Order Tracking. | Pending |
| **Phase 6** | Kitchen Display System (KDS touch board columns, priority, sound notifications, auto-refresh/polling, fullscreen, prep time tracking) & Complete Order Management Lifecycle. | Pending |
| **Phase 7** | Immutable Invoices (PDF, thermal 58/80mm, A4, multilingual), Subscription Billing Workflows & Pluggable Payment Gateway Adapter Architecture (Cash + verified online provider adapters + signed webhooks + idempotency + refunds). | Pending |
| **Phase 8** | Flutter Restaurant Manager Android App (`com.restaurantos.manager`) with secure token storage, AR RTL/FR/EN, dashboard, orders, menu, tables/QR, invoices, staff, reports, signed APK/AAB. | Pending |
| **Phase 9** | Flutter Kitchen Display Android App (`com.restaurantos.kitchen`) with touch KDS board, sound alerts, fullscreen, reconnection & offline indicator, AR RTL/FR/EN, signed APK/AAB. | Pending |
| **Phase 10** | Advanced Analytics & Reporting, Dedicated 16:9 Large-Screen/4K TV Displays (digital menus, promotional signage, KDS boards), Query/Asset Optimization, Full Penetration/Security Test Suite & Deployment Profiles (InfinityFree + VPS). | Pending |
