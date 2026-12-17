<?php

namespace App\Models;

use App\Enums\ProjectStatus;
use App\Enums\ProjectType;
use App\Models\Concerns\HasSlugRouteKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Project extends Model
{
    use HasSlugRouteKey, SoftDeletes;

    protected $fillable = [
        'owner_user_id',
        'organization_id',
        'category_id',
        'title',
        'slug',
        'summary',
        'overview',
        'requirements',
        'project_type',
        'status',
        'budget_min',
        'budget_max',
        'currency',
        'deadline',
        'shot_count',
        'timeline',
        'nda_required',
        'skills',
        'software',
        'deliverables',
        'experience_preference',
        'production_details',
        'published_at',
        'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'project_type' => ProjectType::class,
            'status' => ProjectStatus::class,
            'budget_min' => 'integer',
            'budget_max' => 'integer',
            'deadline' => 'date',
            'nda_required' => 'boolean',
            'skills' => 'array',
            'software' => 'array',
            'deliverables' => 'array',
            'published_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ProjectAttachment::class);
    }

    public function proposals(): HasMany
    {
        return $this->hasMany(Proposal::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }
}
