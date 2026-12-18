<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\DeveloperLoginRequest;
use App\Http\Requests\Api\V1\Auth\VerifyMfaRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Services\AuthService;
use App\Services\MfaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeveloperAuthController extends Controller
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly MfaService $mfa,
    ) {}

    public function login(DeveloperLoginRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $result = $this->auth->loginDeveloper($validated['email'], $validated['password'], $request);

        return response()->json($result);
    }

    public function setupMfa(VerifyMfaRequest $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->isPlatformDeveloper() || ! $user->tokenCan('mfa:setup')) {
            return response()->json(['message' => 'Forbidden: MFA setup token required.'], 403);
        }

        $validated = $request->validated();
        if (empty($validated['secret'])) {
            return response()->json(['message' => 'MFA secret is required.'], 422);
        }

        try {
            $recoveryCodes = $this->mfa->enableMfa($user, $validated['secret'], $validated['code'], $request);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Multi-factor authentication enabled. Store recovery codes securely.',
            'recovery_codes' => $recoveryCodes,
            'mfa_enabled' => true,
        ]);
    }

    public function verifyMfa(VerifyMfaRequest $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->isPlatformDeveloper() || ! $user->tokenCan('mfa:challenge')) {
            return response()->json(['message' => 'Forbidden: MFA challenge token required.'], 403);
        }

        $result = $this->auth->verifyDeveloperMfa($user, $request->validated('code'), $request);

        return response()->json([
            'status' => $result['status'],
            'token' => $result['token'],
            'expires_at' => $result['expires_at'],
            'user' => new UserResource($result['user']),
            'permissions' => $result['user']->platformPermissionNames(),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $this->auth->logout($request->user(), $request);

        return response()->json(['message' => 'Developer session closed.']);
    }
}
