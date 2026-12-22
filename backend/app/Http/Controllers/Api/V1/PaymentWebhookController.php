<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ConflictException;
use App\Http\Controllers\Controller;
use App\Services\WebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentWebhookController extends Controller
{
    public function store(Request $request, string $provider, WebhookService $webhooks): JsonResponse
    {
        try {
            $event = $webhooks->receive(
                $provider,
                $request->getContent(),
                $request->header('X-Payment-Signature'),
                $request->header('X-Payment-Event-Id'),
                (string) $request->header('X-Payment-Event-Type', 'payment.captured'),
            );
        } catch (ConflictException $exception) {
            return response()->json(['message' => $exception->getMessage()], 400);
        }

        return response()->json([
            'data' => [
                'id' => $event->id,
                'status' => $event->status,
                'label' => 'SIMULATED',
            ],
            'message' => null,
        ]);
    }
}
