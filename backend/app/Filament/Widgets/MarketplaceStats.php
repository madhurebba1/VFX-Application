<?php

namespace App\Filament\Widgets;

use App\Enums\ProjectStatus;
use App\Models\Assignment;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Proposal;
use App\Models\Review;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class MarketplaceStats extends BaseWidget
{
    protected function getStats(): array
    {
        return [
            Stat::make('Users', (string) User::query()->count()),
            Stat::make('Organizations', (string) Organization::query()->count()),
            Stat::make('Open projects', (string) Project::query()->where('status', ProjectStatus::Open)->count()),
            Stat::make('Proposals', (string) Proposal::query()->count()),
            Stat::make('Assignments', (string) Assignment::query()->count()),
            Stat::make('Reviews', (string) Review::query()->count()),
        ];
    }
}
