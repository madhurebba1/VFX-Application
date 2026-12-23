<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PaymentAuditLogResource\Pages;
use App\Models\PaymentAuditLog;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class PaymentAuditLogResource extends Resource
{
    protected static ?string $model = PaymentAuditLog::class;

    protected static ?string $navigationIcon = 'heroicon-o-shield-check';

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
        return $table->columns([
            Tables\Columns\TextColumn::make('action'),
            Tables\Columns\TextColumn::make('subject_type'),
            Tables\Columns\TextColumn::make('subject_id'),
            Tables\Columns\TextColumn::make('from_status'),
            Tables\Columns\TextColumn::make('to_status'),
            Tables\Columns\TextColumn::make('created_at')->dateTime(),
        ])->actions([])->bulkActions([]);
    }

    public static function canCreate(): bool { return false; }
    public static function canEdit(Model $record): bool { return false; }
    public static function canDelete(Model $record): bool { return false; }

    public static function getPages(): array
    {
        return ['index' => Pages\ListPaymentAuditLogs::route('/')];
    }
}
