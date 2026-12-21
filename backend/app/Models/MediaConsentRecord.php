<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MediaConsentRecord extends Model
{
    protected $fillable = [
        'media_asset_id',
        'owner_user_id',
        'copyright_ownership',
        'permission_to_publish',
        'nda_confidentiality',
        'terms_version',
        'consented_at',
    ];

    protected function casts(): array
    {
        return [
            'copyright_ownership' => 'boolean',
            'permission_to_publish' => 'boolean',
            'nda_confidentiality' => 'boolean',
            'consented_at' => 'datetime',
        ];
    }

    public function mediaAsset(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class);
    }
}
