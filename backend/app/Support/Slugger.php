<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

final class Slugger
{
    public static function unique(string $modelClass, string $value, ?int $ignoreId = null): string
    {
        /** @var Model $model */
        $model = new $modelClass;
        $base = Str::slug($value);
        $base = $base !== '' ? $base : 'item';
        $slug = $base;
        $suffix = 2;

        while (self::exists($model, $slug, $ignoreId)) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }

    private static function exists(Model $model, string $slug, ?int $ignoreId): bool
    {
        $query = $model->newQuery();

        if (method_exists($model, 'bootSoftDeletes')) {
            $query->withTrashed();
        }

        return $query
            ->where('slug', $slug)
            ->when($ignoreId, fn ($builder) => $builder->where($model->getKeyName(), '!=', $ignoreId))
            ->exists();
    }
}
