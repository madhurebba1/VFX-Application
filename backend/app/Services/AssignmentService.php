<?php

namespace App\Services;

use App\Enums\AssignmentStatus;
use App\Enums\DeliverableStatus;
use App\Enums\PayeeType;
use App\Enums\ProjectStatus;
use App\Enums\ProposalStatus;
use App\Exceptions\ConflictException;
use App\Models\Assignment;
use App\Models\AssignmentAuditLog;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Proposal;
use App\Models\User;
use App\Notifications\ProposalAccepted;
use App\Support\AssignmentSnapshot;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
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

            $alreadyAssigned = Assignment::query()
                ->where('project_id', $project->id)
                ->whereNotIn('status', [AssignmentStatus::Cancelled->value])
                ->lockForUpdate()
                ->exists();

            if ($alreadyAssigned) {
                throw new ConflictException('This project already has an assignment.');
            }

            if (! AssignmentSnapshot::validPaise($locked->estimated_cost)) {
                throw new ConflictException('A negotiated amount is required. The project budget is not the agreed price.');
            }

            $currency = $this->acceptableCurrency($locked);
            $payeeType = $this->verifiedPayeeType($locked);
            $acceptedAt = now();
            $deadline = $project->deadline;
            if ($deadline === null && $locked->estimated_days) {
                $deadline = $acceptedAt->copy()->addDays($locked->estimated_days)->toDateString();
            }

            $payer = User::query()->find($project->owner_user_id);
            $payerOrganization = $project->organization_id
                ? Organization::query()->find($project->organization_id)
                : null;
            $payee = User::query()->find($locked->user_id);
            $payeeOrganization = $locked->payee_organization_id
                ? Organization::query()->find($locked->payee_organization_id)
                : null;

            try {
                $assignment = Assignment::create([
                    'project_id' => $project->id,
                    'proposal_id' => $locked->id,
                    'payer_user_id' => $project->owner_user_id,
                    'assignee_user_id' => $locked->user_id,
                    'organization_id' => $project->organization_id,
                    'payee_organization_id' => $payeeOrganization?->id,
                    'payee_type' => $payeeType,
                    'status' => AssignmentStatus::Active,
                    'agreed_budget' => $locked->estimated_cost,
                    'currency' => $currency,
                    'snapshot_version' => 1,
                    'commercial_terms' => [
                        'role_title' => $locked->role_title,
                        'letter' => $locked->letter,
                        'rate' => $locked->rate,
                        'availability' => $locked->availability?->value ?? $locked->availability,
                        'estimated_days' => $locked->estimated_days,
                        'payer_name' => $payer?->name,
                        'payer_organization_name' => $payerOrganization?->name,
                        'payee_name' => $payee?->name,
                        'payee_organization_name' => $payeeOrganization?->name,
                    ],
                    'deadline' => $deadline,
                    'started_at' => $acceptedAt,
                    'accepted_at' => $acceptedAt,
                ]);
            } catch (UniqueConstraintViolationException) {
                throw new ConflictException('This project already has an assignment.');
            }

            $assignment->refresh();

            if (! AssignmentSnapshot::matches($assignment->setRelation('proposal', $locked))) {
                throw new ConflictException('The assignment snapshot does not match the accepted proposal.');
            }

            $this->audit($assignment, $actor, 'accepted', null, AssignmentStatus::Active->value);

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

    public function update(Assignment $assignment, User $actor, AssignmentStatus $status, string $source = 'api'): Assignment
    {
        return DB::transaction(function () use ($assignment, $actor, $status, $source) {
            $locked = Assignment::query()->whereKey($assignment->id)->lockForUpdate()->firstOrFail();

            if (! $actor->managesProject($locked->project)) {
                throw new ConflictException('You cannot update this assignment.');
            }

            $from = $locked->status instanceof AssignmentStatus ? $locked->status->value : (string) $locked->status;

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
                $this->audit($locked, $actor, 'completed', $from, AssignmentStatus::Completed->value, $source);

                return $locked->refresh();
            }

            if ($status === AssignmentStatus::Cancelled) {
                $locked->update(['status' => AssignmentStatus::Cancelled]);
                $locked->project->update([
                    'status' => ProjectStatus::Cancelled,
                    'closed_at' => now(),
                ]);
                $this->audit($locked, $actor, 'cancelled', $from, AssignmentStatus::Cancelled->value, $source);

                return $locked->refresh();
            }

            throw new ConflictException('That assignment status cannot be set directly.');
        });
    }

    public function agreedAmount(Assignment $assignment): int
    {
        return Money::minorToMajor($assignment->agreed_budget) ?? 0;
    }

    private function acceptableCurrency(Proposal $proposal): string
    {
        $currency = strtoupper(trim((string) $proposal->currency));

        if ($currency === 'INR') {
            return 'INR';
        }

        throw new ConflictException(
            $currency === ''
                ? 'This proposal has no currency. Submit a new INR proposal. Existing amounts are not converted.'
                : 'Only an INR proposal can be accepted. Existing amounts are not converted.'
        );
    }

    private function verifiedPayeeType(Proposal $proposal): PayeeType
    {
        $raw = $proposal->getAttributes()['payee_type'] ?? null;

        if ($raw === null || $raw === '') {
            throw new ConflictException('This proposal has no payee type. It cannot be accepted.');
        }

        $payeeType = PayeeType::tryFrom((string) $raw);

        if ($payeeType === null) {
            throw new ConflictException('This proposal has an unknown payee type. It cannot be accepted.');
        }

        if ($payeeType === PayeeType::Freelancer && $proposal->payee_organization_id !== null) {
            throw new ConflictException('A freelancer proposal cannot name a payee organization.');
        }

        if ($payeeType === PayeeType::Team && $proposal->payee_organization_id === null) {
            throw new ConflictException('A team proposal must name the payee organization.');
        }

        return $payeeType;
    }

    private function audit(Assignment $assignment, User $actor, string $action, ?string $from, string $to, string $source = 'api'): void
    {
        AssignmentAuditLog::query()->create([
            'assignment_id' => $assignment->id,
            'actor_user_id' => $actor->id,
            'action' => $action,
            'from_status' => $from,
            'to_status' => $to,
            'source' => $source,
        ]);
    }
}
