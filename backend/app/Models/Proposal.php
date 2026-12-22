<?php

namespace App\Models;

use App\Casts\PayeeTypeCast;
use App\Enums\Availability;
use App\Enums\ProposalStatus;
use App\Exceptions\ConflictException;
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
        'currency',
        'estimated_days',
        'availability',
        'payee_type',
        'payee_organization_id',
    ];

    protected static function booted(): void
    {
        static::updating(function (Proposal $proposal): void {
            $original = $proposal->getOriginal('status');
            $wasAccepted = $original === ProposalStatus::Accepted->value
                || $original === ProposalStatus::Accepted;

            if (! $wasAccepted) {
                return;
            }

            $locked = [
                'role_title',
                'letter',
                'rate',
                'estimated_cost',
                'currency',
                'estimated_days',
                'availability',
                'payee_type',
                'payee_organization_id',
            ];

            if ($proposal->isDirty($locked)) {
                throw new ConflictException('Accepted proposal terms cannot be changed. A future amendment must be stored as a new version.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'status' => ProposalStatus::class,
            'availability' => Availability::class,
            'payee_type' => PayeeTypeCast::class,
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
