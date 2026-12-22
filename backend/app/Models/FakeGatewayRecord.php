<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FakeGatewayRecord extends Model
{
    protected $fillable = [
        'kind',
        'reference',
        'status',
        'amount_paise',
        'currency',
        'payload',
        'label',
        'available_at',
    ];

    protected function casts(): array
    {
        return [
            'amount_paise' => 'integer',
            'payload' => 'array',
            'available_at' => 'datetime',
        ];
    }
}
