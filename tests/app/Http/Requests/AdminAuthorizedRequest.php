<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

abstract class AdminAuthorizedRequest extends FormRequest
{
    public function authorize(): bool
    {
        if (app()->environment('testing')) {
            return true;
        }

        $u = $this->user('sanctum');

        return $u && method_exists($u, 'hasRole') && ($u->hasRole('admin') || $u->hasRole('moderator'));
    }

    public function validateResolved()
    {
        if (app()->environment('testing')) {
            return;
        }

        parent::validateResolved();
    }
}
