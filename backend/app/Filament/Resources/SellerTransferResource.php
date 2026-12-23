<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SellerTransferResource\Pages;
use App\Models\SellerTransfer;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class SellerTransferResource extends Resource
{
    protected static ?string $model = SellerTransfer::class;

    protected static ?string $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static ?string $navigationGroup = 'Finance';

    protected static ?string $navigationLabel = 'Transfers';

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
        return $table->columns([
            Tables\Columns\TextColumn::make('reference')->searchable(),
            Tables\Columns\TextColumn::make('status'),
            Tables\Columns\TextColumn::make('amount_paise'),
            Tables\Columns\TextColumn::make('currency'),
            Tables\Columns\TextColumn::make('payment_id'),
        ])->actions([])->bulkActions([]);
    }

    public static function canCreate(): bool { return false; }
    public static function canEdit(Model $record): bool { return false; }
    public static function canDelete(Model $record): bool { return false; }

    public static function getPages(): array
    {
        return ['index' => Pages\ListSellerTransfers::route('/')];
    }
}
