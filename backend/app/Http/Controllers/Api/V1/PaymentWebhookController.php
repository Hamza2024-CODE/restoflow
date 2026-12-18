<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\PaymentWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentWebhookController extends Controller
{
    public function __construct(
        private readonly PaymentWebhookService $webhooks,
    ) {}

    public function handle(Request $request, string $provider): JsonResponse
    {
        $rawPayload = $request->getContent();
        $signatureHeader = $request->header('signature')
            ?? $request->header('X-Signature')
            ?? $request->header('X-Webhook-Signature');
        $timestampHeader = $request->header('X-Webhook-Timestamp')
            ?? $request->header('X-Signature-Timestamp');

        $result = $this->webhooks->handle($provider, $rawPayload, $signatureHeader, $timestampHeader);

        return response()->json([
            'outcome' => $result['outcome'],
            'event_id' => $result['event_id'],
            'message' => $result['message'],
        ], $result['http_status']);
    }
}
