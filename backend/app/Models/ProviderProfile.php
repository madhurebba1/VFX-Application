<?php

namespace App\Models;

use App\Enums\Availability;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProviderProfile extends Model
{
    protected $fillable = [
        'user_id',
        'category_id',
        'slug',
        'title',
        'discipline',
        'location',
        'bio',
        'short_description',
        'years_experience',
        'availability',
        'hourly_rate_min',
        'hourly_rate_max',
        'skills',
        'software',
        'showreel_title',
        'showreel_video_id',
    ];

    protected function casts(): array
    {
        return [
            'availability' => Availability::class,
            'skills' => 'array',
            'software' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
