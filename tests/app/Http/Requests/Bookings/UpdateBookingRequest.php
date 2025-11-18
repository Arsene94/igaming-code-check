<?php

namespace App\Http\Requests\Bookings;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $bookingId = $this->route('booking');

        return [
            'booking_number' => [
                'nullable',
                'string',
                'max:60',
                Rule::unique('dacars_bookings', 'booking_number')->ignore($bookingId),
            ],
            'customer_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'customer_email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'customer_phone' => ['sometimes', 'nullable', 'string', 'max:60'],
            'customer_age' => ['sometimes', 'nullable', 'integer', 'min:16', 'max:120'],
            'customer_id' => ['sometimes', 'nullable', 'integer', 'exists:dacars_customers,id'],
            'advance_payment' => ['sometimes', 'nullable'],

            'car_id' => ['sometimes', 'integer', 'exists:dacars_cars,id'],

            'rental_start_date' => ['sometimes', 'date'],
            'rental_end_date' => ['sometimes', 'date'],

            'price_per_day' => ['sometimes', 'numeric', 'min:0'],
            'total_services' => ['sometimes', 'numeric', 'min:0'],
            'service_ids' => ['sometimes', 'array'],
            'service_ids.*' => ['integer', 'exists:dacars_services,id'],
            'with_deposit' => ['sometimes', 'boolean'],
            'coupon_type' => ['sometimes', 'nullable', 'string', Rule::in([
                'per_day',
                'fixed_per_day',
                'days',
                'from_total',
                'percentage',
                'code',
            ])],
            'coupon_amount' => ['sometimes', 'numeric', 'min:0'],
            'coupon_code' => ['sometimes', 'nullable', 'string', 'max:120'],
            'offers_discount' => ['sometimes', 'numeric', 'min:0'],
            'tax_amount' => ['sometimes', 'numeric', 'min:0'],
            'total_before_wheel_prize' => ['sometimes', 'numeric', 'min:0'],
            'wheel_prize_discount' => ['sometimes', 'numeric', 'min:0'],
            'wheel_of_fortune_prize_id' => ['sometimes', 'nullable', 'integer', 'exists:dacars_wheel_of_fortune_prizes,id'],
            'wheel_prize' => ['sometimes', 'nullable', 'array'],
            'wheel_prize.prize_id' => ['sometimes', 'nullable', 'integer', 'exists:dacars_wheel_of_fortune_prizes,id'],
            'wheel_prize.wheel_of_fortune_id' => ['sometimes', 'nullable', 'integer', 'exists:dacars_wheel_of_fortunes,id'],
            'wheel_prize.discount_value' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'applied_offers' => ['sometimes', 'array'],
            'applied_offers.*.id' => ['required', 'integer', 'exists:dacars_offers,id'],

            'note' => ['sometimes', 'nullable', 'string'],
            'status' => ['sometimes', 'string', 'in:pending,reserved,completed,cancelled'],
        ];
    }
}
