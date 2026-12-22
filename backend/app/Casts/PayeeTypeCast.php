<?php

namespace App\Casts;

use App\Enums\PayeeType;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * @implements CastsAttributes<PayeeType|string|null, string|null>
 */
class PayeeTypeCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): PayeeType|string|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        return PayeeType::tryFrom((string) $value) ?? (string) $value;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value instanceof PayeeType) {
            return $value->value;
        }

        if ($value === null || $value === '') {
            return null;
        }

        return (string) $value;
    }
}
