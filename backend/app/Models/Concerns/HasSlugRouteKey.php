<?php

namespace App\Models\Concerns;

trait HasSlugRouteKey
{
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function resolveRouteBinding($value, $field = null)
    {
        $query = $this->newQuery();

        if ($field !== null) {
            return $query->where($field, $value)->firstOrFail();
        }

        if (ctype_digit((string) $value)) {
            return $query->where(function ($builder) use ($value) {
                $builder->where($this->getKeyName(), $value)
                    ->orWhere($this->getRouteKeyName(), $value);
            })->firstOrFail();
        }

        return $query->where($this->getRouteKeyName(), $value)->firstOrFail();
    }
}
