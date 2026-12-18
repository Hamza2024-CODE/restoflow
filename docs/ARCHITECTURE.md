# Restaurant OS — System Architecture

## 1. Platform Vision & Core Principles

**Restaurant OS** is a multi-tenant, enterprise-grade Restaurant SaaS platform engineered with clean architecture boundaries inside a Laravel 12 MVC + REST API (`/api/v1`) core, paired with a Vue 3 + TypeScript + Tailwind CSS frontend and two native Flutter Android clients (`com.restaurantos.manager`, `com.restaurantos.kitchen`).

### Core Architectural Principles
1. **Strict Multi-Tenant Isolation**: Every tenant-owned record carries a non-nullable `restaurant_id` foreign key. Global scopes, middleware (`ResolveTenantContext`, `EnsureRestaurantMembership`, `EnsureActiveSubscription`), and Laravel Policies enforce strict tenant boundaries on every API and web request.
2. **Modular Domain Boundaries**: Controllers remain thin HTTP adapters validating input via `FormRequest` classes and returning API Resources. Business rules live inside stateless/transaction-safe `App\Services\*` domain services.
3. **Zero Trust Client Input**: Pricing, taxes, discounts, order totals, order state transitions, table ownership, QR token verification, and payment confirmations are computed and enforced strictly server-side inside database transactions.
4. **Hosting & Infrastructure Dual-Profile**:
   - **InfinityFree Compatibility Profile**: Pure PHP 8.2+ compatible dependencies, zero mandatory Redis/Supervisor/WebSocket daemons (database/file cache & queue fallback, configurable HTTP polling fallback for KDS/tracking), GD-based QR/image processing, and clean `htdocs/` public-root split packaging.
   - **VPS / Dedicated Production Profile**: Nginx + PHP-FPM 8.4 + MySQL 8.4 + Redis + Supervisor workers + scheduled cron jobs.
5. **Strict Iconography Policy**: Zero Unicode emojis anywhere in UI, API error messages, seed data, notifications, or documentation. Lucide Icons (web) and Material Symbols / vector icons (Flutter) are used exclusively.

---

## 2. Monorepo Structure

```
mata3im/
├── backend/                     # Laravel 12 MVC + /api/v1 + Vue 3/TS/Tailwind SPA
│   ├── app/
│   │   ├── Enums/               # OrderStatus, OrderType, SubscriptionStatus, PaymentStatus, RoleScope, etc.
│   │   ├── Http/
│   │   │   ├── Controllers/
│   │   │   │   ├── Api/V1/      # Versioned REST API controllers by domain
│   │   │   │   └── Web/         # SEO/SSR public routes & QR short resolvers
│   │   │   ├── Middleware/      # ResolveTenantContext, EnsurePlatformDeveloper, EnsureMfaVerified, AuditRequest, SetLocale
│   │   │   ├── Requests/        # FormRequest validation classes
│   │   │   └── Resources/       # API JSON resource transformers
│   │   ├── Models/              # Eloquent models with tenant scopes & relations
│   │   ├── Policies/            # Authorization policies per entity
│   │   ├── Services/            # Auth, MFA, Tenant, MenuStudio, Qr, Order, Kitchen, Invoice, Payment, Analytics
│   │   └── Support/             # Currency, Localization, SecurityAudit helpers
│   ├── database/
│   │   ├── migrations/          # Ordered InnoDB/UTF8MB4 schema migrations
│   │   └── seeders/             # Roles, Permissions, Plans, MenuThemes, DemoTenant seeders
│   ├── resources/
│   │   ├── js/                  # Vue 3 + TypeScript + Pinia + Vue Router + vue-i18n + Lucide
│   │   │   ├── apps/            # Public, Developer, Restaurant, Customer/TV experiences
│   │   │   ├── components/      # Shared design-system UI primitives
│   │   │   ├── composables/     # Auth, Tenant, Locale, Polling, Responsive helpers
│   │   │   ├── locales/         # ar.json, fr.json, en.json
│   │   │   └── router/          # Role-guarded SPA routes
│   │   └── views/               # Blade root shell & printable templates
│   └── tests/                   # Unit, Feature, API, Auth, Tenant Isolation & Security tests
├── mobile/
│   ├── restaurant_manager/      # Flutter app: com.restaurantos.manager (Phase 8)
│   └── kitchen_display/         # Flutter app: com.restaurantos.kitchen (Phase 9)
├── deploy/
│   ├── infinityfree/            # Shared hosting build/export scripts & .htaccess
│   └── vps/                     # Production Nginx/Supervisor/Cron templates
└── docs/                        # Technical, Database, Security, API & Deployment documentation
```

