<?php

namespace App\Models;

use App\Enums\AccountType;
use App\Enums\OrganizationRole;
use App\Enums\UserStatus;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements FilamentUser, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'name',
        'email',
        'password',
        'account_type',
        'can_hire',
        'can_provide_services',
        'status',
        'title',
        'location',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'account_type' => AccountType::class,
            'status' => UserStatus::class,
            'can_hire' => 'boolean',
            'can_provide_services' => 'boolean',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->account_type === AccountType::Admin
            && $this->status === UserStatus::Active;
    }

    public function isAdmin(): bool
    {
        return $this->account_type === AccountType::Admin;
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new \App\Notifications\VerifyEmailNotification);
    }

    public function providerProfile(): HasOne
    {
        return $this->hasOne(ProviderProfile::class);
    }

    public function mediaAssets(): HasMany
    {
        return $this->hasMany(MediaAsset::class, 'owner_user_id');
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

    public function memberships(): HasMany
    {
        return $this->hasMany(OrganizationMember::class);
    }

    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class, 'organization_members')
            ->withPivot(['role', 'is_primary'])
            ->withTimestamps();
    }

    public function ownedProjects(): HasMany
    {
        return $this->hasMany(Project::class, 'owner_user_id');
    }

    public function proposals(): HasMany
    {
        return $this->hasMany(Proposal::class);
    }

    public function reviewsReceived(): HasMany
    {
        return $this->hasMany(Review::class, 'subject_user_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class, 'assignee_user_id');
    }

    public function portfolios(): HasMany
    {
        return $this->hasMany(Portfolio::class);
    }

    /**
     * @return list<int>
     */
    public function managedOrganizationIds(): array
    {
        if ($this->isAdmin()) {
            return Organization::query()->pluck('id')->all();
        }

        return $this->memberships()
            ->whereIn('role', [OrganizationRole::Owner->value, OrganizationRole::Admin->value])
            ->pluck('organization_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function managesOrganization(?Organization $organization): bool
    {
        if ($organization === null) {
            return false;
        }

        if ($this->isAdmin()) {
            return true;
        }

        return $this->memberships()
            ->where('organization_id', $organization->id)
            ->whereIn('role', [OrganizationRole::Owner->value, OrganizationRole::Admin->value])
            ->exists();
    }

    public function managesProject(Project $project): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        if ($this->id === $project->owner_user_id) {
            return true;
        }

        return $this->managesOrganization($project->organization);
    }
}
