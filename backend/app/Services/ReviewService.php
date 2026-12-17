<?php

namespace App\Services;

use App\Enums\AssignmentStatus;
use App\Exceptions\ConflictException;
use App\Models\Assignment;
use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReviewService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $reviewer, array $data): Review
    {
        return DB::transaction(function () use ($reviewer, $data) {
            $assignment = Assignment::query()->whereKey($data['assignment_id'])->lockForUpdate()->firstOrFail();

            if ($assignment->status !== AssignmentStatus::Completed) {
                throw new ConflictException('Reviews are available after the assignment is completed.');
            }

            $isAssignee = $assignment->assignee_user_id === $reviewer->id;
            $isClient = $reviewer->managesProject($assignment->project);

            if (! $isAssignee && ! $isClient) {
                throw new ConflictException('Only the client or the assigned provider can review this work.');
            }

            $subjectUserId = $data['subject_user_id'] ?? null;
            $subjectOrganizationId = $data['subject_organization_id'] ?? null;

            if (($subjectUserId === null) === ($subjectOrganizationId === null)) {
                throw ValidationException::withMessages([
                    'subject_user_id' => ['Review either the provider or the hiring organization.'],
                ]);
            }

            if ($isClient && (int) $subjectUserId !== $assignment->assignee_user_id) {
                throw ValidationException::withMessages([
                    'subject_user_id' => ['The client reviews the assigned provider.'],
                ]);
            }

            if ($isAssignee && ! $isClient) {
                $organizationId = $assignment->organization_id ?? $assignment->project->organization_id;
                if ($organizationId === null) {
                    if ($subjectOrganizationId !== null || (int) $subjectUserId !== (int) $assignment->project->owner_user_id) {
                        throw ValidationException::withMessages([
                            'subject_user_id' => ['The provider reviews the project owner when the project has no organization.'],
                        ]);
                    }
                } elseif ($subjectUserId !== null || (int) $subjectOrganizationId !== (int) $organizationId) {
                    throw ValidationException::withMessages([
                        'subject_organization_id' => ['The provider reviews the hiring organization.'],
                    ]);
                }
            }

            $exists = Review::query()
                ->where('project_id', $assignment->project_id)
                ->where('reviewer_user_id', $reviewer->id)
                ->where('subject_user_id', $subjectUserId)
                ->where('subject_organization_id', $subjectOrganizationId)
                ->exists();

            if ($exists) {
                throw new ConflictException('You have already reviewed this subject for the project.');
            }

            return Review::create([
                'project_id' => $assignment->project_id,
                'assignment_id' => $assignment->id,
                'reviewer_user_id' => $reviewer->id,
                'subject_user_id' => $subjectUserId,
                'subject_organization_id' => $subjectOrganizationId,
                'rating' => $data['rating'],
                'body' => $data['body'],
            ])->load(['reviewer', 'subjectUser', 'subjectOrganization', 'project']);
        });
    }
}
