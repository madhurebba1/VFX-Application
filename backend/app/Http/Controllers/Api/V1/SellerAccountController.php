<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\SellerAccount;
use App\Services\SellerAccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SellerAccountController extends Controller
{
    public function store(Request $request, SellerAccountService $sellers): JsonResponse
    {
        $data = $request->validate([
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
        ]);

        $account = isset($data['organization_id'])
            ? $sellers->startTeam($request->user(), Organization::query()->findOrFail($data['organization_id']))
            : $sellers->startFreelancer($request->user());

        return response()->json(['data' => $this->payload($account), 'message' => 'Seller onboarding record created.'], 201);
    }

    public function simulate(Request $request, SellerAccount $sellerAccount, SellerAccountService $sellers): JsonResponse
    {
        $data = $request->validate(['status' => ['required', 'string']]);
        $account = $sellers->applySimulatedVerification($sellerAccount, $request->user(), $data['status']);

        return response()->json(['data' => $this->payload($account), 'message' => 'Simulated seller status recorded.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(SellerAccount $account): array
    {
        return [
            'id' => $account->id,
            'reference' => $account->reference,
            'seller_type' => $account->seller_type->value,
            'provider_account_reference' => $account->provider_account_reference,
            'onboarding_status' => $account->onboarding_status,
            'verification_status' => $account->verification_status,
            'label' => $account->label,
        ];
    }
}
