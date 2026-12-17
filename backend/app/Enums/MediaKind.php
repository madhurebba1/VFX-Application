<?php

namespace App\Enums;

enum MediaKind: string
{
    case Image = 'image';
    case Still = 'still';
    case Video = 'video';
}
