<?php

namespace App\Models;

use App\Enums\AssignmentStatus;
use App\Enums\PayeeType;
use App\Exceptions\ConflictException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Assignment extends Model
{
    /**
     * Commercial columns are copied once, at acceptance.
     * Version 1 is the accepted agreement. A later amendment must insert a new
     * snapshot version instead of changing this row. Payment code should read
     * these columns, not the live project budget or proposal.
     *
     * @var list<string>
     */
    public const COMMERCIAL_ATTRIBUTES = [
        'project_id',
        'proposal_id',
        'payer_user_id',
        'organization_id',
        'assignee_user_id',
        'payee_organization_id',
        'payee_type',
        'agreed_budget',
        'currency',
        'commercial_terms',
        'snapshot_version',
        'accepted_at',
    ];

    protected $fillable = [
        'project_id',
        'proposal_id',
        'payer_user_id',
        'assignee_user_id',
        'organization_id',
        'payee_organization_id',
        'payee_type',
        'status',
        'agreed_budget',
        'currency',
        'commercial_terms',
        'snapshot_version',
        'deadline',
        'started_at',
        'accepted_at',
        'completed_at',
    ];

    protected static function booted(): void
    {
        static::updating(function (Assignment $assignment): void {
            if ($assignment->isDirty(self::COMMERCIAL_ATTRIBUTES)) {
                throw new ConflictException('Accepted commercial terms cannot be changed.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'status' => AssignmentStatus::class,
            'payee_type' => PayeeType::class,
            'agreed_budget' => 'integer',
            'snapshot_version' => 'integer',
            'commercial_terms' => 'array',
            'deadline' => 'date',
            'started_at' => 'datetime',
            'accepted_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_user_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function payeeOrganization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'payee_organization_id');
    }

    public function deliverables(): HasMany
    {
        return $this->hasMany(Deliverable::class);
    }
}
