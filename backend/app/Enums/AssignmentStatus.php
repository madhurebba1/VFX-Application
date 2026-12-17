<?php

namespace App\Enums;

enum AssignmentStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Submitted = 'submitted';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
}
