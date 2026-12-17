<?php

namespace App\Services;

use App\Enums\AssignmentStatus;
use App\Enums\DeliverableStatus;
use App\Enums\ProjectStatus;
use App\Enums\ProposalStatus;
use App\Exceptions\ConflictException;
use App\Models\Assignment;
use App\Models\Project;
use App\Models\Proposal;
use App\Models\User;
use App\Notifications\ProposalAccepted;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class AssignmentService
{
    public function accept(Proposal $proposal, User $actor): Assignment
    {
        return DB::transaction(function () use ($proposal, $actor) {
            $locked = Proposal::query()->whereKey($proposal->id)->lockForUpdate()->firstOrFail();
            $project = Project::query()->whereKey($locked->project_id)->lockForUpdate()->firstOrFail();

            if (! $actor->managesProject($project)) {
                throw new ConflictException('You cannot accept this proposal.');
            }

            if (! in_array($locked->status, [ProposalStatus::Submitted, ProposalStatus::Shortlisted], true)) {
                throw new ConflictException('Only a submitted or shortlisted proposal can be accepted.');
            }

            if ($project->assignments()->whereNotIn('status', [AssignmentStatus::Cancelled->value])->exists()) {
                throw new ConflictException('This project already has an assignment.');
            }

            $agreed = $locked->estimated_cost ?? $project->budget_max;
            $deadline = $project->deadline;
            if ($deadline === null && $locked->estimated_days) {
                $deadline = now()->addDays($locked->estimated_days)->toDateString();
            }

            $assignment = Assignment::create([
                'project_id' => $project->id,
                'proposal_id' => $locked->id,
                'assignee_user_id' => $locked->user_id,
                'organization_id' => $project->organization_id,
                'status' => AssignmentStatus::Active,
                'agreed_budget' => $agreed,
                'currency' => $project->currency,
                'deadline' => $deadline,
                'started_at' => now(),
            ]);

            $locked->update(['status' => ProposalStatus::Accepted]);

            Proposal::query()
                ->where('project_id', $project->id)
                ->where('id', '!=', $locked->id)
                ->whereIn('status', [ProposalStatus::Submitted->value, ProposalStatus::Shortlisted->value])
                ->update(['status' => ProposalStatus::Declined->value]);

            $project->update(['status' => ProjectStatus::Assigned]);

            $locked->user?->notify(new ProposalAccepted($locked, $assignment));

            return $assignment->load(['project', 'assignee.providerProfile', 'proposal']);
        });
    }

    public function update(Assignment $assignment, User $actor, AssignmentStatus $status): Assignment
    {
        return DB::transaction(function () use ($assignment, $actor, $status) {
            $locked = Assignment::query()->whereKey($assignment->id)->lockForUpdate()->firstOrFail();

            if (! $actor->managesProject($locked->project)) {
                throw new ConflictException('You cannot update this assignment.');
            }

            if ($status === AssignmentStatus::Completed) {
                $accepted = $locked->deliverables()
                    ->where('status', DeliverableStatus::Accepted->value)
                    ->exists();

                if (! $accepted) {
                    throw new ConflictException('Approve a deliverable before completing the assignment.');
                }

                $locked->forceFill([
                    'status' => AssignmentStatus::Completed,
                    'completed_at' => now(),
                ])->save();
                $locked->project->update(['status' => ProjectStatus::Completed]);

                return $locked->refresh();
            }

            if ($status === AssignmentStatus::Cancelled) {
                $locked->update(['status' => AssignmentStatus::Cancelled]);
                $locked->project->update([
                    'status' => ProjectStatus::Cancelled,
                    'closed_at' => now(),
                ]);

                return $locked->refresh();
            }

            throw new ConflictException('That assignment status cannot be set directly.');
        });
    }

    public function agreedDollars(Assignment $assignment): float
    {
        return Money::minorToDollars($assignment->agreed_budget) ?? 0;
    }
}
