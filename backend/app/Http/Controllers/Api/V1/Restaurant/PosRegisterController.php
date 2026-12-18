<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Http\Controllers\Controller;
use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Services\CashRegisterService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PosRegisterController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly CashRegisterService $registers,
    ) {}

    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', CashRegister::class);

        return response()->json([
            'data' => $this->registers->listRegisters($this->tenantContext->restaurant()),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', CashRegister::class);

        $validated = $request->validate([
            'code' => ['required', 'string', 'min:2', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'name' => ['required', 'array'],
            'name.en' => ['required', 'string', 'min:2', 'max:120'],
            'name.fr' => ['nullable', 'string', 'max:120'],
            'name.ar' => ['nullable', 'string', 'max:120'],
            'location' => ['nullable', 'string', 'max:120'],
            'is_active' => ['sometimes', 'boolean'],
            'requires_shift' => ['sometimes', 'boolean'],
        ]);

        $register = $this->registers->createRegister($this->tenantContext->restaurant(), $validated, $request->user(), $request);

        return response()->json(['message' => 'Cash register created.', 'data' => $register], 201);
    }

    public function open(CashRegister $register, Request $request): JsonResponse
    {
        Gate::authorize('open', $register);

        $validated = $request->validate([
            'opening_balance_minor' => ['required', 'integer', 'min:0', 'max:1000000000'],
        ]);

        $idempotencyKey = $request->header('Idempotency-Key') ?: ($request->input('idempotency_key') ? (string) $request->input('idempotency_key') : null);

        $session = $this->registers->openSession(
            $register,
            (int) $validated['opening_balance_minor'],
            $request->user(),
            $idempotencyKey,
            $request
        );

        return response()->json(['message' => 'Cashier shift opened.', 'data' => $session], 201);
    }

    public function close(CashRegister $register, Request $request): JsonResponse
    {
        Gate::authorize('close', $register);

        $validated = $request->validate([
            'actual_cash_minor' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'closing_note' => ['nullable', 'string', 'max:480'],
        ]);

        $activeSession = CashRegisterSession::query()
            ->where('cash_register_id', $register->id)
            ->where('status', 'open')
            ->first();

        if (! $activeSession) {
            return response()->json(['message' => 'No active open shift session found on this register.'], 422);
        }

        Gate::authorize('closeSession', $activeSession);

        $closed = $this->registers->closeSession(
            $activeSession,
            (int) $validated['actual_cash_minor'],
            $validated['closing_note'] ?? null,
            $request->user(),
            $request
        );

        return response()->json(['message' => 'Cashier shift closed and reconciled.', 'data' => $closed]);
    }

    public function sessions(): JsonResponse
    {
        Gate::authorize('viewAny', CashRegister::class);

        $sessions = CashRegisterSession::query()
            ->with(['cashRegister:id,uuid,code,name', 'opener:id,name', 'closer:id,name'])
            ->latest('id')
            ->limit(50)
            ->get();

        return response()->json(['data' => $sessions]);
    }

    public function cashIn(CashRegisterSession $session, Request $request): JsonResponse
    {
        Gate::authorize('recordMovement', $session);

        $validated = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'reason' => ['required', 'string', 'min:2', 'max:280'],
        ]);

        $tx = $this->registers->recordCashMovement(
            $session,
            'cash_in',
            (int) $validated['amount_minor'],
            $validated['reason'],
            $request->user(),
            $request
        );

        return response()->json(['message' => 'Cash-in recorded.', 'data' => $tx], 201);
    }

    public function cashOut(CashRegisterSession $session, Request $request): JsonResponse
    {
        Gate::authorize('recordMovement', $session);

        $validated = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'reason' => ['required', 'string', 'min:2', 'max:280'],
        ]);

        $tx = $this->registers->recordCashMovement(
            $session,
            'cash_out',
            (int) $validated['amount_minor'],
            $validated['reason'],
            $request->user(),
            $request
        );

        return response()->json(['message' => 'Cash-out recorded.', 'data' => $tx], 201);
    }

    public function report(CashRegisterSession $session): JsonResponse
    {
        Gate::authorize('view', $session);

        return response()->json([
            'data' => $this->registers->getSessionReport($session),
        ]);
    }
}
