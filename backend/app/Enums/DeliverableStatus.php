<?php

namespace App\Enums;

enum DeliverableStatus: string
{
    case Expected = 'expected';
    case Submitted = 'submitted';
    case Accepted = 'accepted';
    case RevisionRequested = 'revision_requested';
    case Rejected = 'rejected';
}
