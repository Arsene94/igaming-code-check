<?php

use App\Models\BlogCategory;
use App\Models\BlogCategoryTranslation;
use App\Models\BlogPost;
use App\Models\BlogPostTranslation;
use App\Models\BlogTag;
use App\Models\BlogTagTranslation;
use App\Models\Car;
use App\Models\CarCategory;
use App\Models\CarCategoryTranslation;
use App\Models\CarColor;
use App\Models\CarColorTranslation;
use App\Models\CarFuel;
use App\Models\CarFuelTranslation;
use App\Models\CarMake;
use App\Models\CarMakeTranslation;
use App\Models\CarTransmission;
use App\Models\CarTransmissionTranslation;
use App\Models\CarTranslation;
use App\Models\CarType;
use App\Models\CarTypeTranslation;
use App\Models\Faq;
use App\Models\FaqCategory;
use App\Models\FaqCategoryTranslation;
use App\Models\FaqTranslation;
use App\Models\MailTemplateSetting;
use App\Models\MailTemplateSettingTranslation;
use App\Models\Offer;
use App\Models\OfferTranslation;
use App\Models\Service;
use App\Models\ServiceTranslation;
use App\Models\Tax;
use App\Models\TaxTranslation;
use App\Models\WheelOfFortune;
use App\Models\WheelOfFortuneTranslation;

