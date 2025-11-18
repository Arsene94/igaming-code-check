<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class SlugGenerator
{
    public static function generate(Model $model, string $value, string $field = 'slug'): string
    {
        $slug = Str::slug($value);

        if ($slug === '') {
            $slug = Str::random(8);
        }

        $original = $slug;
        $index = 2;

        while (self::exists($model, $slug, $field)) {
            $slug = $original.'-'.$index;
            $index++;
        }

        return $slug;
    }

    protected static function exists(Model $model, string $slug, string $field): bool
    {
        $query = $model->newQuery()->where($field, $slug);

        if ($model->getKey()) {
            $query->where($model->getKeyName(), '!=', $model->getKey());
        }

        return $query->exists();
    }
}
