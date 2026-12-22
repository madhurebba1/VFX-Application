<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SellerTransfer;
use App\Services\CommissionRuleService;
use App\Services\PayoutService;
use App\Services\TransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FinancePaymentController extends Controller
{
    public function storeCommissionRule(Request $request, CommissionRuleService $rules): JsonResponse
    {
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'rate_bps' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);
        $rule = $rules->activate($request->user(), (int) $data['version'], $data['rate_bps'] ?? null);

        return response()->json([
            'data' => [
                'id' => $rule->id,
                'version' => $rule->version,
                'rate_bps' => $rule->rate_bps,
                'active' => $rule->active,
            ],
            'message' => 'Commission rule recorded. No default rate is applied.',
        ], 201);
    }

    public function retryTransfer(Request $request, SellerTransfer $sellerTransfer, TransferService $transfers): JsonResponse
    {
        $transfer = $transfers->retry($sellerTransfer, $request->user());

        return response()->json([
            'data' => ['id' => $transfer->id, 'status' => $transfer->status->value, 'label' => $transfer->label],
            'message' => 'Simulated transfer retry recorded.',
        ]);
    }

    public function releaseTransfer(Request $request, SellerTransfer $sellerTransfer, TransferService $transfers): JsonResponse
    {
        $transfer = $transfers->release($sellerTransfer, $request->user());

        return response()->json([
            'data' => ['id' => $transfer->id, 'status' => $transfer->status->value, 'label' => $transfer->label],
            'message' => 'Simulated hold release recorded.',
        ]);
    }

    public function settle(Request $request, PayoutService $payouts): JsonResponse
    {
        $data = $request->validate([
            'transfer_ids' => ['required', 'array', 'min:1'],
            'transfer_ids.*' => ['integer'],
        ]);
        $payout = $payouts->settle($request->user(), $data['transfer_ids']);

        return response()->json([
            'data' => [
                'id' => $payout->id,
                'status' => $payout->status->value,
                'amount_paise' => $payout->amount_paise,
                'item_count' => $payout->items->count(),
                'label' => $payout->label,
            ],
            'message' => 'Simulated payout recorded.',
        ], 201);
    }
}
