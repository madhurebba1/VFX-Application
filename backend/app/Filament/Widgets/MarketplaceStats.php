<?php

namespace App\Filament\Widgets;

use App\Enums\ProjectStatus;
use App\Enums\UserStatus;
use App\Models\Assignment;
use App\Models\MediaAsset;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Project;
use App\Models\Proposal;
use App\Models\Review;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class MarketplaceStats extends BaseWidget
{
    public static function canView(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    protected function getStats(): array
    {
        return [
            Stat::make('Users', (string) User::query()->count()),
            Stat::make('Active users', (string) User::query()->where('status', UserStatus::Active)->count()),
            Stat::make('Freelancers', (string) User::query()->where('account_type', 'freelancer')->count()),
            Stat::make('Teams', (string) Organization::query()->where('type', 'independent_team')->count()),
            Stat::make('Studios', (string) Organization::query()->where('type', 'vfx_studio')->count()),
            Stat::make('Production companies', (string) Organization::query()->where('type', 'production_company')->count()),
            Stat::make('Organizations', (string) Organization::query()->count()),
            Stat::make('Published projects', (string) Project::query()->whereNotNull('published_at')->count()),
            Stat::make('Open projects', (string) Project::query()->where('status', ProjectStatus::Open)->count()),
            Stat::make('Active assignments', (string) Assignment::query()->where('status', 'active')->count()),
            Stat::make('Pending media', (string) MediaAsset::query()->whereIn('review_status', ['pending', 'submitted', 'in_review'])->count()),
            Stat::make('Proposals', (string) Proposal::query()->count()),
            Stat::make('Reviews', (string) Review::query()->count()),
            Stat::make('Payments', (string) (auth()->user()?->isFinanceAdmin() ? Payment::query()->count() : 0)),
        ];
    }
}
