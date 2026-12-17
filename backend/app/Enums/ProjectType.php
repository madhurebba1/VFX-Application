<?php

namespace App\Enums;

enum ProjectType: string
{
    case Feature = 'feature';
    case Commercial = 'commercial';
    case Episodic = 'episodic';
    case Game = 'game';
    case Short = 'short';
}
