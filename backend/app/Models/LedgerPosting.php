<?php

namespace App\Models;

use App\Exceptions\ConflictException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LedgerPosting extends Model
{
    protected $fillable = [
        'reference',
        'event_type',
        'payment_id',
        'reverses_posting_id',
        'currency',
        'label',
        'reason',
        'posted_at',
    ];

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new ConflictException('Posted ledger records cannot be changed.');
        });

        static::deleting(function (): void {
            throw new ConflictException('Posted ledger records cannot be deleted.');
        });
    }

    protected function casts(): array
    {
        return [
            'posted_at' => 'datetime',
        ];
    }

    public function entries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
