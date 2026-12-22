<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommissionRule extends Model
{
    protected $fillable = [
        'version',
        'currency',
        'basis',
        'rate_bps',
        'effective_from',
        'effective_to',
        'active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'rate_bps' => 'integer',
            'active' => 'boolean',
            'effective_from' => 'datetime',
            'effective_to' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isUsable(): bool
    {
        return $this->active
            && $this->currency === 'INR'
            && $this->rate_bps !== null
            && $this->rate_bps > 0
            && ($this->effective_from === null || $this->effective_from->lte(now()))
            && ($this->effective_to === null || $this->effective_to->gte(now()));
    }
}
