<?php

namespace App\Http\Requests\Bookings;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'booking_number' => ['nullable', 'string', 'max:60', 'unique:dacars_bookings,booking_number'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:60'],
            'flight_number' => ['nullable', 'string', 'max:60'],
            'advance_payment' => ['nullable'],

            'customer_age' => ['nullable', 'integer', 'min:16', 'max:120'],
            'customer_id' => ['nullable', 'integer', 'exists:dacars_customers,id'],

            'car_id' => ['required', 'integer', 'exists:dacars_cars,id'],
            'car_image' => ['nullable', 'string'],
            'car_name' => ['nullable', 'string', 'max:255'],

            'rental_start_date' => ['required', 'date'],
            'rental_start_time' => ['nullable', 'string'],
            'rental_end_date' => ['required', 'date', 'after:rental_start_date'],
            'rental_end_time' => ['nullable', 'string'],

            'price_per_day' => ['required', 'numeric', 'min:0'],
            'total_services' => ['nullable', 'numeric', 'min:0'],
            'service_ids' => ['nullable', 'array'],
            'service_ids.*' => ['integer', 'exists:dacars_services,id'],
            'with_deposit' => ['nullable', 'boolean'],
            'coupon_type' => ['nullable', 'string', Rule::in([
                'per_day',
                'fixed_per_day',
                'days',
                'from_total',
                'percentage',
                'code',
            ])],
            'coupon_amount' => ['nullable', 'min:0'],
            'coupon_code' => ['nullable', 'string', 'max:120'],
            'tax_amount' => ['nullable', 'numeric', 'min:0'],
            'total_before_wheel_prize' => ['nullable', 'numeric', 'min:0'],
            'wheel_prize_discount' => ['nullable', 'numeric', 'min:0'],
            'wheel_of_fortune_prize_id' => ['nullable', 'integer', 'exists:dacars_wheel_of_fortune_prizes,id'],
            'wheel_prize' => ['nullable', 'array'],
            'wheel_prize.prize_id' => ['nullable', 'integer', 'exists:dacars_wheel_of_fortune_prizes,id'],
            'wheel_prize.wheel_of_fortune_id' => ['nullable', 'integer', 'exists:dacars_wheel_of_fortunes,id'],
            'wheel_prize.discount_value' => ['nullable', 'numeric', 'min:0'],
            'total' => ['nullable', 'numeric', 'min:0'],
            'sub_total' => ['nullable', 'numeric', 'min:0'],

            'applied_offers' => ['nullable', 'array'],
            'applied_offers.*.id' => ['required', 'integer', 'exists:dacars_offers,id'],

            'note' => ['nullable', 'string'],
            'status' => ['nullable', 'string', 'in:pending,reserved,waiting_advance_payment,completed,cancelled'],
        ];
    }
}
