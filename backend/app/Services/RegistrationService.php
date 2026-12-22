<?php

namespace App\Services;

use App\Enums\AccountType;
use App\Enums\OrganizationRole;
use App\Enums\UserStatus;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\ProviderProfile;
use App\Models\StudioProfile;
use App\Models\User;
use App\Support\Slugger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegistrationService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function register(array $data): User
    {
        $accountType = AccountType::fromInput((string) $data['account_type']);

        if ($accountType === AccountType::Admin) {
            throw ValidationException::withMessages([
                'account_type' => ['Administrator accounts cannot be registered through the public API.'],
            ]);
        }

        [$canHire, $canProvide] = $this->capabilities($accountType, $data);

        $user = DB::transaction(function () use ($data, $accountType, $canHire, $canProvide) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'account_type' => $accountType,
                'can_hire' => $canHire,
                'can_provide_services' => $canProvide,
                'status' => UserStatus::Active,
                'title' => $data['title'] ?? null,
                'location' => $data['location'] ?? null,
            ]);

            if ($accountType->requiresOrganization()) {
                $organization = Organization::create([
                    'name' => $data['organization_name'],
                    'slug' => Slugger::unique(Organization::class, (string) $data['organization_name']),
                    'type' => $accountType->organizationType(),
                    'location' => $data['organization_location'] ?? $data['location'] ?? null,
                    'website' => $data['website'] ?? null,
                    'about' => $data['about'] ?? null,
                ]);

                OrganizationMember::create([
                    'organization_id' => $organization->id,
                    'user_id' => $user->id,
                    'role' => OrganizationRole::Owner,
                    'is_primary' => true,
                ]);

                if ($accountType === AccountType::VfxStudio) {
                    StudioProfile::create([
                        'organization_id' => $organization->id,
                        'headline' => $data['title'] ?? $organization->name,
                        'about' => $data['about'] ?? null,
                        'location' => $organization->location,
                        'team_size' => $data['team_size'] ?? null,
                    ]);
                }
            }

            if ($canProvide) {
                ProviderProfile::create([
                    'user_id' => $user->id,
                    'slug' => Slugger::unique(ProviderProfile::class, $user->name),
                    'title' => $data['title'] ?? $user->name,
                    'location' => $user->location,
                    'discipline' => $data['discipline'] ?? null,
                    'skills' => [],
                    'software' => [],
                ]);
            }

            return $user->load(['providerProfile', 'organizations', 'mediaAssets']);
        });

        try {
            $user->sendEmailVerificationNotification();
        } catch (\Throwable $exception) {
            report($exception);
        }

        return $user;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: bool, 1: bool}
     */
    private function capabilities(AccountType $accountType, array $data): array
    {
        $requestedHire = $this->requested($data, 'hire', 'can_hire');
        $requestedProvide = $this->requested($data, 'provide', 'can_provide_services');

        return match ($accountType) {
            AccountType::Freelancer, AccountType::IndependentTeam => [false, true],
            AccountType::VfxStudio => [true, true],
            AccountType::ProductionCompany => [true, $requestedProvide ?? false],
            AccountType::Admin => [false, false],
        };
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function requested(array $data, string $capability, string $booleanKey): ?bool
    {
        if (array_key_exists($booleanKey, $data)) {
            return (bool) $data[$booleanKey];
        }

        if (! isset($data['capabilities']) || ! is_array($data['capabilities'])) {
            return null;
        }

        return in_array($capability, $data['capabilities'], true);
    }
}
