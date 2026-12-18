# Restaurant OS — Security Architecture & Controls

## Security Posture Statement
No software system is 100% immune to attack. Restaurant OS applies defense-in-depth, least privilege, and server-side authority so that untrusted client inputs cannot bypass tenant boundaries, pricing logic, or authorization policies.

## Implemented & Planned Controls
1. **Authentication & Credential Hygiene**
   - Passwords hashed with Argon2id / bcrypt via Laravel `Hash::make()`.
   - Separate authentication portals and API endpoints for Platform Developers (`/developer/login`, `/api/v1/developer/auth/*`) versus Restaurant Users (`/login`, `/api/v1/auth/*`).
   - Account lockout / progressive rate limiting (`RateLimiter`) and `login_attempts` forensic logging.
2. **Mandatory Multi-Factor Authentication (Developer Owner)**
   - Platform developer accounts require TOTP MFA verification before receiving operational `platform:*` session/token access.
   - TOTP secrets and single-use recovery codes are encrypted at rest via Laravel `Crypt` (`APP_KEY`).
   - Two-stage login issues a restricted `mfa:challenge` token until MFA verification succeeds.
3. **Authorization & Multi-Tenant Isolation**
   - Strict separation between `platform` guard scope and `restaurant` guard scope.
   - `ResolveTenantContext` validates both user membership in `restaurant_memberships` and restaurant operational status.
   - Cross-tenant resource access attempts are denied (`403`/`404`) and recorded in `security_events`.
4. **Input Validation, XSS, CSRF & SQL Injection Prevention**
   - All writes go through strict `FormRequest` validation.
   - Eloquent parameterized queries exclusively; zero unescaped raw SQL interpolation.
   - Menu Studio accepts strictly validated JSON schema nodes — raw user `<script>`, HTML, or CSS injection is rejected and never executed.
5. **Payment & Order Integrity**
   - Totals, taxes, and discounts are calculated exclusively on the server inside DB transactions.
   - Order status transitions are enforced through an explicit state machine (`OrderStatus::canTransitionTo`).
   - Payment webhooks require cryptographic signature verification and idempotency keys; client return URLs never mark orders as paid.
6. **File Upload & Secret Hygiene**
   - Strict MIME inspection, randomized filenames, private vs public storage separation, and `.htaccess` protections against PHP execution in upload paths.
   - `.env`, `vendor/`, `storage/`, and credentials are never exposed in public document roots.
