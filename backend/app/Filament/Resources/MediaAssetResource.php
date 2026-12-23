<?php

namespace App\Filament\Resources;

use App\Filament\Resources\MediaAssetResource\Pages;
use App\Filament\Concerns\AdminOnlyResource;
use App\Models\MediaAsset;
use App\Services\MediaWorkflowService;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MediaAssetResource extends Resource
{
    use AdminOnlyResource;

    protected static ?string $model = MediaAsset::class;

    protected static ?string $navigationIcon = 'heroicon-o-film';

    protected static ?string $navigationGroup = 'Marketplace';

    protected static ?string $navigationLabel = 'Media submissions';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->whereIn('source_type', ['external_youtube', 'rebba_youtube'])
            ->with(['owner', 'consent', 'reviewLogs', 'publications']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('title')->searchable(),
                Tables\Columns\TextColumn::make('source_type')->label('Type'),
                Tables\Columns\TextColumn::make('owner.name')->label('Uploader'),
                Tables\Columns\TextColumn::make('owner_type')->label('Account'),
                Tables\Columns\TextColumn::make('review_status')->label('Status'),
                Tables\Columns\TextColumn::make('vfx_category'),
                Tables\Columns\IconColumn::make('consent.copyright_ownership')->boolean()->label('Copyright'),
                Tables\Columns\IconColumn::make('consent.nda_confidentiality')->boolean()->label('NDA'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('source_type')->options([
                    'external_youtube' => 'YouTube link',
                    'rebba_youtube' => 'RebbaStudio upload',
                ]),
                Tables\Filters\SelectFilter::make('review_status')->options([
                    'pending_review' => 'Pending review',
                    'approved' => 'Approved',
                    'rejected' => 'Rejected',
                    'published' => 'Published',
                    'removal_requested' => 'Removal requested',
                    'removed' => 'Removed',
                ]),
            ])
            ->actions([
                Tables\Actions\Action::make('preview')
                    ->visible(fn (MediaAsset $record) => $record->source_type === 'rebba_youtube' && $record->path !== '')
                    ->url(fn (MediaAsset $record) => url('/api/v1/media/'.$record->id.'/preview'))
                    ->openUrlInNewTab(),
                Tables\Actions\Action::make('approve')
                    ->visible(fn (MediaAsset $record) => $record->review_status === 'pending_review')
                    ->action(function (MediaAsset $record): void {
                        app(MediaWorkflowService::class)->approve($record, auth()->user(), null);
                        Notification::make()->title('Submission approved')->success()->send();
                    }),
                Tables\Actions\Action::make('reject')
                    ->visible(fn (MediaAsset $record) => $record->review_status === 'pending_review')
                    ->form([
                        Forms\Components\Textarea::make('reason')->required(),
                    ])
                    ->action(function (MediaAsset $record, array $data): void {
                        app(MediaWorkflowService::class)->reject($record, auth()->user(), $data['reason']);
                        Notification::make()->title('Submission rejected')->success()->send();
                    }),
                Tables\Actions\Action::make('publish')
                    ->visible(fn (MediaAsset $record) => $record->source_type === 'rebba_youtube' && $record->review_status === 'approved')
                    ->form([
                        Forms\Components\TextInput::make('video_id')->required()->length(11),
                        Forms\Components\TextInput::make('channel_id')->required(),
                        Forms\Components\Select::make('visibility')->options([
                            'public' => 'Public',
                            'unlisted' => 'Unlisted',
                            'private' => 'Private',
                        ])->required(),
                    ])
                    ->action(function (MediaAsset $record, array $data): void {
                        app(MediaWorkflowService::class)->publish(
                            $record,
                            auth()->user(),
                            $data['video_id'],
                            $data['channel_id'],
                            $data['visibility'],
                        );
                        Notification::make()->title('Publication recorded')->success()->send();
                    }),
                Tables\Actions\Action::make('remove')
                    ->visible(fn (MediaAsset $record) => in_array($record->review_status, ['published', 'removal_requested', 'approved'], true))
                    ->action(function (MediaAsset $record): void {
                        app(MediaWorkflowService::class)->remove($record, auth()->user(), 'Removed by admin');
                        Notification::make()->title('Media removed')->success()->send();
                    }),
                Tables\Actions\ViewAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMediaAssets::route('/'),
            'view' => Pages\ViewMediaAsset::route('/{record}'),
        ];
    }
}
