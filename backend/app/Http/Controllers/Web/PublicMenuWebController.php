<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\MenuRenderingService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\App;

class PublicMenuWebController extends Controller
{
    public function __construct(
        private readonly MenuRenderingService $renderer,
    ) {}

    public function show(Request $request, string $restaurantSlug, ?string $menuSlug = null): Response
    {
        $lang = $request->query('lang');
        if (in_array($lang, ['ar', 'fr', 'en'], true)) {
            App::setLocale($lang);
        }

        $payload = $this->renderer->resolvePublicMenu($restaurantSlug, $menuSlug);

        if ($payload === null) {
            return response()->view('app', [
                'seo' => [
                    'title' => 'Menu Unavailable — Restaurant OS',
                    'description' => 'The requested digital menu is unavailable or unpublished.',
                    'canonical' => url()->current(),
                    'og_image' => null,
                ],
            ], 404);
        }

        $menuLocale = $lang ?: ($payload['menu']['default_locale'] ?? 'en');
        if (in_array($menuLocale, ['ar', 'fr', 'en'], true)) {
            App::setLocale($menuLocale);
        }

        return response()->view('app', [
            'seo' => [
                'title' => $payload['seo']['title'],
                'description' => $payload['seo']['description'],
                'canonical' => $payload['seo']['canonical_url'],
                'og_image' => $payload['seo']['og_image'],
            ],
        ]);
    }
}
