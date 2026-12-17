<?php

namespace App\Enums;

enum ProposalStatus: string
{
    case Submitted = 'submitted';
    case Shortlisted = 'shortlisted';
    case Withdrawn = 'withdrawn';
    case Declined = 'declined';
    case Accepted = 'accepted';

    public function isActive(): bool
    {
        return in_array($this, [self::Submitted, self::Shortlisted, self::Accepted], true);
    }
}
