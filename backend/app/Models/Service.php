<?php

namespace App\Models;

use App\Models\Concerns\HasSlugRouteKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Service extends Model
{
    use HasSlugRouteKey, SoftDeletes;

    protected $fillable = [
        'category_id',
        'name',
        'slug',
        'summary',
        'description',
        'tools',
        'examples',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'tools' => 'array',
            'examples' => 'array',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function providerListings(): HasMany
    {
        return $this->hasMany(ProviderService::class);
    }
}
