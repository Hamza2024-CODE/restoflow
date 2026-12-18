# RestoFlow — Domain B: Platform Subscription Billing

## Lifecycle State Machine

`App\Enums\SubscriptionStatus` supports:
- `trial` — Active evaluation period (operations allowed until `trial_ends_at`).
- `pending` — Awaiting initial verified payment.
- `approved` — Legacy manually approved active state.
- `active` — Paid current billing cycle.
- `past_due` — Renewal cycle generated, awaiting settlement.
- `grace_period` — Configurable grace window (`platform.billing.grace_period_days`, default `7` days) keeping operations running while retries occur.
- `suspended` — Grace window expired without payment; tenant billing endpoints (`/api/v1/platform/*`) remain accessible so the owner can pay and reactivate.
- `cancelled` — Auto-renewal disabled or immediately terminated.
- `expired` — Period ended.

## Plans & Quota Snapshots

Plans are database-configured via `plans` (`free_trial`, `basic`, `professional`, `enterprise`). When a subscription starts or changes, a `plan_snapshot` JSON copy is saved on both `subscriptions` and `platform_invoices`, protecting historical billing from later catalog price changes.

- **Upgrades** issue a new `PlatformInvoice` immediately and upgrade entitlements upon verified payment settlement.
- **Downgrades** schedule `pending_plan_id`, `pending_billing_cycle`, and `scheduled_change_at` for the next cycle renewal so current paid entitlements are preserved until period end.

## Month-End & Leap-Year Cycle Math

`SubscriptionBillingService::computePeriodEnd()` uses `CarbonImmutable::addMonthsNoOverflow()` and `addYearsNoOverflow()` with anchor-day preservation:
- `2025-01-31` monthly -> `2025-02-28` -> `2025-03-31`
- `2024-01-31` monthly (leap year) -> `2024-02-29`
- `2024-02-29` yearly -> `2025-02-28`

`billing_cycles` enforces `UNIQUE(subscription_id, period_start, period_end)` and unique `idempotency_key` hashes so concurrent or repeated ticks never generate duplicate invoices.

## Recurring Scheduler & Hosting Compatibility

Command registered in `App\Console\Commands\ProcessSubscriptionBillingCycles`:

```bash
php artisan billing:process-cycles
```

Scheduled hourly in `routes/console.php` with `->withoutOverlapping()`.
- **Production VPS / Laravel-compatible host**: Configure system cron `* * * * * cd /path/to/backend && php artisan schedule:run >> /dev/null 2>&1`. No persistent queue worker or Redis is mandatory for core cycle generation.
- **Shared hosting (e.g., InfinityFree without cron)**: Use the developer portal manual trigger endpoint `POST /api/v1/developer/billing/process-cycles` or run the command manually via CLI. RestoFlow does **not** claim an automated daemon scheduler is active in shared hosting environments.
