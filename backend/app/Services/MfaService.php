<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

class MfaService
{
    public function __construct(
        private readonly Google2FA $google2fa,
        private readonly SecurityAuditService $audit,
    ) {}

    public function generateSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    public function provisioningUri(User $user, string $secret): string
    {
        return $this->google2fa->getQRCodeUrl(
            (string) config('restaurant_os.security.mfa_issuer', 'Restaurant OS'),
            $user->email,
            $secret
        );
    }

    public function verifyTotp(User $user, string $secret, string $code): bool
    {
        $normalized = preg_replace('/\s+/', '', $code) ?? '';
        if (! preg_match('/^\d{6}$/', $normalized)) {
            return false;
        }

        // Prevent replay of the same 6-digit TOTP code within its active window
        $replayKey = sprintf('mfa_replay:%d:%s', $user->id, hash('sha256', $normalized));
        if (Cache::has($replayKey)) {
            return false;
        }

        $valid = $this->google2fa->verifyKey($secret, $normalized, 1);
        if ($valid) {
            Cache::put($replayKey, true, now()->addSeconds(90));
        }

        return $valid;
    }

    /**
     * Enables TOTP MFA for a user after confirming a live code, returning one-time recovery codes.
     *
     * @return array<int, string>
     */
    public function enableMfa(User $user, string $secret, string $confirmationCode, ?Request $request = null): array
    {
        if (! $this->verifyTotp($user, $secret, $confirmationCode)) {
            $this->audit->recordSecurityEvent('mfa_setup_failed', 'medium', $user, null, $request);
            throw new \InvalidArgumentException('Invalid MFA verification code.');
        }

        $recoveryCodes = [];
        for ($i = 0; $i < 8; $i++) {
            $recoveryCodes[] = strtoupper(Str::random(4).'-'.Str::random(4));
        }

        $user->forceFill([
            'mfa_enabled' => true,
            'mfa_secret' => $secret,
            'mfa_recovery_codes' => $recoveryCodes,
            'mfa_confirmed_at' => now(),
        ])->save();

        $this->audit->recordAudit(
            'user.mfa_enabled',
            $user->isPlatformDeveloper() ? 'developer' : 'restaurant_user',
            $user,
            null,
            User::class,
            $user->id,
            null,
            ['mfa_enabled' => true],
            $request
        );

        return $recoveryCodes;
    }

    public function verifyChallengeCode(User $user, string $code, ?Request $request = null): bool
    {
        if (! $user->mfa_enabled || empty($user->mfa_secret)) {
            return false;
        }

        $trimmed = strtoupper(trim($code));

        // First try TOTP
        if ($this->verifyTotp($user, (string) $user->mfa_secret, $trimmed)) {
            return true;
        }

        // Next check single-use recovery codes
        $codes = $user->mfa_recovery_codes ?? [];
        if (is_array($codes) && in_array($trimmed, $codes, true)) {
            $remaining = array_values(array_filter($codes, fn (string $item) => $item !== $trimmed));
            $user->forceFill(['mfa_recovery_codes' => $remaining])->save();

            $this->audit->recordAudit(
                'user.mfa_recovery_used',
                $user->isPlatformDeveloper() ? 'developer' : 'restaurant_user',
                $user,
                null,
                User::class,
                $user->id,
                null,
                ['remaining_recovery_codes' => count($remaining)],
                $request
            );

            return true;
        }

        $this->audit->recordSecurityEvent('mfa_failed', 'high', $user, null, $request);

        return false;
    }
}
