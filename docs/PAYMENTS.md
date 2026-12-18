# RestoFlow POS Payments & Controlled Refund Architecture

## 1. Pluggable Gateway Contract (`PaymentGatewayInterface`)
RestoFlow separates manual countertop tender capture from future online payment gateway integrations through `App\Contracts\PaymentGatewayInterface` and `PaymentGatewayRegistry`:
- `cash` (`CashPaymentGateway`, provider `pos_cash`): Validates positive applied amount, requires `received_minor >= amount_minor`, computes `change_due_minor`, and marks `affects_drawer = true`.
- `manual_card` (`ManualCardPaymentGateway`, provider `pos_manual_card`): Records external TPE card terminal approvals (`external_reference`) with `is_authenticated_online_payment = false`. Rejects full card PAN patterns (`12-19` digits) and `card_number`/`cvv`/`pin` keys (`422`) so sensitive cardholder credentials are never stored.
- `manual_other` (`ManualOtherPaymentGateway`, provider `pos_manual_other`): Records manually verified vouchers or instant transfers (`affects_drawer = false`).

## 2. Split & Partial Payments
- Multiple tenders may be submitted in a single checkout or payment collection request (e.g., `cash` + `manual_card` summing to `total_minor`).
- Currency consistency against `orders.currency_code` is strictly enforced (`422` on mismatch).
- Partial payments (`sum < total_minor`) and unpaid dine-in tabs (`defer_payment: true`) are governed by `restaurant_settings.pos_allow_partial_payment` and settled later via `POST /api/v1/restaurant/pos/orders/{order}/payments`.

## 3. Controlled Refunds & Tax Reversal (`PosRefundService`)
- Supports `full`, `partial`, and `item` (item-quantity prorated) refunds in `pos_refunds`.
- **Approval Gate**: When `restaurant_settings.pos_refund_requires_approval = true`, cashiers holding `pos.refunds.create` create `pending_approval` requests (`status = 'pending_approval'`), reserving remaining balance against concurrent over-refunding until a supervisor/manager (`pos.refunds.approve`) settles via `POST /api/v1/restaurant/pos/refunds/{refund}/approve`.
- Every completed refund executes `PaymentGatewayInterface::refundPayment` (honestly flagged `is_manual_settlement = true`), preserves original orders/payments intact, appends compensating `PaymentTransaction` + `CashRegisterTransaction` (`type = 'refund', direction = 'out'`) rows, prorates `tax_reversed_minor` and `service_reversed_minor`, and transitions payment status to `partially_refunded` or `refunded`.
