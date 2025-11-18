<?php

namespace App\Http\Requests\Bookings;

use Illuminate\Foundation\Http\FormRequest;

class ExtendBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $extendedUntil = $this->input('extended_until');
        if (is_string($extendedUntil)) {
            $this->merge(['extended_until' => trim($extendedUntil)]);
        }

        if ($this->has('price_per_day') && $this->input('price_per_day') === '') {
            $this->merge(['price_per_day' => null]);
        }

        if ($this->filled('extended_until_date') && ! $this->filled('extended_until')) {
            $date = trim((string) $this->input('extended_until_date'));
            $time = $this->input('extended_until_time');
            $time = $time !== null ? trim((string) $time) : '';

            if ($time !== '') {
                $this->merge(['extended_until' => trim($date.' '.$time)]);
            } else {
                $this->merge(['extended_until' => $date]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'extended_until' => ['required', 'string'],
            'extended_until_date' => ['sometimes', 'date'],
            'extended_until_time' => ['sometimes', 'nullable', 'regex:/^\d{2}:\d{2}(?::\d{2})?$/'],
            'price_per_day' => ['nullable', 'numeric', 'gt:0'],
            'paid' => ['required', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'extended_until' => 'data de final',
            'extended_until_date' => 'data de final',
            'extended_until_time' => 'ora de final',
            'price_per_day' => 'preț pe zi',
            'paid' => 'achitat',
        ];
    }
}
