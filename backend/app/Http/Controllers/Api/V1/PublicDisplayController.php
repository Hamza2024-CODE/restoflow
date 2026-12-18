<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\SignageService;
use Illuminate\Http\JsonResponse;

class PublicDisplayController extends Controller
{
    public function __construct(
        private readonly SignageService $signage,
    ) {}

    public function show(string $token): JsonResponse
    {
        $payload = $this->signage->resolvePublicScreen($token);
        if ($payload === null) {
            return response()->json(['message' => 'Signage screen token is invalid, inactive, or unavailable.'], 404);
        }

        return response()->json(['data' => $payload]);
    }
}
