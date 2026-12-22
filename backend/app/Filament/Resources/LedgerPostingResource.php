<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LedgerPostingResource\Pages;
use App\Models\LedgerPosting;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class LedgerPostingResource extends Resource
{
    protected static ?string $model = LedgerPosting::class;

    protected static ?string $navigationIcon = 'heroicon-o-scale';

    protected static ?string $navigationGroup = 'Finance';

    public static function canViewAny(): bool
    {
        return auth()->user()?->isFinanceAdmin() ?? false;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('reference'),
                Tables\Columns\TextColumn::make('event_type'),
                Tables\Columns\TextColumn::make('currency'),
                Tables\Columns\TextColumn::make('label'),
            ])
            ->actions([])
            ->bulkActions([]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLedgerPostings::route('/'),
        ];
    }
}