---

## 3. Four Independent Application Experiences

| Experience | Route Prefix (Web) | API Namespace | Auth Strategy |
|---|---|---|---|
| **A. Public Website** | `/` | `/api/v1/public/*` | Anonymous + Registration (`/api/v1/auth/register-restaurant`) |
| **B. Developer Portal** | `/developer/*` | `/api/v1/developer/*` | Separate login (`/developer/login`) + mandatory TOTP MFA + `platform_developer` scope |
| **C. Restaurant Management Portal** | `/app/*` (incl. `/kds`, `/studio`) | `/api/v1/restaurant/*`, `/api/v1/kitchen/*` | Sanctum session/token + `X-Restaurant-Id` or membership resolution + RBAC policies |
| **D. Customer QR & Tracking** | `/m/{slug}`, `/q/{token}`, `/track/{token}` | `/api/v1/storefront/*` | Anonymous QR/tracking tokens (no customer account required) |

---

## 4. Request & Tenant Resolution Lifecycle

1. **Locale Detection (`SetLocale` middleware)**: Resolves `X-Locale` header, query `?lang=`, authenticated user preference, or restaurant `default_locale` (`ar`, `fr`, `en`), setting `App::setLocale()` and exposing RTL/LTR metadata.
2. **Authentication**:
   - Web SPA uses Sanctum stateful cookies or Bearer tokens.
   - Flutter apps (`com.restaurantos.manager`, `com.restaurantos.kitchen`) use Sanctum Personal Access Tokens stored in encrypted device keystore (`flutter_secure_storage`), scoped with explicit client app abilities (`manager:*` vs `kitchen:*`).
3. **Developer Protection**:
   - Developer routes enforce `EnsurePlatformDeveloper` + `EnsureMfaVerified`.
   - A developer who passes password check receives only a short-lived MFA challenge token (`mfa:challenge` ability) until valid TOTP or single-use recovery code is verified.
4. **Tenant Isolation (`ResolveTenantContext`)**:
   - Extracts `restaurant_id` from route parameter or `X-Restaurant-Id` header.
   - Verifies an active `restaurant_memberships` record linking `auth()->id()` to that `restaurant_id` and checks restaurant status (`active` / `approved`, blocking `suspended` or `rejected` for write/operational paths as configured).
   - Binds `TenantContext` singleton in Laravel's service container so tenant-scoped models automatically filter by `restaurant_id`.
5. **Audit & Security Telemetry**:
   - All sensitive mutations (approvals, suspensions, MFA changes, payment verifications, role updates, order status updates) record immutable `audit_logs`.
   - Blocked cross-tenant access, privilege escalation attempts, invalid tracking tokens, and failed MFA checks record `security_events`.

---

## 5. Extension Points (Future Modules)

Phase 1 embeds non-intrusive extension hooks in schema and service interfaces:
- `restaurant_settings.future_modules` JSON registry for feature-flagging upcoming modules (delivery drivers, loyalty points, inventory/suppliers, recipe costing, multi-branch, reservations, POS hardware).
- `restaurants.metadata` JSON for custom domains and white-label parameters.
- `PaymentProviderInterface` adapter contract (Phase 7) enabling pluggable payment providers without touching order/invoice core services.
- `CurrencyAmount` helper using integer minor units (`BIGINT UNSIGNED`) across all monetary columns to seamlessly support multi-currency expansion later.
