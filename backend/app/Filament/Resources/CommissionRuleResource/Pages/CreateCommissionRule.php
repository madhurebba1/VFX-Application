<?php

namespace App\Filament\Resources\CommissionRuleResource\Pages;

use App\Filament\Resources\CommissionRuleResource;
use App\Services\CommissionRuleService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateCommissionRule extends CreateRecord
{
    protected static string $resource = CommissionRuleResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(CommissionRuleService::class)->activate(
            auth()->user(),
            (int) $data['version'],
            (int) $data['rate_bps'],
        );
    }
}
