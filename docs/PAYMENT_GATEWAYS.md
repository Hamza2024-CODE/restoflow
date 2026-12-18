# RestoFlow — Payment Gateway Adapters & Webhook Security

## Provider-Neutral Contract

All platform subscription payment adapters implement `App\Contracts\SubscriptionPaymentGatewayInterface` and are registered in `App\Services\Billing\SubscriptionGatewayRegistry`.

Never store card PANs, CVVs, PINs, or payment secrets inside application tables or logs.

## Implemented Adapters

| Provider Code | Status | Automated Checkout | Notes |
| --- | --- | --- | --- |
| `sandbox_test` | `sandbox` | Yes | Deterministic test gateway for local development & automated QA. Uses HMAC-SHA256 webhook verification with timestamp replay protection. |
| `manual_transfer` | `manual` | No | Bank/CCP manual transfer workflow verified explicitly by a platform administrator via `/api/v1/developer/billing/invoices/{id}/mark-paid` or `/api/v1/developer/payments/{id}/verify`. |
| `chargily_v2` | `pending_credentials` | Only after credentials configured | Adapter built against **Chargily Pay API v2** (Algeria CIB via SATIM & Edahabia via Algérie Poste): `POST /checkouts`, Bearer secret key, HMAC-SHA256 `signature` webhook header, events `checkout.paid`, `checkout.failed`, `checkout.canceled`. Marked `pending_credentials` locally because no live merchant credentials exist. |

## Environment Configuration (`backend/config/services.php`)

```env
BILLING_DEFAULT_GATEWAY=sandbox_test
BILLING_WEBHOOK_TOLERANCE_SECONDS=300
BILLING_SANDBOX_WEBHOOK_SECRET=replace-with-strong-random-secret
BILLING_GRACE_PERIOD_DAYS=7
BILLING_PLATFORM_TAX_RATE_BPS=1900

CHARGILY_V2_ENABLED=false
CHARGILY_V2_MODE=test
CHARGILY_V2_BASE_URL=https://pay.chargily.dz/test/api/v2
CHARGILY_V2_PUBLIC_KEY=
CHARGILY_V2_SECRET_KEY=
CHARGILY_V2_WEBHOOK_SECRET=
CHARGILY_V2_LOCALE=fr
```

## Webhook Ingestion & Security Guarantees

Endpoint: `POST /api/v1/webhooks/payments/{provider}`

1. **Raw Body HMAC Verification**: Signatures are checked with `hash_equals()` over exact raw request bytes (`$request->getContent()`). Invalid signatures return HTTP `401` and never alter payment or subscription state.
2. **Replay Timestamp Tolerance**: For providers supplying `X-Webhook-Timestamp` (including `sandbox_test`), stale payloads older than `BILLING_WEBHOOK_TOLERANCE_SECONDS` are rejected with HTTP `401`.
3. **Atomic Deduplication**: `payment_webhook_events` enforces `UNIQUE(provider, external_event_id)`. Duplicate deliveries return HTTP `200` (`duplicate_ignored`) without re-processing settlement.
4. **Amount & Currency Verification**: Webhook `amount_minor` and `currency_code` are validated strictly against the issued `PlatformInvoice` before settlement (`422` rejection on mismatch).
5. **No Browser-Return Settlement**: Returning to `/app/billing?status=returned` never marks an invoice or subscription as paid.
6. **Sanitized Event Logs**: Only non-sensitive identifiers (`id`, `type`, `transaction_id`, `invoice_number`, `amount_minor`, `currency`) are stored in `payload_sanitized`.
