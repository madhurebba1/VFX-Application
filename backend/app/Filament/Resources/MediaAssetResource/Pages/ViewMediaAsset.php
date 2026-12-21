<?php

namespace App\Filament\Resources\MediaAssetResource\Pages;

use App\Filament\Resources\MediaAssetResource;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Pages\ViewRecord;

class ViewMediaAsset extends ViewRecord
{
    protected static string $resource = MediaAssetResource::class;

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\TextEntry::make('title'),
            Infolists\Components\TextEntry::make('description'),
            Infolists\Components\TextEntry::make('source_type'),
            Infolists\Components\TextEntry::make('review_status'),
            Infolists\Components\TextEntry::make('external_id')->label('YouTube video ID'),
            Infolists\Components\TextEntry::make('external_channel_id')->label('Channel ID'),
            Infolists\Components\TextEntry::make('owner.name')->label('Uploader'),
            Infolists\Components\TextEntry::make('owner_type'),
            Infolists\Components\IconEntry::make('consent.copyright_ownership')->boolean(),
            Infolists\Components\IconEntry::make('consent.permission_to_publish')->boolean(),
            Infolists\Components\IconEntry::make('consent.nda_confidentiality')->boolean(),
            Infolists\Components\RepeatableEntry::make('reviewLogs')->schema([
                Infolists\Components\TextEntry::make('decision'),
                Infolists\Components\TextEntry::make('notes'),
                Infolists\Components\TextEntry::make('decided_at'),
            ]),
            Infolists\Components\RepeatableEntry::make('publications')->schema([
                Infolists\Components\TextEntry::make('video_id'),
                Infolists\Components\TextEntry::make('channel_id'),
                Infolists\Components\TextEntry::make('status'),
                Infolists\Components\TextEntry::make('visibility'),
                Infolists\Components\TextEntry::make('published_at'),
            ]),
        ]);
    }
}
