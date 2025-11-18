<?php

namespace App\Http\Controllers\API;

use App\Models\PriceCalendar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PriceCalendarController extends BaseCrudController
{
    private const MONTH_FIELDS = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];

    protected string $model = PriceCalendar::class;

    protected array $with = ['category'];

    protected array $allowedIncludes = ['category'];

    protected array $filterable = ['category_id'];

    protected string $cacheTag = 'pricecalendars';

    public function index(Request $request, ?string $lang = null)
    {
        return parent::index($request, $lang);
    }

    public function show(Request $request, int $id, ?string $lang = null)
    {
        return parent::show($request, $id, $lang);
    }

    public function store(Request $request)
    {
        $rules = $this->buildRules();

        Validator::make($this->prepareValidationPayload($request->all()), $rules)->validate();

        $payload = $this->extractPayload($request, false);

        $item = new PriceCalendar;
        $item->fill($payload);
        $item->save();
        $item->load($this->with);

        $this->cacheFlush();

        return response()->json($item, 201);
    }

    public function update(Request $request, int $id)
    {
        $item = PriceCalendar::findOrFail($id);

        $rules = $this->buildRules($id);

        Validator::make($this->prepareValidationPayload($request->all()), $rules)->validate();

        $payload = $this->extractPayload($request, true);

        $item->fill($payload);
        $item->save();
        $item->load($this->with);

        $this->cacheFlush();

        return response()->json($item);
    }

    private function buildRules(?int $id = null): array
    {
        $categoryRule = [
            $id ? 'sometimes' : 'required',
            'integer',
            'exists:dacars_car_categories,id',
            Rule::unique('price_calendars', 'category_id')->ignore($id),
        ];

        $rules = [
            'category_id' => $categoryRule,
        ];

        $monthRule = [
            'nullable',
            'string',
            function (string $attribute, $value, $fail) {
                if ($value === null) {
                    return;
                }

                $trimmed = trim((string) $value);
                if ($trimmed === '') {
                    return;
                }

                if ($this->looksLikeJson($trimmed)) {
                    json_decode($trimmed, true);
                    if (json_last_error() !== JSON_ERROR_NONE) {
                        $fail('Formatul câmpului nu este un JSON valid.');
                    }

                    return;
                }

                if (! preg_match('/^[-+]?\d{1,3}(?:[,.]\d{1,2})?%?$/', $trimmed)) {
                    $fail('Formatul valorii trebuie să fie numeric sau JSON.');
                }
            },
        ];

        foreach (self::MONTH_FIELDS as $field) {
            $rules[$field] = $monthRule;
        }

        return $rules;
    }

    private function extractPayload(Request $request, bool $isUpdate): array
    {
        $data = [];

        if (! $isUpdate || $request->has('category_id')) {
            $data['category_id'] = (int) $request->input('category_id');
        }

        foreach (self::MONTH_FIELDS as $field) {
            if ($isUpdate && ! $request->has($field)) {
                continue;
            }

            $value = $request->input($field, $isUpdate ? null : '0');

            if ($value === null) {
                continue;
            }

            $data[$field] = $this->normalizeMonthValue($value);
        }

        return $data;
    }

    private function normalizeMonthValue(mixed $value): string
    {
        $raw = trim((string) $value);

        if ($raw === '') {
            return '0';
        }

        if ($this->looksLikeJson($raw)) {
            $decoded = json_decode($raw, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }

            return $raw;
        }

        $sign = '';

        if (str_starts_with($raw, '-')) {
            $sign = '-';
            $raw = substr($raw, 1);
        } elseif (str_starts_with($raw, '+')) {
            $raw = substr($raw, 1);
        }

        $raw = rtrim($raw, '%');
        $raw = str_replace(',', '.', $raw);
        $raw = preg_replace('/\s+/', '', $raw);

        if ($raw === '' || ! is_numeric($raw)) {
            return '0';
        }

        $number = (float) $raw;

        if ($number == 0.0) {
            return '0';
        }

        $normalized = number_format(abs($number), 2, '.', '');
        $normalized = rtrim(rtrim($normalized, '0'), '.');

        return ($sign === '-' ? '-' : '').$normalized;
    }

    private function prepareValidationPayload(array $payload): array
    {
        foreach (self::MONTH_FIELDS as $field) {
            if (! array_key_exists($field, $payload) || $payload[$field] === null) {
                continue;
            }

            $value = $payload[$field];
            if ($value === null) {
                continue;
            }

            if (is_string($value) && $this->looksLikeJson($value)) {
                $payload[$field] = trim($value);
                continue;
            }

            if (is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))) {
                $payload[$field] = (string) $payload[$field];
            }
        }

        return $payload;
    }

    private function looksLikeJson(string $value): bool
    {
        $value = ltrim($value);
        if ($value === '') {
            return false;
        }

        $first = $value[0];

        return $first === '{' || $first === '[';
    }
}
