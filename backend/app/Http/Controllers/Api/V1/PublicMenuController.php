<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\MenuRenderingService;
use Illuminate\Http\JsonResponse;

class PublicMenuController extends Controller
{
    public function __construct(
        private readonly MenuRenderingService $renderer,
    ) {}

    public function show(string $restaurantSlug, ?string $menuSlug = null): JsonResponse
    {
        $payload = $this->renderer->resolvePublicMenu($restaurantSlug, $menuSlug);

        if ($payload === null) {
            return response()->json(['message' => 'Published digital menu not found.'], 404);
        }

        return response()->json(['data' => $payload]);
    }
}
