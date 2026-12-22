<?php

namespace App\Enums;

enum TransferAttemptStatus: string
{
    case Created = 'created';
    case Submitted = 'submitted';
    case Confirmed = 'confirmed';
    case Failed = 'failed';
    case Unknown = 'unknown';
}
