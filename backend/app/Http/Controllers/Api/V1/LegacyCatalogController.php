<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrganizationType;
use App\Enums\ProjectStatus;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Service;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\JsonResponse;

class LegacyCatalogController extends Controller
{
    public function talent(): JsonResponse
    {
        $talent = User::query()
            ->where('can_provide_services', true)
            ->whereHas('providerProfile')
            ->with(['providerProfile', 'reviewsReceived'])
            ->orderBy('name')
            ->get()
            ->map(function (User $user) {
                $profile = $user->providerProfile;
                $reviews = $user->reviewsReceived;
                $min = Money::minorToDollars($profile->hourly_rate_min);
                $max = Money::minorToDollars($profile->hourly_rate_max);

                return [
                    'id' => (string) $user->id,
                    'slug' => $profile->slug,
                    'name' => $user->name,
                    'title' => $profile->title,
                    'avatar' => '',
                    'cover' => '',
                    'location' => $profile->location ?? '',
                    'skills' => $profile->skills ?? [],
                    'software' => $profile->software ?? [],
                    'categories' => array_values(array_filter([$profile->discipline])),
                    'experienceYears' => $profile->years_experience ?? 0,
                    'availability' => $profile->availability?->value ?? 'available',
                    'bio' => $profile->bio ?? '',
                    'shortDescription' => $profile->short_description ?? '',
                    'portfolio' => [],
                    'showreelPoster' => '',
                    'credits' => [],
                    'rating' => $reviews->count() ? round($reviews->avg('rating'), 1) : 0,
                    'reviewCount' => $reviews->count(),
                    'reviews' => [],
                    'rate' => ($min && $max) ? '$'.$min.'–$'.$max.'/hr' : '',
                ];
            });

        return response()->json($talent);
    }

    public function studios(): JsonResponse
    {
        $studios = Organization::query()
            ->where('type', OrganizationType::VfxStudio)
            ->with('studioProfile')
            ->orderBy('name')
            ->get()
            ->map(function (Organization $organization) {
                $profile = $organization->studioProfile;

                return [
                    'id' => (string) $organization->id,
                    'slug' => $organization->slug,
                    'name' => $organization->name,
                    'mark' => '',
                    'cover' => '',
                    'location' => $profile?->location ?? $organization->location ?? '',
                    'specializations' => $profile?->specializations ?? [],
                    'teamSize' => $profile?->team_size ?? 0,
                    'sizeCategory' => $profile?->size_category ?? 'boutique',
                    'founded' => $profile?->founded ?? '',
                    'description' => $profile?->headline ?? '',
                    'about' => $profile?->about ?? $organization->about ?? '',
                    'portfolio' => [],
                    'showreelPoster' => '',
                    'services' => $profile?->services ?? [],
                    'featuredProjects' => [],
                    'team' => [],
                ];
            });

        return response()->json($studios);
    }

    public function projects(): JsonResponse
    {
        $projects = Project::query()
            ->with(['category', 'organization'])
            ->where('status', ProjectStatus::Open)
            ->latest('published_at')
            ->get()
            ->map(fn (Project $project) => [
                'id' => (string) $project->id,
                'slug' => $project->slug,
                'title' => $project->title,
                'organization' => $project->organization?->name ?? $project->owner?->name ?? '',
                'organizationLocation' => $project->organization?->location ?? '',
                'category' => $project->category?->name ?? '',
                'summary' => $project->summary,
                'overview' => $project->overview,
                'requirements' => $project->requirements,
                'thumbnail' => '',
                'skills' => $project->skills ?? [],
                'software' => $project->software ?? [],
                'budgetMin' => (int) (Money::minorToDollars($project->budget_min) ?? 0),
                'budgetMax' => (int) (Money::minorToDollars($project->budget_max) ?? 0),
                'deadline' => $project->deadline?->toDateString() ?? '',
                'postedAt' => $project->published_at?->toDateString() ?? '',
                'projectType' => $project->project_type?->value,
                'shotCount' => $project->shot_count ?? 0,
                'deliverables' => $project->deliverables ?? [],
                'timeline' => $project->timeline ?? '',
                'ndaRequired' => (bool) $project->nda_required,
                'attachments' => [],
            ]);

        return response()->json($projects);
    }

    public function services(): JsonResponse
    {
        $services = Service::query()->orderBy('sort_order')->get()->map(fn (Service $service) => [
            'slug' => $service->slug,
            'name' => $service->name,
            'summary' => $service->summary,
            'description' => $service->description,
            'image' => '',
            'examples' => $service->examples ?? [],
            'tools' => $service->tools ?? [],
        ]);

        return response()->json($services);
    }
}
