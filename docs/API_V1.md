# Restaurant OS — REST API (`/api/v1`) Specification

## Base Headers
- `Accept: application/json`
- `X-Locale`: `en` | `fr` | `ar` (or `?lang=ar`)
- `Authorization: Bearer <sanctum-token>` (for protected endpoints)
- `X-Restaurant-Id: <id>` (for multi-restaurant tenant isolation)

## Public Endpoints
- `GET /api/v1/health` — Service health, API version, resolved locale, RTL/LTR direction, and KDS transport driver.
- `GET /api/v1/public/plans` — Active SaaS subscription plans with localized names, quotas, and minor-unit formatted pricing.
- `GET /api/v1/public/demos` — Database-backed restaurant catalog demonstrations with categories, products, variations, and extras.
- `POST /api/v1/public/contact` — Validates and persists public contact inquiries (`contact_inquiries`).

## Tenant & Mobile Authentication (`/api/v1/auth/*`)
- `POST /api/v1/auth/register-restaurant` — Atomically provisions owner user, restaurant (`pending_approval`), settings, `restaurant_owner` membership, and initial trial/pending subscription.
- `POST /api/v1/auth/login` — Authenticates `tenant_member` accounts for `web`, `manager_android`, or `kitchen_android` (enforcing app-specific role separation and token tenant pinning).
- `GET /api/v1/auth/me` — Authenticated tenant user profile and active restaurant memberships.
- `POST /api/v1/auth/logout` — Revokes `ApiTokenSession` and deletes current Sanctum token.

## Developer Portal Authentication (`/api/v1/developer/auth/*`)
- `POST /api/v1/developer/auth/login` — Validates `platform_developer` credentials and issues an `mfa:setup` or `mfa:challenge` token.
- `POST /api/v1/developer/auth/mfa/setup` — Confirms initial TOTP code, enables MFA, and returns 8 single-use recovery codes.
- `POST /api/v1/developer/auth/mfa/verify` — Validates TOTP (with replay protection) or recovery code and issues an operational `platform:access` token.
- `POST /api/v1/developer/auth/logout` — Closes developer session.

## Protected Developer Portal Endpoints (`/api/v1/developer/*`)
Requires `auth:sanctum` + `developer` (`EnsurePlatformDeveloper`) + granular `permission:*`:
- `GET /api/v1/developer/me`, `GET /api/v1/developer/system/health`, `GET /api/v1/developer/dashboard`
- `GET /api/v1/developer/restaurants`, `GET /api/v1/developer/restaurants/{restaurant}`
- `POST /api/v1/developer/restaurants/{restaurant}/approve|reject|suspend|reactivate`
- `GET|POST /api/v1/developer/subscriptions`, `PATCH /api/v1/developer/subscriptions/{subscription}`
- `GET /api/v1/developer/plans`, `PATCH /api/v1/developer/plans/{plan}`
- `GET /api/v1/developer/payments`, `POST /api/v1/developer/payments/{subscriptionPayment}/verify|reject`
- `GET /api/v1/developer/users`, `PATCH /api/v1/developer/users/{user}/status`
- `GET /api/v1/developer/audit-logs`, `GET /api/v1/developer/security-events`, `GET /api/v1/developer/login-attempts`
- `GET /api/v1/developer/support/tickets`, `POST /api/v1/developer/support/tickets/{supportTicket}/reply`, `PATCH /api/v1/developer/support/tickets/{supportTicket}/status`
- `GET /api/v1/developer/support/inquiries`, `PATCH /api/v1/developer/support/inquiries/{contactInquiry}`
- `GET|PATCH /api/v1/developer/settings`

## Tenant-Isolated Restaurant Endpoints (`/api/v1/restaurant/*`)
Requires `auth:sanctum` + `tenant` (`ResolveTenantContext`) + `permission:*`:
- `GET /api/v1/restaurant/context` — Resolved restaurant details, active role, permissions, and active subscription summary.
- `GET /api/v1/restaurant/dashboard` — KPIs, active subscription, and plan usage quotas.
- `GET|PATCH /api/v1/restaurant/profile`, `POST /api/v1/restaurant/profile/media` — Profile, opening hours, legal/tax IDs, and secure logo/cover uploads.
- `GET|PATCH /api/v1/restaurant/settings` — Tax/service bps, order modes, KDS sound/polling, thermal paper width (`58`/`80` mm), locales.
- `GET /api/v1/restaurant/staff`, `GET /api/v1/restaurant/staff/roles`, `POST /api/v1/restaurant/staff`, `PATCH|DELETE /api/v1/restaurant/staff/{membership}`
- `GET|POST /api/v1/restaurant/categories`, `PATCH|DELETE /api/v1/restaurant/categories/{category}`
- `GET|POST /api/v1/restaurant/products`, `GET|PATCH|DELETE /api/v1/restaurant/products/{product}`, `PATCH /api/v1/restaurant/products/{product}/availability`
- `POST|DELETE /api/v1/restaurant/products/{product}/images`, `PATCH /api/v1/restaurant/products/{product}/images/{image}/primary`
- `POST|PATCH|DELETE /api/v1/restaurant/products/{product}/variations/{variation}` and `/extras/{extra}`
- `GET|POST /api/v1/restaurant/discounts`, `PATCH|DELETE /api/v1/restaurant/discounts/{discount}`
- `GET /api/v1/restaurant/audit-logs` — Paginated, tenant-scoped, read-only restaurant audit history.
- `GET /api/v1/restaurant/subscription`, `POST /api/v1/restaurant/subscription/payments`
- `GET|POST /api/v1/restaurant/support/tickets`, `POST /api/v1/restaurant/support/tickets/{supportTicket}/reply`
- `GET /api/v1/restaurant/menus`, `POST /api/v1/restaurant/menus` (`tenant.operational`), `GET /api/v1/restaurant/menus/{menu}`.
