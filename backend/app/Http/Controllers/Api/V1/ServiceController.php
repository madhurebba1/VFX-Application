<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreProviderServiceRequest;
use App\Http\Resources\Api\V1\ServiceResource;
use App\Models\ProviderService;
use App\Models\Service;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ServiceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $services = Service::query()
            ->with('category')
            ->when($request->filled('category'), fn ($query) => $query->whereHas(
                'category',
                fn ($category) => $category->where('slug', $request->string('category')),
            ))
            ->orderBy('sort_order')
            ->paginate(min($request->integer('per_page', 15), 50));

        return ServiceResource::collection($services)->additional(['message' => null])->response();
    }

    public function show(Service $service): JsonResponse
    {
        return response()->json([
            'data' => new ServiceResource($service->load('category')),
            'message' => null,
        ]);
    }

    public function storeListing(StoreProviderServiceRequest $request): JsonResponse
    {
        $data = $request->validated();
        $listing = ProviderService::updateOrCreate(
            [
                'user_id' => $request->user()->id,
                'service_id' => $data['service_id'],
            ],
            [
                'summary' => $data['summary'] ?? null,
                'price_min' => isset($data['price_min']) ? Money::dollarsToMinor($data['price_min']) : null,
                'price_max' => isset($data['price_max']) ? Money::dollarsToMinor($data['price_max']) : null,
                'currency' => strtoupper((string) ($data['currency'] ?? 'USD')),
            ],
        );

        return response()->json([
            'data' => [
                'id' => $listing->id,
                'service_id' => $listing->service_id,
                'summary' => $listing->summary,
                'price_min' => Money::minorToDollars($listing->price_min),
                'price_max' => Money::minorToDollars($listing->price_max),
                'currency' => $listing->currency,
            ],
            'message' => 'Service listing saved.',
        ], 201);
    }
}
