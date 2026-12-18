<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\QrCodeService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\App;

class PublicQrWebController extends Controller
{
    public function __construct(
        private readonly QrCodeService $qrService,
    ) {}

    public function resolveQr(string $token, Request $request): Response
    {
        $lang = $request->query('lang');
        if (in_array($lang, ['ar', 'fr', 'en'], true)) {
            App::setLocale($lang);
        }

        $payload = $this->qrService->resolvePublicToken($token, $request, recordTelemetry: false);

        if ($payload === null) {
            return response()->view('app', [
                'seo' => [
                    'title' => 'QR Code Unavailable — Restaurant OS',
                    'description' => 'This restaurant QR code is invalid, revoked, or currently inactive.',
                    'canonical' => url()->current(),
                    'og_image' => null,
                ],
            ], 404);
        }

        return response()->view('app', [
            'seo' => [
                'title' => $payload['seo']['title'] ?? ($payload['restaurant']['name'].' — QR Menu'),
                'description' => $payload['seo']['description'] ?? 'Scan & order from our digital menu.',
                'canonical' => url()->current(),
                'og_image' => $payload['seo']['og_image'] ?? null,
            ],
        ]);
    }

    public function trackOrder(string $trackingToken): Response
    {
        $exists = preg_match('/^[a-f0-9]{64}$/i', $trackingToken)
            && Order::withoutGlobalScopes()->where('tracking_token', $trackingToken)->exists();

        if (! $exists) {
            return response()->view('app', [
                'seo' => [
                    'title' => 'Order Tracking — Restaurant OS',
                    'description' => 'Order tracking session not found.',
                    'canonical' => url()->current(),
                    'og_image' => null,
                ],
            ], 404);
        }

        return response()->view('app', [
            'seo' => [
                'title' => 'Live Order Tracking — Restaurant OS',
                'description' => 'Track your restaurant order preparation progress in real time.',
                'canonical' => url()->current(),
                'og_image' => null,
            ],
        ]);
    }
}
