<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\API\FaqCategoryController as BaseFaqCategoryController;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class FaqCategoryController extends BaseFaqCategoryController
{
    public function index(Request $request, ?string $lang = null)
    {
        $request->query->set('audience', 'admin');

        return parent::index($request, $lang);
    }

    protected function applyFilters(Builder $query, Request $request): Builder
    {
        $request->query->set('audience', 'admin');

        return parent::applyFilters($query, $request);
    }
}
