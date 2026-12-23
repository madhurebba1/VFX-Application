<?php

namespace App\Filament\Resources;

use App\Enums\AssignmentStatus;
use App\Filament\Resources\AssignmentResource\Pages;
use App\Filament\Concerns\AdminOnlyResource;
use App\Models\Assignment;
use App\Services\AssignmentService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class AssignmentResource extends Resource
{
    use AdminOnlyResource;

    protected static ?string $model = Assignment::class;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static ?string $navigationGroup = 'Marketplace';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('status')->disabled()->dehydrated(false),
            Forms\Components\TextInput::make('agreed_budget')->disabled()->dehydrated(false),
            Forms\Components\TextInput::make('currency')->disabled()->dehydrated(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('status')->searchable(),
                Tables\Columns\TextColumn::make('agreed_budget')->searchable(),
                Tables\Columns\TextColumn::make('currency')->searchable(),
            ])
            ->actions([
                Tables\Actions\Action::make('complete')
                    ->visible(fn (Assignment $record): bool => auth()->user()?->can('update', $record) ?? false)
                    ->action(fn (Assignment $record) => static::changeStatus($record, AssignmentStatus::Completed)),
                Tables\Actions\Action::make('cancel')
                    ->visible(fn (Assignment $record): bool => auth()->user()?->can('update', $record) ?? false)
                    ->action(fn (Assignment $record) => static::changeStatus($record, AssignmentStatus::Cancelled)),
            ])
            ->bulkActions([]);
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAssignments::route('/'),
        ];
    }

    private static function changeStatus(Assignment $record, AssignmentStatus $status): void
    {
        $user = auth()->user();

        if ($user === null || ! $user->can('update', $record)) {
            Notification::make()->title('You cannot update this assignment.')->danger()->send();

            return;
        }

        app(AssignmentService::class)->update($record, $user, $status, 'filament');
    }
}
