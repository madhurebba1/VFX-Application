<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudioProfile extends Model
{
    protected $fillable = [
        'organization_id',
        'headline',
        'about',
        'team_size',
        'size_category',
        'founded',
        'location',
        'specializations',
        'services',
        'showreel_title',
        'showreel_video_id',
    ];

    protected function casts(): array
    {
        return [
            'specializations' => 'array',
            'services' => 'array',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
