<?php

namespace App\Filament\Concerns;

trait AdminOnlyResource
{
    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }
}
