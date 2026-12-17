<?php

namespace App\Enums;

enum ProjectStatus: string
{
    case Draft = 'draft';
    case Open = 'open';
    case InReview = 'in_review';
    case Assigned = 'assigned';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function isPublic(): bool
    {
        return in_array($this, [
            self::Open,
            self::InReview,
            self::Assigned,
            self::Completed,
        ], true);
    }
}
