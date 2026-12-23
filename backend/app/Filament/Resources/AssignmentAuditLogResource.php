<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\AdminOnlyResource;
use App\Filament\Resources\AssignmentAuditLogResource\Pages;
use App\Models\AssignmentAuditLog;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class AssignmentAuditLogResource extends Resource
{
    use AdminOnlyResource;

    protected static ?string $model = AssignmentAuditLog::class;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $navigationGroup = 'Audit';

    public static function form(Form $form): Form
    {
        return $form->schema([]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            Tables\Columns\TextColumn::make('assignment_id'),
            Tables\Columns\TextColumn::make('action'),
            Tables\Columns\TextColumn::make('from_status'),
            Tables\Columns\TextColumn::make('to_status'),
            Tables\Columns\TextColumn::make('source'),
            Tables\Columns\TextColumn::make('created_at')->dateTime(),
        ])->actions([])->bulkActions([]);
    }

    public static function canCreate(): bool { return false; }
    public static function canEdit(Model $record): bool { return false; }
    public static function canDelete(Model $record): bool { return false; }

    public static function getPages(): array
    {
        return ['index' => Pages\ListAssignmentAuditLogs::route('/')];
    }
}
