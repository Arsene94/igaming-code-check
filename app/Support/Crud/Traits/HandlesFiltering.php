<?php

namespace App\Support\Crud\Traits;

use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Builder;

trait HandlesFiltering
{
    /** Chei filtrabile: ['status','make_id','name_like'] */
    protected array $filterable = [];

    protected function applyFilters(Builder $q, Request $r): Builder
    {
        foreach ($this->filterable as $key) {
            if (str_ends_with($key, '_like')) {
                $column = substr($key, 0, -5);
                $value = $this->extractFilterValue($r, $column);

                if ($value === null || $value === '') {
                    $value = $this->extractFilterValue($r, $key);
                }

                if ($value !== null && $value !== '') {
                    $q->where($q->qualifyColumn($column), 'like', "%{$value}%");
                }

                continue;
            }

            $value = $this->extractFilterValue($r, $key);

            if ($value !== null) {
                $q->where($q->qualifyColumn($key), $value);
            }
        }

        if ($sort = $r->query('sort')) {
            foreach (explode(',', $sort) as $piece) {
                $dir = str_starts_with($piece, '-') ? 'desc' : 'asc';
                $col = ltrim($piece, '-');
                $q->orderBy($q->qualifyColumn($col), $dir);
            }
        } else {
            $q->latest('id');
        }

        return $q;
    }

    private function extractFilterValue(Request $request, string $key): mixed
    {
        $value = $request->query($key);

        if ($value !== null) {
            return $value;
        }

        $filters = $request->query('filters');

        if (is_array($filters) && array_key_exists($key, $filters)) {
            return $filters[$key];
        }

        return null;
    }
}
