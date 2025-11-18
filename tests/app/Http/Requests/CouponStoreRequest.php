<?php
namespace App\Http\Requests;

class CouponStoreRequest extends AdminAuthorizedRequest
{
    public function rules(): array
    {
        return [
            'code' => 'required|string|max:20|unique:dacars_coupons,code',
            'type' => 'required|string|in:percent,percentage,percent_off,fixed',
            'value' => 'required|numeric|min:0',
            'is_unlimited_expires' => 'nullable|boolean',
            'expires_at' => 'nullable|date',
            'is_unlimited' => 'nullable|boolean',
            'limit' => 'nullable|integer|min:0',
            'used' => 'nullable|integer|min:0',
            'limited_to_email' => 'nullable|email|max:255',
            'is_date_valid' => 'nullable|boolean',
            'valid_start_date' => 'nullable|date',
            'valid_end_date' => 'nullable|date|after_or_equal:valid_start_date',
        ];
    }
}
