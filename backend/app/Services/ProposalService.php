<?php

namespace App\Services;

use App\Enums\PayeeType;
use App\Enums\ProjectStatus;
use App\Enums\ProposalStatus;
use App\Exceptions\ConflictException;
use App\Models\Organization;
use App\Models\Portfolio;
use App\Models\Project;
use App\Models\Proposal;
use App\Models\User;
use App\Notifications\ProposalReceived;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProposalService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function submit(Project $project, User $provider, array $data): Proposal
    {
        return DB::transaction(function () use ($project, $provider, $data) {
            $locked = Project::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ProjectStatus::Open) {
                throw new ConflictException('Proposals are only accepted on open projects.');
            }

            if ($locked->owner_user_id === $provider->id) {
                throw new ConflictException('You cannot propose on your own project.');
            }

            $duplicate = Proposal::query()
                ->where('project_id', $locked->id)
                ->where('user_id', $provider->id)
                ->whereIn('status', [
                    ProposalStatus::Submitted->value,
                    ProposalStatus::Shortlisted->value,
                    ProposalStatus::Accepted->value,
                ])
                ->lockForUpdate()
                ->exists();

            if ($duplicate) {
                throw new ConflictException('You already have an active proposal on this project.');
            }

            $payee = $this->payee($locked, $provider, $data);

            $proposal = Proposal::create([
                'project_id' => $locked->id,
                'user_id' => $provider->id,
                'payee_type' => $payee['payee_type'],
                'payee_organization_id' => $payee['payee_organization_id'],
                'status' => ProposalStatus::Submitted,
                'role_title' => $data['role_title'],
                'letter' => $data['letter'],
                'rate' => $data['rate'] ?? null,
                'estimated_cost' => Money::majorToMinor($data['estimated_cost']),
                'currency' => 'INR',
                'estimated_days' => $data['estimated_days'] ?? null,
                'availability' => $data['availability'],
            ]);

            $portfolioIds = $data['portfolio_ids'] ?? [];
            if ($portfolioIds !== []) {
                $owned = Portfolio::query()
                    ->whereIn('id', $portfolioIds)
                    ->where('user_id', $provider->id)
                    ->pluck('id');

                if ($owned->count() !== count(array_unique($portfolioIds))) {
                    throw ValidationException::withMessages([
                        'portfolio_ids' => ['Portfolio references must belong to you.'],
                    ]);
                }

                $proposal->portfolios()->sync($owned);
            }

            $locked->owner?->notify(new ProposalReceived($proposal));

            return $proposal->load(['user.providerProfile', 'portfolios', 'project']);
        });
    }

    public function changeStatus(Proposal $proposal, User $actor, ProposalStatus $status): Proposal
    {
        return DB::transaction(function () use ($proposal, $actor, $status) {
            $locked = Proposal::query()->whereKey($proposal->id)->lockForUpdate()->firstOrFail();

            if ($actor->id === $locked->user_id) {
                if ($status !== ProposalStatus::Withdrawn) {
                    throw new ConflictException('You can withdraw your own proposal.');
                }

                if (! in_array($locked->status, [ProposalStatus::Submitted, ProposalStatus::Shortlisted], true)) {
                    throw new ConflictException('This proposal can no longer be withdrawn.');
                }

                $locked->update(['status' => ProposalStatus::Withdrawn]);

                return $locked->refresh();
            }

            if (! $actor->managesProject($locked->project)) {
                throw new ConflictException('You cannot change this proposal.');
            }

            if (! in_array($status, [ProposalStatus::Shortlisted, ProposalStatus::Declined], true)) {
                throw new ConflictException('Accept a proposal through the assignment workflow.');
            }

            if (! in_array($locked->status, [ProposalStatus::Submitted, ProposalStatus::Shortlisted], true)) {
                throw new ConflictException('This proposal can no longer be updated.');
            }

            $locked->update(['status' => $status]);

            if ($status === ProposalStatus::Shortlisted && $locked->project->status === ProjectStatus::Open) {
                $locked->project->update(['status' => ProjectStatus::InReview]);
            }

            return $locked->refresh()->load(['user.providerProfile', 'project']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{payee_type: PayeeType, payee_organization_id: int|null}
     */
    private function payee(Project $project, User $provider, array $data): array
    {
        $organizationId = $data['organization_id'] ?? null;

        if ($provider->account_type->requiresOrganization() && $organizationId === null) {
            throw ValidationException::withMessages([
                'organization_id' => ['Choose the team or company this proposal is submitted for.'],
            ]);
        }

        if ($organizationId === null) {
            return [
                'payee_type' => PayeeType::Freelancer,
                'payee_organization_id' => null,
            ];
        }

        $organization = Organization::query()->find($organizationId);
        if (! $organization instanceof Organization || ! $provider->managesOrganization($organization)) {
            throw ValidationException::withMessages([
                'organization_id' => ['You can only propose for an organization you manage.'],
            ]);
        }

        if ($project->organization_id !== null && (int) $organization->id === (int) $project->organization_id) {
            throw ValidationException::withMessages([
                'organization_id' => ['You cannot submit a proposal for the hiring organization.'],
            ]);
        }

        return [
            'payee_type' => PayeeType::Team,
            'payee_organization_id' => $organization->id,
        ];
    }
}
