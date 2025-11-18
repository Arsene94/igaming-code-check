<?php
namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class CarStoreRequest extends AdminAuthorizedRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('status')) {
            $status = $this->input('status');

            if (is_string($status)) {
                $normalized = strtolower(trim($status));
                $this->merge(['status' => $normalized === '' ? null : $normalized]);
            }
        }
    }

    public function rules(): array
    {
        $maxYear = (int) date('Y') + 1;

        return [
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'content' => 'nullable|string',
            'images' => 'nullable',
            'image_uploads' => 'nullable|array',
            'image_uploads.*.name' => 'required_with:image_uploads|string|max:255',
            'image_uploads.*.type' => 'nullable|string|max:191',
            'image_uploads.*.size' => 'nullable|integer|min:0',
            'image_uploads.*.data' => 'required_with:image_uploads|string',
            'license_plate' => 'nullable|string|max:15',
            'make_id' => 'nullable|integer|exists:dacars_car_makes,id',
            'status' => ['nullable', 'string'],
            'year' => "nullable|integer|min:1900|max:$maxYear",
            'mileage' => 'nullable|integer|min:0',
            'vehicle_type_id' => 'nullable|integer|exists:dacars_car_types,id',
            'transmission_id' => 'nullable|integer|exists:dacars_car_transmissions,id',
            'fuel_type_id' => 'nullable|integer|exists:dacars_car_fuels,id',
            'number_of_seats' => 'nullable|integer|min:1|max:20',
            'number_of_doors' => 'nullable|integer|min:1|max:10',
            'vin' => 'nullable|string|max:191',
            'rental_rate' => 'nullable|numeric|min:0',
            'acquisition_cost' => 'nullable|numeric|min:0',
            'deposit' => 'nullable|numeric|min:0',
            'weight' => 'nullable|numeric|min:0',
            'weight_front' => 'nullable|numeric|min:0',
            'is_partner' => 'boolean',
            'partner_id' => 'nullable|integer|exists:users,id',
            'partner_percentage' => 'nullable|integer|min:0|max:100',
            'itp_expires_at' => 'nullable|date',
            'rovinieta_expires_at' => 'nullable|date',
            'insurance_expires_at' => 'nullable|date',
            'category_id' => 'nullable|integer|exists:dacars_car_categories,id',
            'category_ids' => 'nullable|array',
            'category_ids.*' => 'integer|distinct|exists:dacars_car_categories,id',
        ];
    }

    public function messages(): array
    {
        return [
            'status.in' => 'Status-ul trebuie să fie unul dintre: available, pending, unavailable.',
        ];
    }
}
