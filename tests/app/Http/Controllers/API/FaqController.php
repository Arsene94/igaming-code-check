<?php

namespace App\Http\Controllers\API;

use App\Http\Resources\FaqResource;
use App\Models\Faq;
use App\Models\FaqTranslation;

class FaqController extends BaseCrudController
{
    protected string $model = Faq::class;

    protected array $with = ['translations', 'category.translations'];

    protected array $filterable = ['status', 'category_id', 'question_like'];

    protected ?string $resource = FaqResource::class;

    protected array $allowedIncludes = ['category', 'category.translations'];

    protected string $cacheTag = 'faqs';

    protected array $rulesStore = [
        'question' => 'required|string',
        'answer' => 'required|string',
        'category_id' => 'required|integer|exists:dacars_faq_categories,id',
        'status' => 'nullable|string|in:published,pending,unavailable',
    ];

    protected array $rulesUpdate = [
        'question' => 'sometimes|required|string',
        'answer' => 'sometimes|required|string',
        'category_id' => 'sometimes|required|integer|exists:dacars_faq_categories,id',
        'status' => 'sometimes|nullable|string|in:published,pending,unavailable',
    ];

    protected ?string $translationModel = FaqTranslation::class;

    protected array $translationFillable = ['question', 'answer'];

    protected string $translationForeignKey = 'dacars_faqs_id';
}
