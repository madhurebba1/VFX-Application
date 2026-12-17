<?php

namespace App\Models;

use App\Enums\Availability;
use App\Enums\ProposalStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Proposal extends Model
{
    protected $fillable = [
        'project_id',
        'user_id',
        'status',
        'role_title',
        'letter',
        'rate',
        'estimated_cost',
        'estimated_days',
        'availability',
    ];

    protected function casts(): array
    {
        return [
            'status' => ProposalStatus::class,
            'availability' => Availability::class,
            'estimated_cost' => 'integer',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignment(): HasOne
    {
        return $this->hasOne(Assignment::class);
    }

    public function portfolios(): BelongsToMany
    {
        return $this->belongsToMany(Portfolio::class, 'proposal_portfolio')->withTimestamps();
    }
}
