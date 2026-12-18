<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Enums\QrType;
use App\Http\Controllers\Controller;
use App\Models\QrCode;
use App\Services\QrCodeService;
use App\Services\QrMatrixEncoder;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class RestaurantQrCodeController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly QrCodeService $qrService,
        private readonly QrMatrixEncoder $encoder,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', QrCode::class);

        $perPage = max(1, min(100, (int) $request->integer('per_page', 50)));
        $query = QrCode::query()
            ->with(['table:id,code,name,zone,capacity,status,is_active', 'menu:id,slug,name,status,published_config,draft_config'])
            ->latest('id');

        if ($type = trim((string) $request->query('qr_type', ''))) {
            $query->where('qr_type', $type);
        }

        $paginated = $query->paginate($perPage);
        $items = collect($paginated->items())->map(function (QrCode $qr) {
            $publicUrl = $this->qrService->buildPublicUrl($qr);

            return [
                ...$qr->toArray(),
                'public_url' => $publicUrl,
                'svg_preview' => $this->encoder->toSvg($publicUrl, 180, 3),
            ];
        })->all();

        return response()->json([
            ...$paginated->toArray(),
            'data' => $items,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', QrCode::class);

        $validated = $request->validate([
            'qr_type' => ['required', Rule::in(array_map(fn (QrType $t) => $t->value, QrType::cases()))],
            'label' => ['required', 'string', 'min:2', 'max:120'],
            'table_id' => ['nullable', 'integer', 'min:1'],
            'menu_id' => ['nullable', 'integer', 'min:1'],
            'campaign_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $qr = $this->qrService->create($this->tenantContext->restaurant(), $validated, $request->user(), $request);
        $qr->load(['table:id,code,name,zone,capacity,status,is_active', 'menu:id,slug,name,status,published_config,draft_config']);
        $publicUrl = $this->qrService->buildPublicUrl($qr);

        return response()->json([
            'message' => 'QR code created.',
            'data' => [
                ...$qr->toArray(),
                'public_url' => $publicUrl,
                'svg_preview' => $this->encoder->toSvg($publicUrl, 180, 3),
            ],
        ], 201);
    }

    public function regenerate(QrCode $qrCode, Request $request): JsonResponse
    {
        Gate::authorize('update', $qrCode);

        $updated = $this->qrService->regenerate($qrCode, $request->user(), $request);
        $updated->load(['table:id,code,name,zone,capacity,status,is_active', 'menu:id,slug,name,status,published_config,draft_config']);
        $publicUrl = $this->qrService->buildPublicUrl($updated);

        return response()->json([
            'message' => 'QR token regenerated cleanly.',
            'data' => [
                ...$updated->toArray(),
                'public_url' => $publicUrl,
                'svg_preview' => $this->encoder->toSvg($publicUrl, 180, 3),
            ],
        ]);
    }

    public function revoke(QrCode $qrCode, Request $request): JsonResponse
    {
        Gate::authorize('update', $qrCode);

        $updated = $this->qrService->revoke($qrCode, $request->user(), $request);

        return response()->json([
            'message' => 'QR token revoked.',
            'data' => $updated,
        ]);
    }

    public function download(QrCode $qrCode, Request $request): Response
    {
        Gate::authorize('view', $qrCode);

        $format = mb_strtolower((string) $request->query('format', 'svg'));
        $url = $this->qrService->buildPublicUrl($qrCode);
        $filenameBase = 'qr-'.$qrCode->qr_type->value.'-'.$qrCode->uuid;

        if ($format === 'png') {
            $binary = $this->encoder->toPng($url, 600, 4);

            return response($binary, 200, [
                'Content-Type' => 'image/png',
                'Content-Disposition' => 'attachment; filename="'.$filenameBase.'.png"',
                'Cache-Control' => 'no-store',
            ]);
        }

        $svg = $this->encoder->toSvg($url, 512, 4);

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filenameBase.'.svg"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
