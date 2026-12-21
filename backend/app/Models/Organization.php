<?php

namespace App\Models;

use App\Enums\OrganizationType;
use App\Models\Concerns\HasSlugRouteKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Organization extends Model
{
    use HasSlugRouteKey, SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'type',
        'location',
        'website',
        'about',
    ];

    protected function casts(): array
    {
        return [
            'type' => OrganizationType::class,
        ];
    }

    public function members(): HasMany
    {
        return $this->hasMany(OrganizationMember::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'organization_members')
            ->withPivot(['role', 'is_primary'])
            ->withTimestamps();
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(OrganizationInvitation::class);
    }

    public function studioProfile(): HasOne
    {
        return $this->hasOne(StudioProfile::class);
    }

    public function mediaAssets(): HasMany
    {
        return $this->hasMany(MediaAsset::class);
    }

    public function publicImageUrl(string $category): ?string
    {
        $media = $this->relationLoaded('mediaAssets')
            ? $this->mediaAssets
            : $this->mediaAssets()->where('category', $category)->latest('id')->get();

        return $media
            ->first(fn (MediaAsset $asset) => $asset->category === $category && $asset->isPubliclyVisible())
            ?->publicUrl();
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function portfolios(): HasMany
    {
        return $this->hasMany(Portfolio::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class, 'subject_organization_id');
    }
}
