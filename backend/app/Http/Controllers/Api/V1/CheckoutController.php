<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Assignment;
use App\Models\PaymentIntent;
use App\Services\CheckoutService;
use App\Services\PaymentStateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CheckoutController extends Controller
{
    public function store(Request $request, Assignment $assignment, CheckoutService $checkout): JsonResponse
    {
        $data = $request->validate([
            'idempotency_key' => ['required', 'string', 'max:80'],
        ]);
        $intent = $checkout->start($assignment, $request->user(), $data['idempotency_key']);

        return response()->json([
            'data' => $this->intentPayload($intent),
            'message' => 'Simulated checkout opened. This does not capture a payment.',
        ], 201);
    }

    public function confirm(Request $request, PaymentIntent $paymentIntent, PaymentStateService $states): JsonResponse
    {
        $this->authorize('confirm', $paymentIntent);
        $intent = $states->confirm($paymentIntent, $request->user());

        return response()->json([
            'data' => $this->intentPayload($intent),
            'message' => $intent->payment ? 'Simulated payment recorded from a provider fetch.' : 'Simulated checkout was not captured.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function intentPayload(PaymentIntent $intent): array
    {
        return [
            'id' => $intent->id,
            'reference' => $intent->reference,
            'status' => $intent->status->value,
            'amount_paise' => $intent->amount_paise,
            'currency' => $intent->currency,
            'label' => $intent->label,
            'payment' => $intent->payment ? [
                'id' => $intent->payment->id,
                'status' => $intent->payment->status->value,
                'label' => $intent->payment->label,
            ] : null,
        ];
    }
}
