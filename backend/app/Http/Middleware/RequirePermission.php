<?php

namespace App\Http\Middleware;

use App\Services\SecurityAuditService;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePermission
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly SecurityAuditService $audit,
    ) {}

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if (str_starts_with($permission, 'developer.')) {
            if (! $user->hasPlatformPermission($permission)) {
                $this->audit->recordSecurityEvent('privilege_escalation_attempt', 'high', $user, null, $request, [
                    'missing_permission' => $permission,
                ]);

                return response()->json(['message' => "Forbidden: missing permission [{$permission}]."], 403);
            }

            return $next($request);
        }

        $membership = $this->tenantContext->membership();
        if (! $membership || ! $membership->hasPermission($permission)) {
            $this->audit->recordSecurityEvent(
                'privilege_escalation_attempt',
                'medium',
                $user,
                $this->tenantContext->restaurantId(),
                $request,
                ['missing_permission' => $permission]
            );

            return response()->json(['message' => "Forbidden: missing permission [{$permission}]."], 403);
        }

        return $next($request);
    }
}
