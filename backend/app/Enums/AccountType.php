<?php

namespace App\Enums;

enum AccountType: string
{
    case Freelancer = 'freelancer';
    case IndependentTeam = 'independent_team';
    case VfxStudio = 'vfx_studio';
    case ProductionCompany = 'production_company';
    case Admin = 'admin';

    public function requiresOrganization(): bool
    {
        return in_array($this, [
            self::IndependentTeam,
            self::VfxStudio,
            self::ProductionCompany,
        ], true);
    }

    public function organizationType(): ?OrganizationType
    {
        return match ($this) {
            self::IndependentTeam => OrganizationType::IndependentTeam,
            self::VfxStudio => OrganizationType::VfxStudio,
            self::ProductionCompany => OrganizationType::ProductionCompany,
            default => null,
        };
    }

    public static function fromInput(string $value): self
    {
        return match ($value) {
            'team' => self::IndependentTeam,
            'studio' => self::VfxStudio,
            'production' => self::ProductionCompany,
            default => self::from($value),
        };
    }
}
