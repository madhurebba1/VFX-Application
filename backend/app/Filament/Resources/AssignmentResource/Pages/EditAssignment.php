<?php

namespace App\Filament\Resources\AssignmentResource\Pages;

use App\Filament\Resources\AssignmentResource;
use Filament\Resources\Pages\EditRecord;

/**
 * Not registered. Direct assignment edits are closed so status changes go through AssignmentService.
 */
class EditAssignment extends EditRecord
{
    protected static string $resource = AssignmentResource::class;

    public static function canAccess(array $parameters = []): bool
    {
        return false;
    }
}
