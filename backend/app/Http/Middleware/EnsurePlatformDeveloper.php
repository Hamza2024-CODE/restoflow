<?php

namespace App\Http\Middleware;

use App\Models\ApiTokenSession;
use App\Services\SecurityAuditService;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\TransientToken;
use Symfony\Component\HttpFoundation\Response;

class EnsurePlatformDeveloper
{
    public function __construct(
        private readonly SecurityAuditService $audit,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if (! $user->isPlatformDeveloper()) {
            $this->audit->recordSecurityEvent('privilege_escalation_attempt', 'high', $user, null, $request, [
                'reason' => 'non_developer_accessed_developer_route',
            ]);

            return response()->json(['message' => 'Forbidden: Platform developer scope required.'], 403);
        }

        if (! $user->isActive()) {
            return response()->json(['message' => 'Account is suspended or locked.'], 403);
        }

        if (! $user->mfa_enabled) {
            return response()->json([
                'message' => 'Mandatory multi-factor authentication setup is required.',
                'code' => 'MFA_SETUP_REQUIRED',
            ], 403);
        }

        $token = $user->currentAccessToken();
        if ($token instanceof TransientToken) {
            if (! $request->session()->get('developer_mfa_verified', false)) {
                return response()->json([
                    'message' => 'Multi-factor authentication verification required.',
                    'code' => 'MFA_VERIFICATION_REQUIRED',
                ], 403);
            }
        } elseif ($token !== null) {
            if (! $user->tokenCan('platform:access')) {
                $this->audit->recordSecurityEvent('mfa_bypass_attempt', 'high', $user, null, $request);

                return response()->json([
                    'message' => 'Multi-factor authentication verification required.',
                    'code' => 'MFA_VERIFICATION_REQUIRED',
                ], 403);
            }

            $revoked = ApiTokenSession::query()
                ->where('token_id', $token->id)
                ->whereNotNull('revoked_at')
                ->exists();

            if ($revoked) {
                return response()->json(['message' => 'Session token has been revoked.'], 401);
            }

            ApiTokenSession::query()
                ->where('token_id', $token->id)
                ->update(['last_active_at' => now()]);
        } else {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        return $next($request);
    }
}