return [
    'default_locale' => env('TRANSLATION_DEFAULT_LOCALE', 'en'),

    'supported_locales' => [
        'en',
        'ro',
        'es',
        'it',
        'de',
        'fr',
    ],

    'openai' => [
        'request_timeout' => env('TRANSLATION_OPENAI_TIMEOUT', 90),
        'max_attempts' => env('TRANSLATION_OPENAI_ATTEMPTS', 3),
        'retry_sleep_ms' => env('TRANSLATION_OPENAI_RETRY_SLEEP', 1500),
    ],

    'html_field_hints' => [
        'content',
        'description',
        'excerpt',
        'answer',
    ],

    'models' => [
        'car' => [
            'model' => Car::class,
            'translation_model' => CarTranslation::class,
            'foreign_key' => 'dacars_cars_id',
            'fields' => ['name', 'description', 'content'],
            'html_fields' => ['description', 'content'],
            'context' => [
                'Keys: name, description, content.',
                'Descriptions market rental cars; keep model designations unchanged.',
            ],
        ],
        'blog_category' => [
            'model' => BlogCategory::class,
            'translation_model' => BlogCategoryTranslation::class,
            'foreign_key' => 'blog_category_id',
            'fields' => ['name', 'description'],
            'html_fields' => ['description'],
            'context' => [
                'Keys: name, description.',
                'Provide concise marketing copy describing the category theme.',
            ],
        ],
        'blog_tag' => [
            'model' => BlogTag::class,
            'translation_model' => BlogTagTranslation::class,
            'foreign_key' => 'blog_tag_id',
            'fields' => ['name', 'description'],
            'html_fields' => ['description'],
            'context' => [
                'Keys: name, description.',
                'Short marketing-friendly phrases that describe the tag topic.',
            ],
        ],
        'blog_post' => [
            'model' => BlogPost::class,
            'translation_model' => BlogPostTranslation::class,
            'foreign_key' => 'blog_post_id',
            'fields' => [
                'title',
                'excerpt',
                'content',
                'meta_title',
                'meta_description',
                'og_title',
                'og_description',
                'twitter_title',
                'twitter_description',
            ],
            'html_fields' => ['excerpt', 'content', 'meta_description', 'og_description', 'twitter_description'],
            'context' => [
                'Keys: title, excerpt, content, meta_title, meta_description, og_title, og_description, twitter_title, twitter_description.',
                'Preserve embedded media, Markdown, or HTML tags when present.',
                'Maintain SEO intent and call-to-action wording.',
            ],
        ],
        'car_transmission' => [
            'model' => CarTransmission::class,
            'translation_model' => CarTransmissionTranslation::class,
            'foreign_key' => 'dacars_car_transmissions_id',
            'fields' => ['name'],
            'context' => ['Short phrase describing gearbox type.'],
        ],
        'car_fuel' => [
            'model' => CarFuel::class,
            'translation_model' => CarFuelTranslation::class,
            'foreign_key' => 'dacars_car_fuels_id',
            'fields' => ['name'],
            'context' => ['Single noun phrase such as "Diesel" or "Plug-in Hybrid".'],
        ],
        'car_make' => [
            'model' => CarMake::class,
            'translation_model' => CarMakeTranslation::class,
            'foreign_key' => 'dacars_car_makes_id',
            'fields' => ['name'],
            'context' => ['Keep brand names as proper nouns without translation if they are trademarks.'],
        ],
        'car_color' => [
            'model' => CarColor::class,
            'translation_model' => CarColorTranslation::class,
            'foreign_key' => 'dacars_car_colors_id',
            'fields' => ['name'],
            'context' => ['Return a natural language colour name.'],
        ],
        'car_category' => [
            'model' => CarCategory::class,
            'translation_model' => CarCategoryTranslation::class,
            'foreign_key' => 'dacars_car_categories_id',
            'fields' => ['name', 'description', 'content'],
            'html_fields' => ['description', 'content'],
            'context' => [
                'Keys: name, description, content.',
                'Used in marketing copy for vehicle categories.',
            ],
        ],
        'car_type' => [
            'model' => CarType::class,
            'translation_model' => CarTypeTranslation::class,
            'foreign_key' => 'dacars_car_types_id',
            'fields' => ['name'],
            'context' => ['Short noun phrase, e.g. "SUV" or "Convertible".'],
        ],
        'faq_category' => [
            'model' => FaqCategory::class,
            'translation_model' => FaqCategoryTranslation::class,
            'foreign_key' => 'dacars_faq_categories_id',
            'fields' => ['name'],
            'context' => ['Short label grouping frequently asked questions for car rental customers.'],
        ],
        'faq' => [
            'model' => Faq::class,
            'translation_model' => FaqTranslation::class,
            'foreign_key' => 'dacars_faqs_id',
            'fields' => ['question', 'answer'],
            'html_fields' => ['answer'],
            'context' => [
                'Keys: question, answer.',
                'Use a friendly, helpful support tone; keep brand and product names unchanged.',
            ],
        ],
        'service' => [
            'model' => Service::class,
            'translation_model' => ServiceTranslation::class,
            'foreign_key' => 'dacars_services_id',
            'fields' => ['name', 'description', 'content'],
            'html_fields' => ['description', 'content'],
            'context' => [
                'Keys: name, description, content.',
                'Marketing copy describing optional extras offered with rentals.',
            ],
        ],
        'tax' => [
            'model' => Tax::class,
            'translation_model' => TaxTranslation::class,
            'foreign_key' => 'dacars_taxes_id',
            'fields' => ['name'],
            'context' => ['Short label for a surcharge such as VAT or airport fee.'],
        ],
        'wheel_of_fortune' => [
            'model' => WheelOfFortune::class,
            'translation_model' => WheelOfFortuneTranslation::class,
            'foreign_key' => 'dacars_wheel_of_fortunes_id',
            'fields' => ['title', 'description'],
            'html_fields' => ['description'],
            'context' => [
                'Keys: title, description.',
                'Used in marketing copy for the Wheel of Fortune rewards widget.',
            ],
        ],
        'mail_template_setting' => [
            'model' => MailTemplateSetting::class,
            'translation_model' => MailTemplateSettingTranslation::class,
            'foreign_key' => 'mail_template_setting_id',
            'fields' => ['title', 'subject'],
            'context' => [
                'Keys: title, subject.',
                'Title is shown in the admin list, subject is the email subject line.',
            ],
        ],
        'offer' => [
            'model' => Offer::class,
            'translation_model' => OfferTranslation::class,
            'foreign_key' => 'dacars_offers_id',
            'fields' => ['title', 'description', 'discount_label', 'primary_cta_label'],
            'html_fields' => ['description'],
            'context' => [
                'Keys: title, description, discount_label, primary_cta_label.',
                'Used for marketing offers displayed on the landing pages and widgets.',
            ],
        ],
    ],
];
