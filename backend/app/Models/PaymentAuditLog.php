<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentAuditLog extends Model
{
    protected $fillable = [
        'actor_user_id',
        'subject_type',
        'subject_id',
        'action',
        'from_status',
        'to_status',
        'source',
    ];
}
