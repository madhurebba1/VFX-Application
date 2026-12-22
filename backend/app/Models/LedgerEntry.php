<?php

namespace App\Models;

use App\Exceptions\ConflictException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LedgerEntry extends Model
{
    protected $fillable = [
        'ledger_posting_id',
        'account',
        'side',
        'amount_paise',
        'currency',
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
            'amount_paise' => 'integer',
        ];
    }

    public function posting(): BelongsTo
    {
        return $this->belongsTo(LedgerPosting::class, 'ledger_posting_id');
    }
}
