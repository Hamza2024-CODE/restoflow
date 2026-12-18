<?php

namespace App\Services;

use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\LoginAttempt;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SecurityAuditService
{
    public function recordAudit(
        string $action,
        string $actorType,
        ?User $actor = null,
        ?int $restaurantId = null,
        ?string $auditableType = null,
        ?int $auditableId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?Request $request = null,
    ): AuditLog {
        return AuditLog::create([
            'actor_id' => $actor?->id,
            'actor_type' => $actorType,
            'restaurant_id' => $restaurantId,
            'action' => $action,
            'auditable_type' => $auditableType,
            'auditable_id' => $auditableId,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() ? Str::limit((string) $request->userAgent(), 500, '') : null,
            'request_id' => $request?->header('X-Request-Id') ?: (string) Str::uuid(),
            'created_at' => now(),
        ]);
    }

    public function recordSecurityEvent(
        string $eventType,
        string $severity = 'medium',
        ?User $user = null,
        ?int $restaurantId = null,
        ?Request $request = null,
        array $details = [],
    ): SecurityEvent {
        return SecurityEvent::create([
            'event_type' => $eventType,
            'severity' => $severity,
            'user_id' => $user?->id,
            'restaurant_id' => $restaurantId,
            'ip_address' => $request?->ip(),
            'path' => $request?->path(),
            'details' => $details,
            'created_at' => now(),
        ]);
    }

    public function recordLoginAttempt(
        string $email,
        string $loginContext,
        bool $successful,
        ?User $user = null,
        ?string $failureReason = null,
        ?Request $request = null,
    ): LoginAttempt {
        $attempt = LoginAttempt::create([
            'email' => mb_strtolower($email),
            'ip_address' => $request?->ip() ?? '0.0.0.0',
            'user_agent' => $request?->userAgent() ? Str::limit((string) $request->userAgent(), 500, '') : null,
            'login_context' => $loginContext,
            'user_id' => $user?->id,
            'successful' => $successful,
            'failure_reason' => $failureReason,
            'attempted_at' => now(),
        ]);

        if ($user !== null) {
            if ($successful) {
                $user->forceFill([
                    'failed_login_count' => 0,
                    'locked_until' => null,
                    'last_login_at' => now(),
                    'last_login_ip' => $request?->ip(),
                ])->save();
            } else {
                $failures = $user->failed_login_count + 1;
                $maxAttempts = (int) config('restaurant_os.security.max_login_attempts_per_minute', 5);
                $lockMinutes = (int) config('restaurant_os.security.lockout_decay_minutes', 15);

                $updates = ['failed_login_count' => $failures];
                if ($failures >= $maxAttempts) {
                    $updates['locked_until'] = now()->addMinutes($lockMinutes);
                    $this->recordSecurityEvent(
                        'account_temporarily_locked',
                        'high',
                        $user,
                        null,
                        $request,
                        ['failed_attempts' => $failures, 'context' => $loginContext]
                    );
                }

                $user->forceFill($updates)->save();
            }
        }

        return $attempt;
    }

    public function isAccountLocked(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->status === UserStatus::LOCKED || $user->status === UserStatus::SUSPENDED) {
            return true;
        }

        return $user->locked_until !== null && $user->locked_until->isFuture();
    }
}
