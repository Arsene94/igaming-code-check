<?php

return [
    'site' => [
        'title' => env('MAIL_SITE_TITLE', env('APP_NAME', 'DaCars')),
        'url' => env('MAIL_SITE_URL', env('APP_URL', 'https://dacars.ro')),
        'logo_path' => env('MAIL_SITE_LOGO', 'images/logo-308x154.webp'),
        'logo_max_height' => (int) env('MAIL_SITE_LOGO_HEIGHT', 62),
        'description' => env('MAIL_SITE_DESCRIPTION', 'Mașini oneste pentru români onești. Predare în aeroport în sub 5 minute, fără taxe ascunse.'),
        'email' => env('MAIL_SITE_EMAIL', 'contact@dacars.ro'),
        'phone' => env('MAIL_SITE_PHONE', '+40 723 817 551'),
        'phone_link' => env('MAIL_SITE_PHONE_LINK', '+40723817551'),
        'support_phone' => env('MAIL_SUPPORT_PHONE', '+40 723 817 551'),
        'support_phone_link' => env('MAIL_SUPPORT_PHONE_LINK', '+40722123456'),
        'address' => env('MAIL_SITE_ADDRESS', 'Aeroportul Henri Coandă, Otopeni'),
        'availability' => env('MAIL_SITE_AVAILABILITY', 'Disponibil 24/7'),
        'menu_items' => [
            ['label' => 'Acasă', 'url' => '/'],
            ['label' => 'Flota auto', 'url' => '/cars'],
            ['label' => 'Oferte speciale', 'url' => '/offers'],
            ['label' => 'Rezervă acum', 'url' => '/checkout'],
        ],
        'footer_links' => [
            ['label' => 'Termeni și condiții', 'url' => '#'],
            ['label' => 'Politica de confidențialitate', 'url' => '#'],
        ],
        'social_links' => [
            ['label' => 'Facebook', 'url' => 'https://www.facebook.com/DaCars'],
            ['label' => 'Instagram', 'url' => 'https://www.instagram.com/DaCars'],
            ['label' => 'TikTok', 'url' => 'https://www.tiktok.com/@DaCars'],
        ],
    ],
    'colors' => [
        'berkeley' => '#1A3661',
        'jade' => '#206442',
        'jadeLight' => '#38B275',
        'eefie' => '#191919',
    ],
    'attachments' => [
        'disk' => env('MAIL_TEMPLATE_ATTACHMENTS_DISK', 'public'),
        'directory' => env('MAIL_TEMPLATE_ATTACHMENTS_DIRECTORY', 'mail-template-attachments'),
        'max_size_kb' => (int) env('MAIL_TEMPLATE_ATTACHMENT_MAX_KB', 8192),
    ],
];
