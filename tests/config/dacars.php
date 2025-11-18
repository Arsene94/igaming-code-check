<?php

return [
    'casco_percentage' => 20, // % CASCO default

    'translation_source_language' => env('DACARS_TRANSLATION_SOURCE_LANGUAGE', env('APP_LOCALE', 'ro')),

    'translation_languages' => array_values(array_filter(array_map(
        'trim',
        explode(',', env('DACARS_TRANSLATION_LANGUAGES', 'en,it,es,fr,de'))
    ))),

    'translation_queue' => env('DACARS_TRANSLATION_QUEUE', 'translations'),
];
