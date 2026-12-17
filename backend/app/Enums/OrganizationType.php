<?php

namespace App\Enums;

enum OrganizationType: string
{
    case IndependentTeam = 'independent_team';
    case VfxStudio = 'vfx_studio';
    case ProductionCompany = 'production_company';
}
