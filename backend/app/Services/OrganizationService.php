<?php

namespace App\Services;

use App\Enums\OrganizationRole;
use App\Enums\OrganizationType;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationMember;
use App\Models\StudioProfile;
use App\Models\User;
use App\Notifications\OrganizationInvitationNotification;
use App\Support\Slugger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrganizationService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $owner, array $data): Organization
    {
        return DB::transaction(function () use ($owner, $data) {
            $type = OrganizationType::from($data['type']);
            $organization = Organization::create([
                'name' => $data['name'],
                'slug' => Slugger::unique(Organization::class, (string) $data['name']),
                'type' => $type,
                'location' => $data['location'] ?? null,
                'website' => $data['website'] ?? null,
                'about' => $data['about'] ?? null,
            ]);

            $this->addMember($organization, $owner, OrganizationRole::Owner, true);

            if ($type === OrganizationType::VfxStudio) {
                StudioProfile::create([
                    'organization_id' => $organization->id,
                    'headline' => $data['headline'] ?? $organization->name,
                    'about' => $organization->about,
                    'location' => $organization->location,
                ]);
            }

            return $organization->load(['members.user', 'studioProfile']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Organization $organization, array $data): Organization
    {
        $organization->fill([
            'name' => $data['name'] ?? $organization->name,
            'location' => $data['location'] ?? $organization->location,
            'website' => $data['website'] ?? $organization->website,
            'about' => $data['about'] ?? $organization->about,
        ]);

        if ($organization->isDirty('name')) {
            $organization->slug = Slugger::unique(Organization::class, $organization->name, $organization->id);
        }

        $organization->save();

        return $organization->refresh();
    }

    public function invite(Organization $organization, User $inviter, string $email, OrganizationRole $role): OrganizationInvitation
    {
        if ($role === OrganizationRole::Owner) {
            throw ValidationException::withMessages([
                'role' => ['Transfer the owner role from the organization record instead of inviting a second owner.'],
            ]);
        }

        $invitation = OrganizationInvitation::create([
            'organization_id' => $organization->id,
            'invited_by' => $inviter->id,
            'email' => $email,
            'role' => $role,
            'token' => Str::random(64),
            'expires_at' => now()->addDays(7),
        ]);

        $invitee = User::query()->where('email', $email)->first();
        if ($invitee) {
            $invitee->notify(new OrganizationInvitationNotification($invitation));
        } else {
            Notification::route('mail', $email)->notify(new OrganizationInvitationNotification($invitation));
        }

        return $invitation;
    }

    public function accept(User $user, string $token): OrganizationMember
    {
        return DB::transaction(function () use ($user, $token) {
            $invitation = OrganizationInvitation::query()
                ->where('token', $token)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $invitation->isOpen()) {
                throw ValidationException::withMessages([
                    'token' => ['This invitation is no longer valid.'],
                ]);
            }

            if (strcasecmp($invitation->email, $user->email) !== 0) {
                throw ValidationException::withMessages([
                    'token' => ['This invitation was sent to a different email address.'],
                ]);
            }

            $member = $this->addMember($invitation->organization, $user, $invitation->role, false);
            $invitation->forceFill(['accepted_at' => now()])->save();

            return $member;
        });
    }

    public function updateMemberRole(Organization $organization, User $actor, OrganizationMember $member, OrganizationRole $role): OrganizationMember
    {
        if ($member->organization_id !== $organization->id) {
            throw ValidationException::withMessages(['member' => ['That member does not belong to this organization.']]);
        }

        if ($role === OrganizationRole::Owner || $member->role === OrganizationRole::Owner) {
            throw ValidationException::withMessages(['role' => ['The owner role cannot be changed from this action.']]);
        }

        $actorRole = $this->roleFor($organization, $actor);
        if ($actorRole !== OrganizationRole::Owner && $role === OrganizationRole::Admin) {
            throw ValidationException::withMessages(['role' => ['Only the organization owner can assign an admin role.']]);
        }

        $member->update(['role' => $role]);

        return $member->refresh();
    }

    public function removeMember(Organization $organization, User $actor, OrganizationMember $member): void
    {
        if ($member->organization_id !== $organization->id) {
            throw ValidationException::withMessages(['member' => ['That member does not belong to this organization.']]);
        }

        if ($member->role === OrganizationRole::Owner) {
            throw ValidationException::withMessages(['member' => ['The organization owner cannot be removed.']]);
        }

        $actorRole = $this->roleFor($organization, $actor);
        if ($actorRole === OrganizationRole::Admin && $member->role === OrganizationRole::Admin && $actor->id !== $member->user_id) {
            throw ValidationException::withMessages(['member' => ['An admin cannot remove another admin.']]);
        }

        $member->delete();
    }

    public function revokeInvitation(OrganizationInvitation $invitation): OrganizationInvitation
    {
        if (! $invitation->isOpen()) {
            throw ValidationException::withMessages(['invitation' => ['This invitation is no longer open.']]);
        }

        $invitation->forceFill(['revoked_at' => now()])->save();

        return $invitation->refresh();
    }

    public function decline(User $user, string $token): OrganizationInvitation
    {
        return DB::transaction(function () use ($user, $token) {
            $invitation = OrganizationInvitation::query()
                ->where('token', $token)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $invitation->isOpen()) {
                throw ValidationException::withMessages(['token' => ['This invitation is no longer valid.']]);
            }

            if (strcasecmp($invitation->email, $user->email) !== 0) {
                throw ValidationException::withMessages(['token' => ['This invitation was sent to a different email address.']]);
            }

            $invitation->forceFill(['declined_at' => now()])->save();

            return $invitation->refresh();
        });
    }

    private function roleFor(Organization $organization, User $user): ?OrganizationRole
    {
        $membership = OrganizationMember::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $user->id)
            ->first();

        return $membership?->role;
    }

    private function addMember(Organization $organization, User $user, OrganizationRole $role, bool $primary): OrganizationMember
    {
        if ($primary) {
            OrganizationMember::query()
                ->where('user_id', $user->id)
                ->update(['is_primary' => false]);
        }

        return OrganizationMember::updateOrCreate(
            [
                'organization_id' => $organization->id,
                'user_id' => $user->id,
            ],
            [
                'role' => $role,
                'is_primary' => $primary,
            ],
        );
    }
}
