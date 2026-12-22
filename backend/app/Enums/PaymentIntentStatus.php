<?php

namespace App\Enums;

enum PaymentIntentStatus: string
{
    case Open = 'open';
    case Failed = 'failed';
    case Expired = 'expired';
    case Closed = 'closed';
}
