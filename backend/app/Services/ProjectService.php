<?php

namespace App\Services;

use App\Enums\ProjectStatus;
use App\Exceptions\ConflictException;
use App\Models\Category;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Support\Money;
use App\Support\Slugger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProjectService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $owner, array $data): Project
    {
        $status = ProjectStatus::from($data['status'] ?? ProjectStatus::Draft->value);
        if (! in_array($status, [ProjectStatus::Draft, ProjectStatus::Open], true)) {
            throw ValidationException::withMessages([
                'status' => ['A new project can be saved as a draft or published.'],
            ]);
        }

        $this->assertPublishable($status, $data);

        return DB::transaction(function () use ($owner, $data, $status) {
            $organization = $this->organization($owner, $data['organization_id'] ?? null);

            return Project::create([
                'owner_user_id' => $owner->id,
                'organization_id' => $organization?->id,
                'category_id' => $this->categoryId($data),
                'title' => $data['title'],
                'slug' => Slugger::unique(Project::class, (string) $data['title']),
                'summary' => $data['summary'],
                'overview' => $data['overview'],
                'requirements' => $data['requirements'],
                'project_type' => $data['project_type'],
                'status' => $status,
                'budget_min' => Money::dollarsToMinor($data['budget_min']),
                'budget_max' => Money::dollarsToMinor($data['budget_max']),
                'currency' => 'INR',
                'deadline' => $data['deadline'] ?? null,
                'shot_count' => $data['shot_count'] ?? null,
                'timeline' => $data['timeline'] ?? null,
                'nda_required' => (bool) ($data['nda_required'] ?? false),
                'skills' => $data['skills'] ?? [],
                'software' => $data['software'] ?? [],
                'deliverables' => $data['deliverables'] ?? [],
                'experience_preference' => $data['experience_preference'] ?? null,
                'production_details' => $data['production_details'] ?? null,
                'published_at' => $status === ProjectStatus::Open ? now() : null,
            ])->load(['category', 'organization', 'owner', 'attachments']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Project $project, array $data): Project
    {
        if (in_array($project->status, [ProjectStatus::Completed, ProjectStatus::Cancelled], true)) {
            throw new ConflictException('A closed project cannot be edited.');
        }

        if (isset($data['title']) && $data['title'] !== $project->title) {
            $project->title = $data['title'];
        }

        foreach (['summary', 'overview', 'requirements', 'project_type', 'timeline', 'experience_preference', 'production_details', 'deadline', 'shot_count'] as $field) {
            if (array_key_exists($field, $data)) {
                $project->{$field} = $data[$field];
            }
        }

        if (array_key_exists('category_id', $data) || array_key_exists('category', $data)) {
            $project->category_id = $this->categoryId($data);
        }

        if (isset($data['budget_min'])) {
            $project->budget_min = Money::dollarsToMinor($data['budget_min']);
        }

        if (isset($data['budget_max'])) {
            $project->budget_max = Money::dollarsToMinor($data['budget_max']);
        }

        if ($project->budget_max < $project->budget_min) {
            throw ValidationException::withMessages([
                'budget_max' => ['The maximum budget must be at least the minimum.'],
            ]);
        }

        foreach (['skills', 'software', 'deliverables'] as $list) {
            if (array_key_exists($list, $data)) {
                $project->{$list} = $data[$list];
            }
        }

        if (array_key_exists('nda_required', $data)) {
            $project->nda_required = (bool) $data['nda_required'];
        }

        $project->save();

        return $project->refresh()->load(['category', 'organization', 'owner', 'attachments']);
    }

    public function publish(Project $project): Project
    {
        if ($project->status !== ProjectStatus::Draft) {
            throw new ConflictException('Only a draft project can be published.');
        }

        $this->assertPublishable(ProjectStatus::Open, [
            'deadline' => $project->deadline?->toDateString(),
            'shot_count' => $project->shot_count,
            'budget_min' => Money::minorToDollars($project->budget_min),
            'budget_max' => Money::minorToDollars($project->budget_max),
        ]);

        $project->forceFill([
            'status' => ProjectStatus::Open,
            'published_at' => now(),
        ])->save();

        return $project->refresh()->load(['category', 'organization', 'owner', 'attachments']);
    }

    public function close(Project $project): Project
    {
        if (in_array($project->status, [ProjectStatus::Assigned, ProjectStatus::Completed], true)) {
            throw new ConflictException('Finish or cancel the assignment before closing this project.');
        }

        $project->forceFill([
            'status' => ProjectStatus::Cancelled,
            'closed_at' => now(),
        ])->save();

        return $project->refresh();
    }

    public function reopen(Project $project): Project
    {
        if ($project->status !== ProjectStatus::Cancelled) {
            throw new ConflictException('Only a closed project can be reopened.');
        }

        if ($project->assignments()->exists()) {
            throw new ConflictException('A project with an assignment cannot be reopened.');
        }

        $project->forceFill([
            'status' => ProjectStatus::Draft,
            'closed_at' => null,
        ])->save();

        return $project->refresh()->load(['category', 'organization', 'owner', 'attachments']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertPublishable(ProjectStatus $status, array $data): void
    {
        if ($status !== ProjectStatus::Open) {
            return;
        }

        $errors = [];
        if (empty($data['deadline'])) {
            $errors['deadline'] = ['A published project needs a deadline.'];
        }
        if (! isset($data['shot_count']) || (int) $data['shot_count'] < 1) {
            $errors['shot_count'] = ['A published project needs a shot count.'];
        }
        if (($data['budget_max'] ?? 0) < ($data['budget_min'] ?? 0)) {
            $errors['budget_max'] = ['The maximum budget must be at least the minimum.'];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function categoryId(array $data): int
    {
        if (! empty($data['category_id'])) {
            return (int) $data['category_id'];
        }

        $category = Category::query()->where('slug', $data['category'])->first();
        if ($category === null) {
            throw ValidationException::withMessages([
                'category' => ['Choose a VFX category.'],
            ]);
        }

        return $category->id;
    }

    private function organization(User $owner, mixed $organizationId): ?Organization
    {
        if ($organizationId === null || $organizationId === '') {
            return null;
        }

        $organization = Organization::query()->find($organizationId);
        if ($organization === null || ! $owner->managesOrganization($organization)) {
            throw ValidationException::withMessages([
                'organization_id' => ['Choose an organization you manage.'],
            ]);
        }

        return $organization;
    }
}
