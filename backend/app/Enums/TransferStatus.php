<?php

namespace App\Enums;

enum TransferStatus: string
{
    case NotCreated = 'not_created';
    case HoldPending = 'hold_pending';
    case Held = 'held';
    case ReleasePending = 'release_pending';
    case Released = 'released';
    case Failed = 'failed';
    case ReleaseFailed = 'release_failed';
    case ReversalPending = 'reversal_pending';
    case Reversed = 'reversed';
    case PartiallyReversed = 'partially_reversed';
}
