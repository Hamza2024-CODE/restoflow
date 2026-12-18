<?php

namespace App\Services;

use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\CashRegisterTransaction;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashRegisterService
{
    public function __construct(
        private readonly SecurityAuditService $audit,
    ) {}

    /**
     * @return Collection<int, CashRegister>
     */
    public function listRegisters(Restaurant $restaurant): Collection
    {
        return CashRegister::query()
            ->where('restaurant_id', $restaurant->id)
            ->with(['openSession.opener:id,name,email'])
            ->orderBy('id')
            ->get();
    }

    public function createRegister(Restaurant $restaurant, array $data, User $actor, Request $request): CashRegister
    {
        $code = mb_strtoupper(trim((string) $data['code']));
        if (CashRegister::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->where('code', $code)
            ->whereNull('deleted_at')
            ->exists()) {
            throw ValidationException::withMessages(['code' => ["Cash register code [{$code}] already exists in this restaurant."]]);
        }

        return DB::transaction(function () use ($restaurant, $data, $code, $actor, $request) {
            $trashed = CashRegister::withTrashed()
                ->where('restaurant_id', $restaurant->id)
                ->where('code', $code)
                ->whereNotNull('deleted_at')
                ->first();
            if ($trashed) {
                $trashed->forceFill(['code' => $code.'-DEL-'.$trashed->id])->save();
            }

            $register = CashRegister::create([
                'restaurant_id' => $restaurant->id,
                'code' => $code,
                'name' => $data['name'],
                'location' => isset($data['location']) ? trim(strip_tags((string) $data['location'])) : null,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                'requires_shift' => array_key_exists('requires_shift', $data) ? (bool) $data['requires_shift'] : true,
            ]);

            $this->audit->recordAudit(
                'pos.register_created',
                'restaurant_user',
                $actor,
                $restaurant->id,
                CashRegister::class,
                $register->id,
                null,
                ['code' => $register->code],
                $request
            );

            return $register;
        });
    }

    public function openSession(
        CashRegister $register,
        int $openingBalanceMinor,
        User $actor,
        ?string $idempotencyKey,
        Request $request
    ): CashRegisterSession {
        if ($openingBalanceMinor < 0) {
            throw ValidationException::withMessages(['opening_balance_minor' => ['Opening cash balance cannot be negative.']]);
        }

        $idem = $idempotencyKey ? trim($idempotencyKey) : null;
        if ($idem) {
            $existing = CashRegisterSession::withoutGlobalScopes()
                ->where('restaurant_id', $register->restaurant_id)
                ->where('idempotency_key', $idem)
                ->first();
            if ($existing) {
                if ((int) $existing->cash_register_id !== (int) $register->id
                    || (int) $existing->opening_balance_minor !== $openingBalanceMinor) {
                    abort(409, 'Register open idempotency key reused with conflicting payload.');
                }

                return $existing->load(['cashRegister', 'opener:id,name,email']);
            }
        }

        return DB::transaction(function () use ($register, $openingBalanceMinor, $actor, $idem, $request) {
            /** @var CashRegister $lockedRegister */
            $lockedRegister = CashRegister::withoutGlobalScopes()
                ->where('restaurant_id', $register->restaurant_id)
                ->lockForUpdate()
                ->findOrFail($register->id);

            if (! $lockedRegister->is_active) {
                throw ValidationException::withMessages(['register' => ['This cash register is inactive.']]);
            }

            if ($idem) {
                $existing = CashRegisterSession::withoutGlobalScopes()
                    ->where('restaurant_id', $lockedRegister->restaurant_id)
                    ->where('idempotency_key', $idem)
                    ->lockForUpdate()
                    ->first();
                if ($existing) {
                    if ((int) $existing->cash_register_id !== (int) $lockedRegister->id
                        || (int) $existing->opening_balance_minor !== $openingBalanceMinor) {
                        abort(409, 'Register open idempotency conflict.');
                    }

                    return $existing->load(['cashRegister', 'opener:id,name,email']);
                }
            }

            $activeSession = CashRegisterSession::withoutGlobalScopes()
                ->where('restaurant_id', $lockedRegister->restaurant_id)
                ->where('cash_register_id', $lockedRegister->id)
                ->where('status', 'open')
                ->lockForUpdate()
                ->first();

            if ($activeSession) {
                abort(409, 'An active shift session is already open on this cash register.');
            }

            $restaurant = Restaurant::query()->findOrFail($lockedRegister->restaurant_id);
            $now = now();

            $session = CashRegisterSession::create([
                'restaurant_id' => $restaurant->id,
                'cash_register_id' => $lockedRegister->id,
                'opened_by' => $actor->id,
                'status' => 'open',
                'currency_code' => $restaurant->currency_code,
                'opening_balance_minor' => $openingBalanceMinor,
                'expected_cash_minor' => $openingBalanceMinor,
                'opened_at' => $now,
                'idempotency_key' => $idem,
            ]);

            CashRegisterTransaction::create([
                'restaurant_id' => $restaurant->id,
                'cash_register_id' => $lockedRegister->id,
                'cash_register_session_id' => $session->id,
                'actor_id' => $actor->id,
                'type' => 'opening',
                'payment_method' => 'cash',
                'direction' => 'in',
                'affects_drawer' => true,
                'amount_minor' => $openingBalanceMinor,
                'balance_after_minor' => $openingBalanceMinor,
                'currency_code' => $restaurant->currency_code,
                'reason' => 'Shift opening float',
                'reference' => $session->uuid,
                'occurred_at' => $now,
                'created_at' => $now,
            ]);

            $this->audit->recordAudit(
                'pos.register_session_opened',
                'restaurant_user',
                $actor,
                $restaurant->id,
                CashRegisterSession::class,
                $session->id,
                null,
                ['register_code' => $lockedRegister->code, 'opening_balance_minor' => $openingBalanceMinor],
                $request
            );

            return $session->load(['cashRegister', 'opener:id,name,email']);
        });
    }

    public function recordCashMovement(
        CashRegisterSession $session,
        string $type,
        int $amountMinor,
        string $reason,
        User $actor,
        Request $request
    ): CashRegisterTransaction {
        if (! in_array($type, ['cash_in', 'cash_out', 'adjustment'], true)) {
            throw ValidationException::withMessages(['type' => ['Unsupported cash drawer movement type.']]);
        }

        if ($amountMinor <= 0) {
            throw ValidationException::withMessages(['amount_minor' => ['Movement amount must be strictly positive.']]);
        }

        return DB::transaction(function () use ($session, $type, $amountMinor, $reason, $actor, $request) {
            /** @var CashRegisterSession $locked */
            $locked = CashRegisterSession::withoutGlobalScopes()
                ->where('restaurant_id', $session->restaurant_id)
                ->lockForUpdate()
                ->findOrFail($session->id);

            if ($locked->status !== 'open') {
                throw ValidationException::withMessages(['session' => ['Cash movements can only be posted to an open register session.']]);
            }

            $direction = $type === 'cash_out' ? 'out' : 'in';
            $currentExpected = (int) $locked->expected_cash_minor;

            if ($direction === 'out' && $amountMinor > $currentExpected) {
                throw ValidationException::withMessages(['amount_minor' => ['Cash out exceeds the expected drawer cash balance.']]);
            }

            $newBalance = $direction === 'in'
                ? $currentExpected + $amountMinor
                : $currentExpected - $amountMinor;

            $locked->forceFill(['expected_cash_minor' => $newBalance])->save();

            $now = now();
            $tx = CashRegisterTransaction::create([
                'restaurant_id' => $locked->restaurant_id,
                'cash_register_id' => $locked->cash_register_id,
                'cash_register_session_id' => $locked->id,
                'actor_id' => $actor->id,
                'type' => $type,
                'payment_method' => 'cash',
                'direction' => $direction,
                'affects_drawer' => true,
                'amount_minor' => $amountMinor,
                'balance_after_minor' => $newBalance,
                'currency_code' => $locked->currency_code,
                'reason' => mb_substr(trim(strip_tags($reason)), 0, 280),
                'reference' => strtoupper($type).'-'.$locked->id,
                'occurred_at' => $now,
                'created_at' => $now,
            ]);

            $this->audit->recordAudit(
                "pos.register_{$type}",
                'restaurant_user',
                $actor,
                $locked->restaurant_id,
                CashRegisterSession::class,
                $locked->id,
                ['expected_cash_minor' => $currentExpected],
                ['expected_cash_minor' => $newBalance, 'amount_minor' => $amountMinor, 'reason' => $tx->reason],
                $request
            );

            return $tx;
        });
    }

    /**
     * Appends a ledger entry on a locked open session for an order payment or cash refund.
     */
    public function appendOrderLedgerEntry(
        CashRegisterSession $session,
        string $type,
        string $paymentMethod,
        string $direction,
        bool $affectsDrawer,
        int $amountMinor,
        int $orderId,
        ?int $paymentId,
        ?int $refundId,
        User $actor,
        string $reason,
        ?string $reference = null
    ): CashRegisterTransaction {
        /** @var CashRegisterSession $locked */
        $locked = CashRegisterSession::withoutGlobalScopes()
            ->where('restaurant_id', $session->restaurant_id)
            ->lockForUpdate()
            ->findOrFail($session->id);

        if ($locked->status !== 'open') {
            throw ValidationException::withMessages(['register_session' => ['Cannot post ledger entry to a closed register session.']]);
        }

        $currentExpected = (int) $locked->expected_cash_minor;
        if ($affectsDrawer) {
            if ($direction === 'out' && $amountMinor > $currentExpected) {
                throw ValidationException::withMessages([
                    'amount_minor' => ['Insufficient cash in the active register drawer to settle this cash refund.'],
                ]);
            }
            $newBalance = $direction === 'in'
                ? $currentExpected + $amountMinor
                : $currentExpected - $amountMinor;
            $locked->forceFill(['expected_cash_minor' => $newBalance])->save();
        } else {
            $newBalance = $currentExpected;
        }

        $now = now();

        return CashRegisterTransaction::create([
            'restaurant_id' => $locked->restaurant_id,
            'cash_register_id' => $locked->cash_register_id,
            'cash_register_session_id' => $locked->id,
            'order_id' => $orderId,
            'payment_id' => $paymentId,
            'refund_id' => $refundId,
            'actor_id' => $actor->id,
            'type' => $type,
            'payment_method' => $paymentMethod,
            'direction' => $direction,
            'affects_drawer' => $affectsDrawer,
            'amount_minor' => $amountMinor,
            'balance_after_minor' => $newBalance,
            'currency_code' => $locked->currency_code,
            'reason' => mb_substr(trim(strip_tags($reason)), 0, 280),
            'reference' => $reference,
            'occurred_at' => $now,
            'created_at' => $now,
        ]);
    }

    public function closeSession(
        CashRegisterSession $session,
        int $actualCashMinor,
        ?string $note,
        User $actor,
        Request $request
    ): CashRegisterSession {
        if ($actualCashMinor < 0) {
            throw ValidationException::withMessages(['actual_cash_minor' => ['Counted cash balance cannot be negative.']]);
        }

        return DB::transaction(function () use ($session, $actualCashMinor, $note, $actor, $request) {
            /** @var CashRegisterSession $locked */
            $locked = CashRegisterSession::withoutGlobalScopes()
                ->where('restaurant_id', $session->restaurant_id)
                ->lockForUpdate()
                ->findOrFail($session->id);

            if ($locked->status !== 'open') {
                abort(409, 'This cash register shift session is already closed.');
            }

            $report = $this->buildReportSnapshot($locked);
            $expected = (int) $locked->expected_cash_minor;
            $difference = $actualCashMinor - $expected;
            $canReconcile = $actor->hasRestaurantPermission($locked->restaurant_id, 'pos.registers.reconcile');
            $now = now();

            $locked->forceFill([
                'status' => $canReconcile ? 'reconciled' : 'closed',
                'closed_by' => $actor->id,
                'actual_cash_minor' => $actualCashMinor,
                'cash_difference_minor' => $difference,
                'closed_at' => $now,
                'reconciled_at' => $canReconcile ? $now : null,
                'closing_note' => $note ? mb_substr(trim(strip_tags($note)), 0, 480) : null,
                'closing_snapshot' => $report,
            ])->save();

            $this->audit->recordAudit(
                'pos.register_session_closed',
                'restaurant_user',
                $actor,
                $locked->restaurant_id,
                CashRegisterSession::class,
                $locked->id,
                ['status' => 'open'],
                [
                    'status' => $locked->status,
                    'expected_cash_minor' => $expected,
                    'actual_cash_minor' => $actualCashMinor,
                    'cash_difference_minor' => $difference,
                ],
                $request
            );

            return $locked->fresh(['cashRegister', 'opener:id,name,email', 'closer:id,name,email']);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function getSessionReport(CashRegisterSession $session): array
    {
        $session->loadMissing(['cashRegister', 'opener:id,name,email', 'closer:id,name,email', 'transactions.actor:id,name']);

        $summary = $this->buildReportSnapshot($session);

        return [
            'session' => $session,
            'summary' => $summary,
            'transactions' => $session->transactions,
        ];
    }

    /**
     * Resolves an open session for POS checkout respecting restaurant/register policy.
     */
    public function resolveActiveSessionForCheckout(
        Restaurant $restaurant,
        $settings,
        User $cashier,
        ?string $registerRef = null,
        ?string $sessionRef = null
    ): ?CashRegisterSession {
        $requireShift = (bool) ($settings->pos_require_open_register ?? true);

        if ($sessionRef) {
            $session = CashRegisterSession::withoutGlobalScopes()
                ->where('restaurant_id', $restaurant->id)
                ->when(is_numeric($sessionRef), fn ($q) => $q->where('id', (int) $sessionRef), fn ($q) => $q->where('uuid', $sessionRef))
                ->first();

            if (! $session || $session->status !== 'open') {
                throw ValidationException::withMessages(['register_session_uuid' => ['Selected cash register shift session is not open.']]);
            }

            return $session;
        }

        if ($registerRef) {
            $register = CashRegister::withoutGlobalScopes()
                ->where('restaurant_id', $restaurant->id)
                ->when(is_numeric($registerRef), fn ($q) => $q->where('id', (int) $registerRef), fn ($q) => $q->where('uuid', $registerRef))
                ->whereNull('deleted_at')
                ->first();

            if (! $register || ! $register->is_active) {
                throw ValidationException::withMessages(['register_uuid' => ['Selected cash register is invalid or inactive.']]);
            }

            $open = CashRegisterSession::withoutGlobalScopes()
                ->where('restaurant_id', $restaurant->id)
                ->where('cash_register_id', $register->id)
                ->where('status', 'open')
                ->first();

            if (! $open && ($requireShift || $register->requires_shift)) {
                throw ValidationException::withMessages(['register_uuid' => ['Open a cashier shift session on this register before processing sales.']]);
            }

            return $open;
        }

        // Fall back to cashier's own open session first, then any open session if permitted
        $ownOpen = CashRegisterSession::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->where('opened_by', $cashier->id)
            ->where('status', 'open')
            ->latest('id')
            ->first();

        if ($ownOpen) {
            return $ownOpen;
        }

        if ($requireShift) {
            throw ValidationException::withMessages([
                'register_session' => ['An active open cash register shift is required before selling at the POS.'],
            ]);
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildReportSnapshot(CashRegisterSession $session): array
    {
        $txs = CashRegisterTransaction::withoutGlobalScopes()
            ->where('restaurant_id', $session->restaurant_id)
            ->where('cash_register_session_id', $session->id)
            ->get();

        $salesByMethod = [
            'cash' => 0,
            'manual_card' => 0,
            'manual_other' => 0,
        ];
        $refundsByMethod = [
            'cash' => 0,
            'manual_card' => 0,
            'manual_other' => 0,
        ];
        $cashInMinor = 0;
        $cashOutMinor = 0;
        $adjustmentsMinor = 0;

        foreach ($txs as $tx) {
            $amt = (int) $tx->amount_minor;
            if ($tx->type === 'sale') {
                $salesByMethod[$tx->payment_method] = ($salesByMethod[$tx->payment_method] ?? 0) + $amt;
            } elseif ($tx->type === 'refund') {
                $refundsByMethod[$tx->payment_method] = ($refundsByMethod[$tx->payment_method] ?? 0) + $amt;
            } elseif ($tx->type === 'cash_in') {
                $cashInMinor += $amt;
            } elseif ($tx->type === 'cash_out') {
                $cashOutMinor += $amt;
            } elseif ($tx->type === 'adjustment') {
                $adjustmentsMinor += ($tx->direction === 'out' ? -$amt : $amt);
            }
        }

        return [
            'opening_balance_minor' => (int) $session->opening_balance_minor,
            'expected_cash_minor' => (int) $session->expected_cash_minor,
            'sales_by_method_minor' => $salesByMethod,
            'total_sales_minor' => array_sum($salesByMethod),
            'refunds_by_method_minor' => $refundsByMethod,
            'total_refunds_minor' => array_sum($refundsByMethod),
            'cash_in_minor' => $cashInMinor,
            'cash_out_minor' => $cashOutMinor,
            'adjustments_minor' => $adjustmentsMinor,
            'transaction_count' => $txs->count(),
        ];
    }
}
