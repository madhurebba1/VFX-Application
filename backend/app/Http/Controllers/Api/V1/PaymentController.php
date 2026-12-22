<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Dispute;
use App\Models\Payment;
use App\Services\DisputeService;
use App\Services\RefundService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function show(Payment $payment): JsonResponse
    {
        $this->authorize('view', $payment);

        return response()->json([
            'data' => [
                'id' => $payment->id,
                'reference' => $payment->reference,
                'status' => $payment->status->value,
                'amount_paise' => $payment->amount_paise,
                'currency' => $payment->currency,
                'label' => $payment->label,
                'assignment_id' => $payment->assignment_id,
            ],
            'message' => null,
        ]);
    }

    public function refund(Request $request, Payment $payment, RefundService $refunds): JsonResponse
    {
        $data = $request->validate([
            'amount_paise' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'max:80'],
        ]);
        $refund = $refunds->simulate($payment, $request->user(), (int) $data['amount_paise'], $data['idempotency_key']);

        return response()->json([
            'data' => [
                'id' => $refund->id,
                'status' => $refund->status,
                'amount_paise' => $refund->amount_paise,
                'label' => $refund->label,
            ],
            'message' => 'Simulated refund recorded.',
        ], 201);
    }

    public function dispute(Request $request, Payment $payment, DisputeService $disputes): JsonResponse
    {
        $dispute = $disputes->open($payment, $request->user());

        return response()->json([
            'data' => ['id' => $dispute->id, 'status' => $dispute->status, 'label' => $dispute->label],
            'message' => 'Simulated dispute opened.',
        ], 201);
    }

    public function resolveDispute(Request $request, Dispute $dispute, DisputeService $disputes): JsonResponse
    {
        $data = $request->validate(['outcome' => ['required', 'in:won,lost']]);
        $resolved = $disputes->resolve($dispute, $request->user(), $data['outcome']);

        return response()->json([
            'data' => ['id' => $resolved->id, 'status' => $resolved->status, 'outcome' => $resolved->outcome],
            'message' => 'Simulated dispute outcome recorded.',
        ]);
    }

    public function markCaptured(Payment $payment): JsonResponse
    {
        abort(403, 'A payment cannot be marked captured from the browser.');
    }
}
