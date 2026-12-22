<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

final class Money
{
    public const MINOR_FACTOR = 100;

    public const MAX_MINOR = 4294967295;

    public const MAX_MAJOR = 42949672;

    public static function majorToMinor(int|string $major): int
    {
        if (is_int($major)) {
            $amount = $major;
        } elseif (preg_match('/^[0-9]+$/', $major) === 1) {
            $amount = (int) $major;
        } else {
            throw self::invalidAmount('Enter a whole currency amount.');
        }

        if ($amount < 1 || $amount > self::MAX_MAJOR) {
            throw self::invalidAmount('The amount must be between 1 and '.self::MAX_MAJOR.'.');
        }

        return $amount * self::MINOR_FACTOR;
    }

    public static function minorToMajor(?int $minor): ?int
    {
        if ($minor === null) {
            return null;
        }

        if ($minor < 0 || $minor % self::MINOR_FACTOR !== 0) {
            throw self::invalidAmount('Stored amounts must be whole currency units.');
        }

        return intdiv($minor, self::MINOR_FACTOR);
    }

    public static function dollarsToMinor(int|float|string $dollars): int
    {
        if (is_float($dollars)) {
            throw self::invalidAmount('Enter a whole currency amount.');
        }

        return self::majorToMinor($dollars);
    }

    public static function minorToDollars(?int $minor): ?int
    {
        return self::minorToMajor($minor);
    }

    private static function invalidAmount(string $message): ValidationException
    {
        return ValidationException::withMessages([
            'amount' => [$message],
        ]);
    }
}
