<?php
namespace App\Http\Requests;

class CarUpdateRequest extends CarStoreRequest
{
    public function rules(): array
    {
        $r = parent::rules();
        $r['name'] = 'sometimes|string|max:255';
        return $r;
    }
}
