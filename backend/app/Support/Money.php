<?php

namespace App\Support;

final class Money
{
    public static function dollarsToMinor(int|float|string $dollars): int
    {
        return (int) round(((float) $dollars) * 100);
    }

    public static function minorToDollars(?int $minor): ?float
    {
        if ($minor === null) {
            return null;
        }

        return round($minor / 100, 2);
    }
}
