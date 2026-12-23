<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CommissionRuleResource\Pages;
use App\Models\CommissionRule;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class CommissionRuleResource extends Resource
{
    protected static ?string $model = CommissionRule::class;

    protected static ?string $navigationIcon = 'heroicon-o-calculator';

    protected static ?string $navigationGroup = 'Finance';

    public static function canViewAny(): bool
    {
        return auth()->user()?->isFinanceAdmin() ?? false;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('version')->numeric()->required(),
            Forms\Components\TextInput::make('rate_bps')->numeric()->required()->helperText('Basis points. 1000 = 10%.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            Tables\Columns\TextColumn::make('version'),
            Tables\Columns\TextColumn::make('currency'),
            Tables\Columns\TextColumn::make('rate_bps'),
            Tables\Columns\IconColumn::make('active')->boolean(),
            Tables\Columns\TextColumn::make('effective_from')->dateTime(),
            Tables\Columns\TextColumn::make('effective_to')->dateTime(),
        ])->actions([])->bulkActions([]);
    }

    public static function canEdit(Model $record): bool { return false; }
    public static function canDelete(Model $record): bool { return false; }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCommissionRules::route('/'),
            'create' => Pages\CreateCommissionRule::route('/create'),
        ];
    }
}
