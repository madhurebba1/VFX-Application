<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreProviderServiceRequest;
use App\Http\Resources\Api\V1\ProviderServiceResource;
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

    public function myListings(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ProviderService::class);

        $listings = ProviderService::query()
            ->with('service.category')
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate(min($request->integer('per_page', 15), 50));

        return ProviderServiceResource::collection($listings)->additional(['message' => null])->response();
    }

    public function storeListing(StoreProviderServiceRequest $request): JsonResponse
    {
        $listing = $this->saveListing($request, null);

        return (new ProviderServiceResource($listing->load('service.category')))
            ->additional(['message' => 'Service listing saved.'])
            ->response()
            ->setStatusCode(201);
    }

    public function updateListing(StoreProviderServiceRequest $request, ProviderService $providerService): JsonResponse
    {
        $this->authorize('update', $providerService);
        $listing = $this->saveListing($request, $providerService);

        return response()->json([
            'data' => new ProviderServiceResource($listing->load('service.category')),
            'message' => 'Service listing updated.',
        ]);
    }

    public function destroyListing(Request $request, ProviderService $providerService): JsonResponse
    {
        $this->authorize('delete', $providerService);
        $providerService->delete();

        return response()->json([
            'data' => null,
            'message' => 'Service listing deleted.',
        ]);
    }

    private function saveListing(StoreProviderServiceRequest $request, ?ProviderService $listing): ProviderService
    {
        $data = $request->validated();
        $attributes = [
            'user_id' => $request->user()->id,
            'service_id' => $data['service_id'],
            'title' => $data['title'] ?? $listing?->title,
            'summary' => $data['summary'] ?? null,
            'availability' => $data['availability'] ?? $listing?->availability,
            'price_min' => isset($data['price_min']) ? Money::majorToMinor($data['price_min']) : null,
            'price_max' => isset($data['price_max']) ? Money::majorToMinor($data['price_max']) : null,
            'currency' => strtoupper((string) ($data['currency'] ?? $listing?->currency ?? 'INR')),
            'is_published' => array_key_exists('is_published', $data) ? (bool) $data['is_published'] : ($listing?->is_published ?? true),
        ];

        if ($listing) {
            $listing->update($attributes);

            return $listing->refresh();
        }

        return ProviderService::updateOrCreate(
            [
                'user_id' => $request->user()->id,
                'service_id' => $data['service_id'],
            ],
            $attributes,
        );
    }
}
