# RestoFlow Cash Registers, Shifts & Ledger Reconciliation

## 1. Register & Shift Lifecycle (`CashRegisterService`)
- Each restaurant manages tenant-scoped physical or logical cash drawers (`cash_registers` with `UNIQUE(restaurant_id, code)` and configurable `requires_shift`).
- **Opening Shift**: `POST /api/v1/restaurant/pos/registers/{register}/open` locks the register row (`lockForUpdate()`), enforces a single active `open` session per register (`409` on concurrent duplicate open), honors `Idempotency-Key` replay safety, records an `opening` ledger entry, and audits `pos.register_session_opened`.
- **Shift Policy**: When `restaurant_settings.pos_require_open_register = true`, cashiers must have an active open shift before selling; restaurants running cash-drawerless workflows may disable `pos_require_open_register` (note: any physical `cash` tender still requires an active register session to prevent untracked cash).
- **Cashier Shift Ownership**: A cashier (`pos.registers.close`) may close only their own open session; supervisors/managers holding `pos.registers.reconcile` or `pos.registers.manage` may close and reconcile any staff member's session (`403` otherwise).

## 2. Append-Only Financial Ledger (`CashRegisterTransaction`)
- All financial movements (`opening`, `sale`, `refund`, `cash_in`, `cash_out`, `adjustment`) are recorded in `cash_register_transactions`.
- **Immutability Guard**: Both `CashRegisterService` and `CashRegisterTransaction::booted()` strictly forbid `updating` and `deleting` ledger rows (raising `LogicException`), requiring compensating entries for any correction.
- Cash drawer movements calculate `expected_cash_minor` cumulatively (`balance_after_minor`); `cash_out` and cash `refund` operations validate sufficient expected drawer cash before committing.
- Non-drawer tenders (`manual_card`, `manual_other`) append `affects_drawer = false` audit entries so shift Z-reports (`GET /api/v1/restaurant/pos/register-sessions/{session}/report`) show exact per-method totals without inflating physical cash expectations.
