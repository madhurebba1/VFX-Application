<?php

namespace App\Console\Commands;

use App\Models\MediaAsset;
use App\Services\MediaStorageService;
use Illuminate\Console\Command;

class CleanupMediaCommand extends Command
{
    protected $signature = 'media:cleanup';

    protected $description = 'Delete expired temporary video files while keeping publication history';

    public function handle(MediaStorageService $storage): int
    {
        $cutoff = now()->subDays((int) config('marketplace.media_retention_days', 30));

        $assets = MediaAsset::query()
            ->where('source_type', 'rebba_youtube')
            ->whereIn('review_status', ['rejected', 'removed', 'published'])
            ->where('updated_at', '<=', $cutoff)
            ->where('path', '!=', '')
            ->get();

        foreach ($assets as $asset) {
            $storage->deleteStoredFile($asset);
            $asset->update([
                'path' => '',
                'upload_status' => 'expired',
            ]);
        }

        $abandoned = MediaAsset::query()
            ->where('source_type', 'rebba_youtube')
            ->where('review_status', 'pending_review')
            ->where('submitted_at', '<=', $cutoff)
            ->where('path', '!=', '')
            ->get();

        foreach ($abandoned as $asset) {
            $storage->deleteStoredFile($asset);
            $asset->update([
                'path' => '',
                'upload_status' => 'expired',
                'review_status' => 'rejected',
                'visibility' => 'private',
            ]);
        }

        $this->info('Media cleanup finished.');

        return self::SUCCESS;
    }
}
