<?php

namespace App\Models;

use App\Enums\MediaKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class MediaAsset extends Model
{
    protected $fillable = [
        'portfolio_id',
        'owner_user_id',
        'organization_id',
        'owner_type',
        'disk',
        'path',
        'original_filename',
        'storage_provider',
        'kind',
        'source_type',
        'category',
        'mime',
        'size',
        'external_id',
        'external_channel_id',
        'title',
        'description',
        'vfx_category',
        'review_status',
        'visibility',
        'upload_status',
        'is_primary',
        'display_order',
        'content_hash',
        'submitted_at',
        'approved_at',
        'published_at',
    ];

    protected $hidden = [
        'disk',
        'path',
        'content_hash',
    ];

    protected function casts(): array
    {
        return [
            'kind' => MediaKind::class,
            'is_primary' => 'boolean',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    public function portfolio(): BelongsTo
    {
        return $this->belongsTo(Portfolio::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function reviewLogs(): HasMany
    {
        return $this->hasMany(MediaReviewLog::class)->orderBy('decided_at');
    }

    public function publications(): HasMany
    {
        return $this->hasMany(MediaPublication::class)->orderByDesc('id');
    }

    public function consent(): HasOne
    {
        return $this->hasOne(MediaConsentRecord::class);
    }

    public function isVideoSubmission(): bool
    {
        return in_array($this->source_type, ['external_youtube', 'rebba_youtube'], true);
    }

    public function publicUrl(): ?string
    {
        if ($this->source_type !== 'image' || ! $this->isPubliclyVisible()) {
            return null;
        }

        $root = request()?->getSchemeAndHttpHost() ?: rtrim((string) config('app.url'), '/');

        return rtrim((string) $root, '/').'/api/v1/media/'.$this->id.'/access';
    }

    public function isPubliclyVisible(): bool
    {
        if ($this->visibility !== 'public') {
            return false;
        }

        if ($this->source_type === 'external_youtube') {
            return $this->review_status === 'approved';
        }

        if ($this->source_type === 'rebba_youtube') {
            return $this->review_status === 'published';
        }

        return $this->upload_status === 'stored' && $this->visibility === 'public';
    }
}
