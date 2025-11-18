<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\API\FaqController as BaseFaqController;
use Illuminate\Http\Request;

class FaqController extends BaseFaqController
{
    public function index(Request $request, ?string $lang = null)
    {
        $request->query->set('audience', 'admin');

        return parent::index($request, $lang);
    }
}
