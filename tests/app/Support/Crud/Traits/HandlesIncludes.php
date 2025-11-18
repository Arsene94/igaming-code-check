<?php

namespace App\Support\Crud\Traits;

use Illuminate\Http\Request;

trait HandlesIncludes
{
    /** Relații permise pentru ?include= */
    protected array $allowedIncludes = [];

    protected function parseIncludes(Request $r): array
    {
        $inc = trim((string) $r->query('include'));
        if ($inc === '') return [];

        $wanted = array_filter(array_map('trim', explode(',', $inc)));
        return array_values(array_intersect($wanted, $this->allowedIncludes));
    }
}
