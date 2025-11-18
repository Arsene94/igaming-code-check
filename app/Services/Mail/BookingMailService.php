<?php

namespace App\Services\Mail;

use App\Models\Booking;
use App\Models\Car;
use App\Models\CarFuel;
use App\Models\CarTransmission;
use App\Models\Service;
use App\Services\Pricing\CarPriceService;
use App\Support\Mail\MailTemplateRenderer;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

use function days_inclusive;
use function round_money;

class BookingMailService
{
    private ?array $cachedSiteConfig = null;

    private ?array $cachedColors = null;

    public function __construct(
        protected MailTemplateRenderer $renderer,
        protected MailTemplateSettings $settings,
        protected MailTemplateMetadata $templateMetadata,
    ) {}

    public function sendReservationRequest(Booking $booking): void
    {
        $number = $this->bookingNumber($booking);
        $subject = '['.$this->siteTitle().'] Cerere de rezervare '.$number;
        $this->dispatchMail($booking, 'booking/request', $subject);
    }

    public function sendReservedConfirmation(Booking $booking): void
    {
        $number = $this->bookingNumber($booking);
        $subject = '['.$this->siteTitle().'] Rezervarea ta este confirmată '.$number;
        $this->dispatchMail($booking, 'booking/status_reserved', $subject, [
            'links' => [
                'calendar' => $this->calendarLink($booking),
            ],
        ]);
    }

    public function sendWaitingAdvancePayment(Booking $booking, ?string $paymentLink = null): void
    {
        $number = $this->bookingNumber($booking);
        $subject = '['.$this->siteTitle().'] Acțiune necesară pentru '.$number;

        $advanceInstruction = $booking->advance_payment > 0
            ? 'Avansul necesar este de '.$this->formatMoney((float) $booking->advance_payment, $booking->currency_id ?: 'EUR').'. Plata securizată în câteva secunde.'
            : 'Finalizează plata avansului pentru a garanta rezervarea.';

        $this->dispatchMail($booking, 'booking/status_waiting_advance', $subject, [
            'payment' => [
                'link' => $paymentLink,
                'advance_instruction' => $advanceInstruction,
            ],
        ]);
    }

    public function previewContextForTemplate(string $template, ?Booking $booking = null): array
    {
        $booking = $booking ?: $this->sampleBookingForPreview();

        $context = $this->baseContext($booking);

        try {
            return $this->renderer->extractContext($template, $context);
        } catch (\Throwable $exception) {
            return $context;
        }
    }

    public function variableKeysForTemplate(string $template, ?array $context = null, ?Booking $booking = null): array
    {
        $context = $context ?? $this->previewContextForTemplate($template, $booking);

        $keys = $this->flattenVariableKeys($context);
        sort($keys, SORT_NATURAL | SORT_FLAG_CASE);

        return $keys;
    }

    public function variableCatalogForTemplate(string $template, ?array $context = null, ?Booking $booking = null): array
    {
        $context = $context ?? $this->previewContextForTemplate($template, $booking);

        $keys = $this->flattenVariableKeys($context);
        sort($keys, SORT_NATURAL | SORT_FLAG_CASE);

        return array_map(function (string $key) {
            return [
                'key' => $key,
                'description' => $this->describeVariable($key),
            ];
        }, $keys);
    }

    protected function dispatchMail(Booking $booking, string $template, string $subject, array $overrideContext = []): void
    {
        $recipient = $booking->customer_email;
        if (! $this->isValidEmail($recipient)) {
            return;
        }

        $locale = $this->localeForBooking($booking);
        $previousLocale = app()->getLocale();

        if ($locale && $locale !== $previousLocale) {
            app()->setLocale($locale);
        }

        try {
            $context = $this->baseContext($booking, $locale);
            if ($overrideContext) {
                $context = array_replace_recursive($context, $overrideContext);
            }
            $context = $this->ensureFlatVariables($context, $booking);

            $metadata = $this->templateMetadata->metadataForMail($template, $booking->with_deposit);
            $finalSubject = $metadata['subject'] ?: $subject;
            $attachments = $metadata['attachments'] ?? [];

            $html = $this->renderer->render($template, $context, $locale);

            Mail::html($html, function (Message $message) use ($booking, $recipient, $finalSubject, $attachments) {
                $name = $booking->customer_name ?: null;
                $message->to($recipient, $name)->subject($finalSubject);
                $this->attachFiles($message, $attachments);
            });
        } catch (Throwable $e) {
            Log::warning('Booking mail could not be sent', [
                'booking_id' => $booking->id,
                'template' => $template,
                'error' => $e->getMessage(),
            ]);
        } finally {
            if ($locale && $locale !== $previousLocale) {
                app()->setLocale($previousLocale);
            }
        }
    }

    protected function attachFiles(Message $message, array $attachments): void
    {
        foreach ($attachments as $attachment) {
            $diskName = $attachment['disk'] ?? null;
            $path = $attachment['path'] ?? null;

            if (! $diskName || ! $path) {
                continue;
            }

            $storage = Storage::disk($diskName);
            $name = $attachment['name'] ?? basename($path);
            $mime = $attachment['mime_type'] ?? null;

            $options = [];
            if ($name) {
                $options['as'] = $name;
            }
            if ($mime) {
                $options['mime'] = $mime;
            }

            try {
                $fullPath = $storage->path($path);
                $message->attach($fullPath, $options);

                continue;
            } catch (\Throwable $e) {
                // Ignore and try attachData fallback.
            }

            try {
                $data = $storage->get($path);
                $attachOptions = [];
                if ($mime) {
                    $attachOptions['mime'] = $mime;
                }
                $message->attachData($data, $name ?: basename($path), $attachOptions);
            } catch (\Throwable $e) {
                // Skip attachments that cannot be loaded.
                continue;
            }
        }
    }

    protected function localeForBooking(Booking $booking): ?string
    {
        $candidates = [
            $booking->getAttribute('customer_locale'),
            $booking->getAttribute('locale'),
            data_get($booking, 'customer.locale'),
            data_get($booking, 'customer.preferred_locale'),
            data_get($booking, 'customer.lang_code'),
        ];

        foreach ($candidates as $value) {
            if (is_string($value)) {
                $value = strtolower(trim($value));
                if ($value !== '') {
                    return $value;
                }
            }
        }

        $fallback = app()->getLocale();

        return is_string($fallback) && $fallback !== '' ? strtolower($fallback) : null;
    }

    protected function baseContext(Booking $booking, ?string $locale = null): array
    {
        $booking->loadMissing([
            'car.translations',
            'car.transmission.translations',
            'car.fuel.translations',
            'services.translations',
            'wheelPrize.wheelOfFortune.translations',
        ]);

        $site = $this->siteConfig();
        $colors = $this->colors();

        $headerContext = [
            'site_title' => $site['title'],
            'site_url' => $site['url'],
            'site_logo' => $site['logo'],
            'max_height_for_logo' => $site['logo_max_height'],
            'date_time' => $this->currentDateTime(),
            'menu_items' => $site['menu_items'],
            'colors' => $colors,
        ];

        $footerContext = [
            'site_title' => $site['title'],
            'site_description' => $site['description'],
            'site_email' => $site['email'],
            'site_phone' => $site['phone'],
            'site_phone_link' => $site['phone_link'],
            'site_address' => $site['address'],
            'site_availability' => $site['availability'],
            'social_links' => $site['social_links'],
            'footer_links' => $site['footer_links'],
            'menu_items' => $site['menu_items'],
            'copyright' => '© '.now('Europe/Bucharest')->format('Y').' '.$site['title'].'. Toate drepturile rezervate.',
        ];

        $bookingData = $this->bookingContext($booking, $site, $colors, $locale);

        $context = array_merge(
            $bookingData,
            [
                'site' => $site,
                'colors' => $colors,
                'links' => $this->defaultLinks($site),
                'header' => $this->renderer->render('partials/header', $headerContext, $locale),
                'footer' => $this->renderer->render('partials/footer', $footerContext, $locale),
                'hero' => [
                    'icon_char' => '✓',
                    'icon_background' => $colors['jade'],
                    'title_html' => 'DaCars te așteaptă!',
                    'message_lines' => [],
                    'badge_label' => null,
                    'badge_background' => '#f0f4fb',
                    'badge_color' => $colors['berkeley'],
                ],
                'cta_buttons' => [],
                'payment_callout' => null,
                'footer_note' => '',
                'support' => [
                    'title' => 'Contactează-ne oricând',
                    'subtitle' => 'Suntem disponibili 24/7 pentru întrebări și urgențe.',
                    'phone_label' => $site['support_phone'],
                    'phone_url' => 'tel:'.$site['support_phone_link'],
                    'note' => 'Echipa DaCars îți răspunde în câteva minute.',
                ],
            ]
        );

        return $this->ensureFlatVariables($context, $booking);
    }

    protected function bookingContext(Booking $booking, array $site = [], array $colors = [], ?string $locale = null): array
    {
        $tz = config('app.timezone', 'Europe/Bucharest');
        $start = $booking->rental_start_date ? CarbonImmutable::parse($booking->rental_start_date)->setTimezone($tz) : null;
        $end = $booking->rental_end_date ? CarbonImmutable::parse($booking->rental_end_date)->setTimezone($tz) : null;
        $days = $this->rentalDays($start, $end);
        $currency = strtoupper($booking->currency_id ?: 'EUR');

        $bookingNumber = $this->bookingNumber($booking);
        $customerName = trim((string) ($booking->customer_name ?? ''));
        $customerDisplayName = $customerName !== '' ? $customerName : 'client DaCars';
        $customerFirstName = $this->firstName($customerName) ?: $customerDisplayName;

        $dates = [
            'start_date' => $start ? $start->format('d.m.Y') : '',
            'start_time' => $start ? $start->format('H:i') : '',
            'end_date' => $end ? $end->format('d.m.Y') : '',
            'end_time' => $end ? $end->format('H:i') : '',
        ];

        $paymentDetails = [
            'advance_required' => $booking->advance_payment > 0,
            'advance_formatted' => $booking->advance_payment > 0
                ? $this->formatMoney((float) $booking->advance_payment, $currency)
                : null,
            'total_formatted' => $this->formatMoney((float) $booking->total, $currency),
            'link' => null,
            'advance_instruction' => null,
        ];

        $steps = $this->defaultSteps();

        $palette = array_merge([
            'jade' => '#206442',
            'berkeley' => '#1A3661',
        ], $colors);

        $makeLine = static function (?string $text, bool $raw = false) {
            if ($text === null) {
                return null;
            }

            $text = trim($text);

            if ($text === '') {
                return null;
            }

            return ['text' => $text, 'raw' => $raw];
        };

        $carTranslation = $booking->car?->translated($locale);
        $transmissionTranslation = $booking->car?->transmission?->translated($locale);
        $fuelTranslation = $booking->car?->fuel?->translated($locale);

        $generalItems = array_filter([
            ['label' => 'Număr rezervare', 'value' => $bookingNumber],
            $start ? ['label' => 'Ridicare', 'value' => $start->format('d.m.Y H:i')] : null,
            $end ? ['label' => 'Returnare', 'value' => $end->format('d.m.Y H:i')] : null,
            ['label' => 'Durată', 'value' => $days.' '.($days === 1 ? 'zi' : 'zile')],
            ['label' => 'Status', 'value' => $this->statusLabel($booking->status)],
            $booking->note ? ['label' => 'Observații', 'value' => $booking->note] : null,
            $booking->flight_number ? ['label' => 'Număr zbor', 'value' => $booking->flight_number] : null,
        ]);

        $customerItems = array_filter([
            $booking->customer_name ? ['label' => 'Client', 'value' => $booking->customer_name] : null,
            $booking->customer_email ? ['label' => 'Email', 'value' => '<a href="mailto:'.$this->escape($booking->customer_email).'">'.$this->escape($booking->customer_email).'</a>', 'raw' => true] : null,
            $booking->customer_phone ? ['label' => 'Telefon', 'value' => '<a href="tel:'.$this->escape(Str::of($booking->customer_phone)->replace(' ', '')).'">'.$this->escape($booking->customer_phone).'</a>', 'raw' => true] : null,
            $booking->customer_age ? ['label' => 'Vârstă', 'value' => (string) $booking->customer_age.' ani'] : null,
        ]);

        $car = $booking->car;
        $carItems = array_filter([
            ['label' => 'Model', 'value' => $booking->car_name ?: ($carTranslation['name'] ?? $car?->name ?? '-')],
            $car?->license_plate ? ['label' => 'Număr înmatriculare', 'value' => $car->license_plate] : null,
            $transmissionTranslation['name'] ?? null ? ['label' => 'Cutie de viteze', 'value' => $transmissionTranslation['name']] : null,
            $fuelTranslation['name'] ?? null ? ['label' => 'Combustibil', 'value' => $fuelTranslation['name']] : null,
            ['label' => 'Cu garanție', 'value' => $booking->with_deposit ? 'Da' : 'Nu'],
            $car?->deposit ? ['label' => 'Depozit vehicul', 'value' => $this->formatMoney((float) $car->deposit, $currency)] : null,
        ]);

        $pricingItems = [];
        $pricingItems[] = ['label' => 'Preț/zi', 'value' => $this->formatMoney((float) $booking->price_per_day, $currency)];
        $pricingItems[] = ['label' => 'Subtotal', 'value' => $this->formatMoney((float) $booking->sub_total, $currency)];

        if ($booking->total_services > 0) {
            $pricingItems[] = ['label' => 'Servicii', 'value' => $this->formatMoney((float) $booking->total_services, $currency)];
        }
        if ($booking->tax_amount > 0) {
            $pricingItems[] = ['label' => 'Taxe', 'value' => $this->formatMoney((float) $booking->tax_amount, $currency)];
        }
        $couponTotal = $this->resolveCouponTotal($booking);

        if ($couponTotal > 0) {
            $pricingItems[] = ['label' => 'Reducere cupon', 'value' => '-'.$this->formatMoney($couponTotal, $currency)];
        }
        if ($booking->wheel_prize_discount > 0) {
            $pricingItems[] = ['label' => 'Discount Roata Norocului', 'value' => '-'.$this->formatMoney((float) $booking->wheel_prize_discount, $currency)];
        }
        if ($booking->advance_payment > 0) {
            $pricingItems[] = ['label' => 'Avans solicitat', 'value' => $this->formatMoney((float) $booking->advance_payment, $currency)];
        }
        $pricingItems[] = ['label' => 'Total de plată', 'value' => $this->formatMoney((float) $booking->total, $currency)];

        $services = $booking->services->map(function ($service) use ($currency, $locale) {
            $translation = $service->translated($locale);

            return [
                'name' => $translation['name'] ?? $service->name,
                'price' => $this->formatMoney((float) $service->price, $currency),
            ];
        })->values()->all();

        $iconGreen = $palette['jade'] ?? '#206442';
        $iconNavy = $palette['berkeley'] ?? '#1A3661';

        $reservationHighlights = [];

        $sanitizedPhone = $booking->customer_phone
            ? (string) Str::of($booking->customer_phone)->replace(' ', '')
            : null;

        $carLines = array_values(array_filter([
            $makeLine($booking->car_name ?: ($carTranslation['name'] ?? $car?->name ?? null)),
            $transmissionTranslation['name'] ?? null ? $makeLine('Cutie: '.$transmissionTranslation['name']) : null,
            $fuelTranslation['name'] ?? null ? $makeLine('Combustibil: '.$fuelTranslation['name']) : null,
            $makeLine('Garanție: '.($booking->with_deposit ? 'Da' : 'Nu')),
            $car?->deposit ? $makeLine('Depozit: '.$this->formatMoney((float) $car->deposit, $currency)) : null,
        ]));

        if ($carLines) {
            $reservationHighlights[] = [
                'title' => 'Mașina ta',
                'icon_char' => '🚗',
                'icon_background' => 'rgba(32,100,66,0.12)',
                'icon_color' => $iconGreen,
                'lines' => $carLines,
            ];
        }

        $periodLines = array_values(array_filter([
            $start ? $makeLine('Ridicare: '.$start->format('d.m.Y H:i')) : null,
            $end ? $makeLine('Returnare: '.$end->format('d.m.Y H:i')) : null,
            $makeLine('Durată: '.$days.' '.($days === 1 ? 'zi' : 'zile')),
            $makeLine('Status: '.$this->statusLabel($booking->status)),
        ]));

        if ($periodLines) {
            $reservationHighlights[] = [
                'title' => 'Perioada',
                'icon_char' => '📅',
                'icon_background' => 'rgba(26,54,97,0.12)',
                'icon_color' => $iconNavy,
                'lines' => $periodLines,
            ];
        }

        $customerLines = array_values(array_filter([
            $makeLine($booking->customer_name ?: null),
            $booking->customer_email
                ? $makeLine('<a href="mailto:'.$this->escape($booking->customer_email).'">'.$this->escape($booking->customer_email).'</a>', true)
                : null,
            $sanitizedPhone
                ? $makeLine('<a href="tel:'.$this->escape($sanitizedPhone).'">'.$this->escape($booking->customer_phone).'</a>', true)
                : null,
        ]));

        if ($customerLines) {
            $reservationHighlights[] = [
                'title' => 'Clientul tău',
                'icon_char' => '👤',
                'icon_background' => 'rgba(32,100,66,0.12)',
                'icon_color' => $iconGreen,
                'lines' => $customerLines,
            ];
        }

        $locationLines = array_values(array_filter([
            ! empty($site['address']) ? $makeLine('Predare standard: '.$site['address']) : null,
            ! empty($site['availability']) ? $makeLine('Program: '.$site['availability']) : null,
            ! empty($site['support_phone']) ? $makeLine('Suport 24/7: '.$site['support_phone']) : null,
            $booking->note ? $makeLine('Observații: '.$booking->note) : null,
        ]));

        if ($locationLines) {
            $reservationHighlights[] = [
                'title' => 'Locația',
                'icon_char' => '📍',
                'icon_background' => 'rgba(26,54,97,0.12)',
                'icon_color' => $iconGreen,
                'lines' => $locationLines,
            ];
        }

        $pricingItemsForSummary = $pricingItems;
        $totalEntry = $pricingItemsForSummary ? array_pop($pricingItemsForSummary) : null;

        $pricingSummaryLines = array_map(function ($item) {
            return [
                'label' => $item['label'],
                'value' => $item['value'],
            ];
        }, $pricingItemsForSummary);

        $pricingSummary = [
            'title' => 'Costul total',
            'lines' => $pricingSummaryLines,
            'total_value' => $totalEntry['value'] ?? '',
            'note' => '*Preț final, fără taxe ascunse',
        ];

        $flightInformation = null;
        if ($booking->flight_number) {
            $flightInformation = [
                'icon_char' => '🛫',
                'icon_background' => 'rgba(32,100,66,0.12)',
                'icon_color' => $iconGreen,
                'title' => 'Zborul tău',
                'value' => $booking->flight_number,
            ];
        }

        $wheelPrize = null;
        if ($booking->wheel_prize_discount > 0 || $booking->wheelPrize) {
            $title = 'Premiu Roata Norocului';
            $wheelOfFortune = $booking->wheelPrize?->wheelOfFortune;
            $wheelData = null;
            if ($wheelOfFortune) {
                $wheelData = $wheelOfFortune->translated($locale);
                if (! empty($wheelData['title'])) {
                    $title .= ': '.$wheelData['title'];
                } elseif ($wheelOfFortune->title) {
                    $title .= ': '.$wheelOfFortune->title;
                }
            }

            $description = 'Ai economisit un bonus câștigat la Roata Norocului.';
            if (! empty($wheelData['description'] ?? null)) {
                $description = $wheelData['description'];
            } elseif ($booking->wheelPrize?->wheelOfFortune?->description) {
                $description = $booking->wheelPrize->wheelOfFortune->description;
            }

            $discountLabel = $booking->wheel_prize_discount > 0
                ? 'Reducere aplicată: '.$this->formatMoney((float) $booking->wheel_prize_discount, $currency)
                : null;

            $wheelPrize = [
                'title' => $title,
                'description' => $description,
                'discount_label' => $discountLabel,
                'expiry_label' => null,
            ];
        }

        $bookingOverview = [
            'status_label' => $this->statusLabel($booking->status),
            'duration_days' => $days,
            'currency' => $currency,
        ];

        return [
            'booking_number' => $bookingNumber,
            'booking_overview' => $bookingOverview,
            'customer' => [
                'name' => $customerName,
                'display_name' => $customerDisplayName,
                'first_name' => $customerFirstName,
                'email' => $booking->customer_email ?: '',
                'phone' => $booking->customer_phone ?: '',
            ],
            'dates' => $dates,
            'payment' => $paymentDetails,
            'reservation_title' => 'Detaliile rezervării tale',
            'general_info_rows' => $this->toTwoColumnRows($generalItems),
            'customer_info_rows' => $this->toTwoColumnRows($customerItems),
            'car_info_rows' => $this->toTwoColumnRows($carItems),
            'pricing_info_rows' => $this->toTwoColumnRows($pricingItems),
            'reservation_highlights' => $reservationHighlights,
            'pricing_summary' => $pricingSummary,
            'flight_information' => $flightInformation,
            'services' => $services,
            'wheel_prize' => $wheelPrize,
            'important_steps_title' => 'Ce urmează?',
            'important_steps' => $steps,
            'important_steps_width' => $this->stepWidth(count($steps)),
        ];
    }

    protected function ensureFlatVariables(array $context, Booking $booking): array
    {
        $site = $context['site'] ?? [];
        $colors = $context['colors'] ?? $this->colors();

        $tz = config('app.timezone', 'Europe/Bucharest');
        $start = $booking->rental_start_date
            ? CarbonImmutable::parse($booking->rental_start_date)->setTimezone($tz)
            : null;
        $end = $booking->rental_end_date
            ? CarbonImmutable::parse($booking->rental_end_date)->setTimezone($tz)
            : null;

        $dates = $context['dates'] ?? [
            'start_date' => $start ? $start->format('d.m.Y') : '',
            'start_time' => $start ? $start->format('H:i') : '',
            'end_date' => $end ? $end->format('d.m.Y') : '',
            'end_time' => $end ? $end->format('H:i') : '',
        ];

        $overview = $context['booking_overview'] ?? [];
        $currency = $overview['currency'] ?? strtoupper($booking->currency_id ?: 'EUR');
        $duration = $overview['duration_days'] ?? $this->rentalDays($start, $end);

        $bookingNumber = $context['booking_number'] ?? $this->bookingNumber($booking);
        $rawNumber = ltrim((string) ($booking->booking_number ?: $bookingNumber), '#');

        $customer = $context['customer'] ?? [];
        $customerDisplay = is_array($customer) && ! empty($customer['display_name'])
            ? $customer['display_name']
            : ((string) ($booking->customer_name ?? ''));
        $customerFirst = is_array($customer) && ! empty($customer['first_name'])
            ? $customer['first_name']
            : $this->firstName($booking->customer_name);

        $phoneForLink = '';
        if ($booking->customer_phone) {
            $phoneForLink = (string) Str::of($booking->customer_phone)
                ->replace([' ', '.', '-', '(', ')'], '');
        }

        $services = $context['services'] ?? [];
        if ($services instanceof \Traversable) {
            $services = iterator_to_array($services, false);
        } elseif (! is_array($services)) {
            $services = [];
        }

        $appliedOffers = $context['applied_offers'] ?? $booking->applied_offers ?? [];
        if ($appliedOffers instanceof \Traversable) {
            $appliedOffers = iterator_to_array($appliedOffers, false);
        } elseif (! is_array($appliedOffers)) {
            $appliedOffers = [];
        }

        $payment = $context['payment'] ?? [];
        if (! is_array($payment)) {
            $payment = [];
        }

        $format = fn ($amount) => $this->formatMoney((float) $amount, $currency);

        $advanceRaw = $booking->advance_payment;
        $couponRaw = $this->resolveCouponTotal($booking);
        $servicesRaw = (float) ($booking->total_services ?? 0);
        $taxRaw = (float) ($booking->tax_amount ?? 0);
        $wheelPrizeRaw = (float) ($booking->wheel_prize_discount ?? 0);
        $pricePerDayRaw = (float) ($booking->price_per_day ?? 0);
        $subTotalRaw = (float) ($booking->sub_total ?? 0);
        $totalRaw = (float) ($booking->total ?? 0);
        $offersDiscountRaw = (float) ($booking->offers_discount ?? 0);
        $depositWaived = (bool) ($booking->deposit_waived ?? false);
        $withDepositPlan = (bool) $booking->with_deposit;
        $depositRaw = $booking->car?->deposit;
        if ($depositRaw !== null) {
            $depositRaw = (float) $depositRaw;
        }

        $advanceValue = $advanceRaw !== null ? (float) $advanceRaw : 0.0;
        $totalBeforeWheelRaw = (float) ($booking->total_before_wheel_prize ?? 0);

        $fallback = $this->computePricingFallback([
            'sub_total' => $subTotalRaw,
            'total' => $totalRaw,
            'total_before_wheel' => $totalBeforeWheelRaw,
            'price_per_day' => $pricePerDayRaw,
            'days' => $duration,
            'services' => $servicesRaw,
            'tax' => $taxRaw,
            'coupon' => $couponRaw,
            'offers_discount' => $offersDiscountRaw,
            'wheel' => $wheelPrizeRaw,
            'advance' => $advanceValue,
        ]);

        $subTotalRaw = $fallback['sub_total'];
        $totalBeforeWheelRaw = $fallback['total_before_wheel_prize'];
        $totalRaw = $fallback['total'];

        $moneyWithMinus = static function (float $value) use ($format): string {
            return $value > 0.0 ? '-'.$format($value) : $format($value);
        };

        $pricingLinesUpdates = [
            'Preț/zi' => $format($pricePerDayRaw),
            'Subtotal' => $format($subTotalRaw),
            'Servicii' => $format($servicesRaw),
            'Taxe' => $format($taxRaw),
            'Reducere cupon' => $moneyWithMinus($couponRaw),
            'Promoții' => $moneyWithMinus($offersDiscountRaw),
            'Discount Roata Norocului' => $moneyWithMinus($wheelPrizeRaw),
            'Avans solicitat' => $format($advanceValue),
        ];

        if (isset($context['pricing_summary']) && is_array($context['pricing_summary'])) {
            $summary = $context['pricing_summary'];

            if (isset($summary['lines']) && is_array($summary['lines'])) {
                foreach ($summary['lines'] as $index => $line) {
                    if (! is_array($line) || ! isset($line['label'])) {
                        continue;
                    }

                    $label = $line['label'];
                    if (array_key_exists($label, $pricingLinesUpdates)) {
                        $summary['lines'][$index]['value'] = $pricingLinesUpdates[$label];
                    }
                }
            }

            $summary['total_value'] = $format($totalRaw);
            $context['pricing_summary'] = $summary;
        }

        if (isset($context['pricing_info_rows']) && is_array($context['pricing_info_rows'])) {
            $rows = $context['pricing_info_rows'];
            $rowUpdates = $pricingLinesUpdates + ['Total de plată' => $format($totalRaw)];

            foreach ($rows as $rowIndex => $row) {
                if (! is_array($row)) {
                    continue;
                }

                foreach ($row as $columnIndex => $item) {
                    if (! is_array($item) || ! isset($item['label'])) {
                        continue;
                    }

                    $label = $item['label'];
                    if (array_key_exists($label, $rowUpdates)) {
                        $rows[$rowIndex][$columnIndex]['value'] = $rowUpdates[$label];
                    }
                }
            }

            $context['pricing_info_rows'] = $rows;
        }

        $normalizedOffers = [];
        foreach ($appliedOffers as $offer) {
            if (! is_array($offer)) {
                continue;
            }

            $depositAmount = array_key_exists('discount_amount_deposit', $offer)
                ? ($offer['discount_amount_deposit'] === null ? null : (float) $offer['discount_amount_deposit'])
                : null;
            $cascoAmount = array_key_exists('discount_amount_casco', $offer)
                ? ($offer['discount_amount_casco'] === null ? null : (float) $offer['discount_amount_casco'])
                : null;
            $selectedAmount = array_key_exists('discount_amount', $offer)
                ? (float) $offer['discount_amount']
                : ($withDepositPlan ? ($depositAmount ?? 0.0) : ($cascoAmount ?? 0.0));

            $depositFormatted = $depositAmount !== null ? $format($depositAmount) : '';
            $cascoFormatted = $cascoAmount !== null ? $format($cascoAmount) : '';
            $selectedFormatted = $format($selectedAmount);

            $normalizedOffers[] = array_merge($offer, [
                'discount_amount' => round($selectedAmount, 2),
                'discount_amount_raw' => $selectedAmount,
                'discount_amount_value' => $selectedAmount,
                'discount_amount_formatted' => $selectedFormatted,
                'discount_amount_signed' => $selectedAmount > 0 ? '-'.$selectedFormatted : $selectedFormatted,
                'discount_amount_deposit' => $depositAmount !== null ? round($depositAmount, 2) : null,
                'discount_amount_deposit_formatted' => $depositFormatted,
                'discount_amount_deposit_signed' => $depositAmount !== null
                    ? ($depositAmount > 0 ? '-'.$depositFormatted : $depositFormatted)
                    : '',
                'discount_amount_casco' => $cascoAmount !== null ? round($cascoAmount, 2) : null,
                'discount_amount_casco_formatted' => $cascoFormatted,
                'discount_amount_casco_signed' => $cascoAmount !== null
                    ? ($cascoAmount > 0 ? '-'.$cascoFormatted : $cascoFormatted)
                    : '',
                'deposit_waiver' => ($offer['deposit_waiver'] ?? false)
                    || (($offer['offer_type'] ?? null) === 'deposit_waiver'),
            ]);
        }

        $normalizedOffers = array_values($normalizedOffers);

        $offersCount = count($normalizedOffers);

        $pickupAddress = $booking->pickup_address
            ?? $booking->pickup_location
            ?? $booking->pickup_place
            ?? ($site['address'] ?? '');
        $returnAddress = $booking->return_address
            ?? $booking->return_location
            ?? $booking->return_place
            ?? ($site['address'] ?? '');

        $withDepositLabel = $withDepositPlan ? 'Da' : 'Nu';
        $rentalPlanLabel = $withDepositPlan ? 'Cu garantie' : 'Fara garantie';
        if ($depositWaived) {
            $withDepositLabel = 'Nu (eliminat prin oferta)';
            $rentalPlanLabel = 'Fara garantie (oferta)';
        }

        $depositRawValue = $depositRaw;
        if ($depositWaived) {
            $depositRawValue = 0.0;
        }

        if ($depositWaived) {
            $carDepositFormatted = 'Fara garantie';
        } elseif ($depositRawValue !== null) {
            $carDepositFormatted = $format($depositRawValue);
        } else {
            $carDepositFormatted = '';
        }

        $flat = [
            'booking_id' => $booking->id,
            'booking_number' => $bookingNumber,
            'booking_number_raw' => $rawNumber,
            'reservation_id' => $bookingNumber,
            'reservation_number' => $bookingNumber,
            'booking_status' => $booking->status ?? '',
            'booking_status_label' => $this->statusLabel($booking->status),
            'customer_name' => $booking->customer_name ?? '',
            'customer_first_name' => $customerFirst ?? '',
            'customer_display_name' => $customerDisplay ?? '',
            'customer_email' => $booking->customer_email ?? '',
            'customer_email_link' => $booking->customer_email ? 'mailto:'.$booking->customer_email : '',
            'customer_phone' => $booking->customer_phone ?? '',
            'customer_phone_link' => $phoneForLink ? 'tel:'.$phoneForLink : '',
            'customer_age' => $booking->customer_age ?? '',
            'car_name' => $booking->car_name ?: ($booking->car?->name ?? ''),
            'car_image' => $booking->car_image ?: '',
            'car_transmission' => $booking->car?->transmission?->name ?? '',
            'car_fuel' => $booking->car?->fuel?->name ?? '',
            'car_license_plate' => $booking->car?->license_plate ?? '',
            'car_deposit' => $carDepositFormatted,
            'car_deposit_raw' => $depositRawValue,
            'with_deposit' => $withDepositPlan,
            'with_deposit_label' => $withDepositLabel,
            'rental_plan_type' => $rentalPlanLabel,
            'rental_start_date' => $dates['start_date'] ?? '',
            'rental_start_time' => $dates['start_time'] ?? '',
            'rental_start_datetime' => trim(($dates['start_date'] ?? '').' '.($dates['start_time'] ?? '')),
            'rental_end_date' => $dates['end_date'] ?? '',
            'rental_end_time' => $dates['end_time'] ?? '',
            'rental_end_datetime' => trim(($dates['end_date'] ?? '').' '.($dates['end_time'] ?? '')),
            'rental_days' => $duration,
            'days' => $duration,
            'pickup_address' => $pickupAddress,
            'return_address' => $returnAddress,
            'note' => $booking->note ?? '',
            'customer_note' => $booking->note ?? '',
            'flight_number' => $booking->flight_number ?? '',
            'price_per_day' => $format($pricePerDayRaw),
            'price_per_day_raw' => $pricePerDayRaw,
            'price_per_day_value' => $pricePerDayRaw,
            'sub_total' => $format($subTotalRaw),
            'sub_total_raw' => $subTotalRaw,
            'sub_total_value' => $subTotalRaw,
            'total_services' => $format($servicesRaw),
            'total_services_signed' => $servicesRaw > 0 ? '+'.$format($servicesRaw) : $format($servicesRaw),
            'total_services_raw' => $servicesRaw,
            'total_services_value' => $servicesRaw,
            'coupon_amount' => $format($couponRaw),
            'coupon_amount_signed' => $couponRaw > 0 ? '-'.$format($couponRaw) : $format($couponRaw),
            'coupon_amount_raw' => $couponRaw,
            'coupon_amount_value' => $couponRaw,
            'coupon_code' => $booking->coupon_code ?? '',
            'coupon_type' => $booking->coupon_type ?? '',
            'tax_amount' => $format($taxRaw),
            'tax_amount_raw' => $taxRaw,
            'tax_amount_value' => $taxRaw,
            'advance_payment' => $advanceRaw !== null ? $format($advanceRaw) : '',
            'advance_payment_signed' => $advanceRaw !== null
                ? ($advanceRaw > 0 ? '+'.$format($advanceRaw) : $format($advanceRaw))
                : '',
            'advance_payment_raw' => $advanceRaw !== null ? (float) $advanceRaw : null,
            'advance_payment_value' => $advanceRaw !== null ? (float) $advanceRaw : null,
            'total' => $format($totalRaw),
            'total_raw' => $totalRaw,
            'total_value' => $totalRaw,
            'amount' => $format($totalRaw),
            'amount_raw' => $totalRaw,
            'total_before_wheel_prize' => $totalBeforeWheelRaw,
            'total_before_wheel_prize_value' => $totalBeforeWheelRaw,
            'total_before_wheel_prize_formatted' => $format($totalBeforeWheelRaw),
            'currency' => $currency,
            'currency_symbol' => $this->currencySymbol($currency),
            'wheel_prize_discount' => $wheelPrizeRaw > 0 ? $format($wheelPrizeRaw) : '',
            'wheel_prize_discount_signed' => $wheelPrizeRaw > 0 ? '-'.$format($wheelPrizeRaw) : '',
            'wheel_prize_discount_raw' => $wheelPrizeRaw,
            'wheel_prize_discount_value' => $wheelPrizeRaw,
            'offers_discount' => $format($offersDiscountRaw),
            'offers_discount_signed' => $offersDiscountRaw > 0 ? '-'.$format($offersDiscountRaw) : $format($offersDiscountRaw),
            'offers_discount_raw' => $offersDiscountRaw,
            'offers_discount_value' => $offersDiscountRaw,
            'applied_offers' => $normalizedOffers,
            'applied_offers_list' => $normalizedOffers,
            'applied_offers_count' => $offersCount,
            'deposit_waived' => $depositWaived,
            'deposit_waived_label' => $depositWaived ? 'Depozit eliminat' : 'Depozit solicitat',
            'services' => $services,
            'services_count' => count($services),
            'services_list' => $services,
            'payment_link' => $payment['link'] ?? null,
            'payment_advance_instruction' => $payment['advance_instruction'] ?? null,
            'payment_advance_required' => $payment['advance_required']
                ?? ($advanceRaw !== null && (float) $advanceRaw > 0),
            'site_title' => $site['title'] ?? ($context['site_title'] ?? config('app.name', 'DaCars')),
            'site_email' => $site['email'] ?? '',
            'site_phone' => $site['phone'] ?? '',
            'site_phone_link' => $site['phone_link'] ?? '',
            'site_support_phone' => $site['support_phone'] ?? '',
            'site_support_phone_link' => $site['support_phone_link'] ?? '',
            'site_address' => $site['address'] ?? '',
            'site_availability' => $site['availability'] ?? '',
            'support_phone' => $site['support_phone'] ?? '',
            'support_phone_link' => $site['support_phone_link'] ?? '',
            'colors_berkeley' => $colors['berkeley'] ?? '#1A3661',
            'colors_jade' => $colors['jade'] ?? '#206442',
            'colors_jade_light' => $colors['jadeLight'] ?? '#38B275',
            'colors_jadeLight' => $colors['jadeLight'] ?? '#38B275',
            'colors_eefie' => $colors['eefie'] ?? '#191919',
        ];

        if ($booking->created_at) {
            $flat['booking_created_at'] = CarbonImmutable::parse($booking->created_at)
                ->setTimezone($tz)
                ->format('d.m.Y H:i');
        }

        if ($booking->updated_at) {
            $flat['booking_updated_at'] = CarbonImmutable::parse($booking->updated_at)
                ->setTimezone($tz)
                ->format('d.m.Y H:i');
        }

        $flat['reservationId'] = $flat['reservation_id'];
        $flat['bookingId'] = $flat['booking_id'];
        $flat['bookingNumber'] = $flat['booking_number'];
        $flat['customerName'] = $flat['customer_name'];
        $flat['customerFirstName'] = $flat['customer_first_name'];
        $flat['customerEmail'] = $flat['customer_email'];
        $flat['customerPhone'] = $flat['customer_phone'];
        $flat['carName'] = $flat['car_name'];
        $flat['pricePerDay'] = $flat['price_per_day'];
        $flat['totalAmount'] = $flat['amount'];
        $flat['pickupAddress'] = $flat['pickup_address'];
        $flat['returnAddress'] = $flat['return_address'];
        $flat['paymentLink'] = $flat['payment_link'];
        $flat['paymentAdvanceInstruction'] = $flat['payment_advance_instruction'];
        $flat['siteEmail'] = $flat['site_email'];
        $flat['sitePhone'] = $flat['site_phone'];
        $flat['siteSupportPhone'] = $flat['site_support_phone'];
        $flat['offersDiscount'] = $flat['offers_discount'];
        $flat['offersDiscountRaw'] = $flat['offers_discount_raw'];
        $flat['offersDiscountSigned'] = $flat['offers_discount_signed'];
        $flat['appliedOffers'] = $normalizedOffers;
        $flat['appliedOffersCount'] = $offersCount;
        $flat['depositWaived'] = $depositWaived;
        $flat['depositWaivedLabel'] = $flat['deposit_waived_label'];

        return array_merge($context, $flat);
    }

    /**
     * @param  array{sub_total: float, total: float, total_before_wheel: float, price_per_day: float, days: int, services: float, tax: float, coupon: float, offers_discount: float, wheel: float, advance: float}  $state
     * @return array{sub_total: float, total_before_wheel_prize: float, total: float, sub_total_adjusted: bool, total_before_adjusted: bool, total_adjusted: bool}
     */
    protected function computePricingFallback(array $state): array
    {
        $subTotal = max(0.0, (float) ($state['sub_total'] ?? 0.0));
        $total = max(0.0, (float) ($state['total'] ?? 0.0));
        $pricePerDay = max(0.0, (float) ($state['price_per_day'] ?? 0.0));
        $days = max(1, (int) ($state['days'] ?? 0));
        $services = max(0.0, (float) ($state['services'] ?? 0.0));
        $tax = max(0.0, (float) ($state['tax'] ?? 0.0));
        $coupon = max(0.0, (float) ($state['coupon'] ?? 0.0));
        $offers = max(0.0, (float) ($state['offers_discount'] ?? 0.0));
        $wheel = max(0.0, (float) ($state['wheel'] ?? 0.0));
        $advance = max(0.0, (float) ($state['advance'] ?? 0.0));
        $beforeWheelStored = max(0.0, (float) ($state['total_before_wheel'] ?? 0.0));

        $originalTotal = $total;
        $originalBeforeWheel = $beforeWheelStored;

        $subAdjusted = false;
        $beforeAdjusted = false;
        $totalAdjusted = false;

        if ($subTotal <= 0.0 && $pricePerDay > 0.0) {
            $computedSub = round_money($pricePerDay * $days);

            if ($computedSub > 0.0) {
                $subTotal = $computedSub;
                $subAdjusted = true;
            }
        }

        $baseSubTotal = $subTotal > 0.0 ? $subTotal : round_money($pricePerDay * $days);

        $recomputedBeforeWheel = round_money(max(0.0, $baseSubTotal + $tax + $services - $coupon - $offers));

        $beforeWheel = $beforeWheelStored;
        if ($beforeWheel <= 0.0 && ($baseSubTotal > 0.0 || $services > 0.0 || $tax > 0.0 || $coupon > 0.0 || $offers > 0.0)) {
            if ($recomputedBeforeWheel > 0.0) {
                $beforeWheel = $recomputedBeforeWheel;
                $beforeAdjusted = true;
            }
        }

        $recomputedTotal = round_money(max(0.0, $recomputedBeforeWheel - $wheel));

        if ($total <= 0.0 && ($beforeWheel > 0.0 || $baseSubTotal > 0.0)) {
            if ($recomputedTotal > 0.0) {
                $total = $recomputedTotal;
                $totalAdjusted = true;
            } elseif ($beforeWheel > 0.0 && $total <= 0.0) {
                $total = $beforeWheel;
                $totalAdjusted = true;
            }
        }

        if ($advance > 0.0 && $recomputedTotal > 0.0) {
            $expectedWithAdvance = round_money($originalTotal + $advance);

            if ($originalTotal > 0.0 && abs($expectedWithAdvance - $recomputedTotal) <= 0.01) {
                if (abs($beforeWheel - $recomputedBeforeWheel) > 0.01) {
                    $beforeWheel = $recomputedBeforeWheel;
                    if (! $beforeAdjusted) {
                        $beforeAdjusted = abs($originalBeforeWheel - $beforeWheel) > 0.01;
                    }
                }

                if (abs($total - $recomputedTotal) > 0.01) {
                    $total = $recomputedTotal;
                    $totalAdjusted = true;
                }
            }
        }

        return [
            'sub_total' => $subTotal,
            'total_before_wheel_prize' => $beforeWheel,
            'total' => $total,
            'sub_total_adjusted' => $subAdjusted,
            'total_before_adjusted' => $beforeAdjusted,
            'total_adjusted' => $totalAdjusted,
        ];
    }

    protected function flattenVariableKeys(array $context, string $prefix = '', array &$collected = []): array
    {
        foreach ($context as $key => $value) {
            $isNumeric = is_int($key);
            $segment = $isNumeric
                ? ($prefix === '' ? '[]' : $prefix.'.[]')
                : ($prefix === '' ? (string) $key : $prefix.'.'.$key);

            $collected[$segment] = true;

            if (is_array($value) && $value !== []) {
                $this->flattenVariableKeys($value, $segment, $collected);
            }
        }

        return array_keys($collected);
    }

    protected function describeVariable(string $key): string
    {
        $map = $this->variableDescriptionMap();

        if (isset($map[$key])) {
            return $map[$key];
        }

        $normalized = $this->normalizeVariableKey($key);
        if (isset($map[$normalized])) {
            return $map[$normalized];
        }

        return $this->defaultVariableDescription($key);
    }

    protected function normalizeVariableKey(string $key): string
    {
        $segments = explode('.', $key);

        $normalized = array_map(function (string $segment) {
            if ($segment === '[]') {
                return $segment;
            }

            $segment = preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $segment);

            return strtolower($segment ?? '');
        }, $segments);

        return implode('.', $normalized);
    }

    protected function defaultVariableDescription(string $key): string
    {
        return 'Valoarea disponibilă pentru variabila „'.$key.'”.';
    }

    protected function variableDescriptionMap(): array
    {
        return [
            'amount' => 'Totalul rezervării formatat cu simbolul monedei.',
            'amount_raw' => 'Totalul rezervării ca valoare numerică.',
            'amount_value' => 'Totalul rezervării ca număr (util pentru calcule).',
            'booking_id' => 'Identificatorul intern al rezervării.',
            'booking_number' => 'Numărul rezervării afișat clienților (ex: #123456).',
            'booking_number_raw' => 'Numărul rezervării fără prefixul #.',
            'booking_number_value' => 'Numărul rezervării ca valoare numerică.',
            'booking_status' => 'Codul statusului curent al rezervării.',
            'booking_status_label' => 'Statusul rezervării într-un format ușor de citit.',
            'booking_created_at' => 'Data și ora la care a fost creată rezervarea.',
            'booking_updated_at' => 'Data și ora ultimei actualizări a rezervării.',
            'bookingid' => 'Identificatorul intern al rezervării.',
            'bookingnumber' => 'Numărul rezervării afișat clienților (alias camelCase).',
            'bookingnumber_raw' => 'Numărul rezervării fără prefixul # (alias camelCase).',
            'booking_overview' => 'Rezumatul cu status, durată și monedă pentru rezervare.',
            'booking_overview.status_label' => 'Statusul rezervării afișat în rezumat.',
            'booking_overview.duration_days' => 'Numărul de zile din rezumatul rezervării.',
            'booking_overview.currency' => 'Moneda folosită în rezumatul rezervării.',
            'reservation_id' => 'Identificatorul rezervării folosit în comunicări.',
            'reservation_number' => 'Alias pentru numărul rezervării.',
            'reservationid' => 'Identificatorul rezervării (alias camelCase).',
            'reservation_badge' => 'Textul insignei afișate sub titlul principal.',
            'reservation_title' => 'Titlul secțiunii cu detalii despre rezervare.',
            'customer' => 'Detalii despre client disponibile în template.',
            'customer.name' => 'Numele complet al clientului.',
            'customer.display_name' => 'Forma scurtă a numelui clientului folosită în mesaje.',
            'customer.first_name' => 'Prenumele clientului.',
            'customer.email' => 'Adresa de email a clientului.',
            'customer.phone' => 'Numărul de telefon al clientului.',
            'customer_name' => 'Numele complet al clientului (variantă plată).',
            'customer_display_name' => 'Numele afișat al clientului (variantă plată).',
            'customer_first_name' => 'Prenumele clientului (variantă plată).',
            'customer_email' => 'Adresa de email a clientului (variantă plată).',
            'customer_email_link' => 'Linkul „mailto:” către adresa clientului.',
            'customer_phone' => 'Numărul de telefon al clientului (variantă plată).',
            'customer_phone_link' => 'Linkul „tel:” către numărul clientului.',
            'customer_age' => 'Vârsta clientului, dacă a fost furnizată.',
            'customer_note' => 'Observațiile introduse de client.',
            'customername' => 'Numele complet al clientului (alias camelCase).',
            'customerfirstname' => 'Prenumele clientului (alias camelCase).',
            'customeremail' => 'Adresa de email a clientului (alias camelCase).',
            'customerphone' => 'Numărul de telefon al clientului (alias camelCase).',
            'dates' => 'Perioada rezervării în format structurat.',
            'dates.start_date' => 'Data ridicării mașinii (format zi.lună.an).',
            'dates.start_time' => 'Ora la care se ridică mașina.',
            'dates.end_date' => 'Data returnării mașinii.',
            'dates.end_time' => 'Ora la care se returnează mașina.',
            'days' => 'Numărul total de zile rezervate.',
            'rental_days' => 'Numărul total de zile rezervate.',
            'rental_start_date' => 'Data de ridicare a mașinii.',
            'rental_start_time' => 'Ora de ridicare a mașinii.',
            'rental_start_datetime' => 'Data și ora combinate pentru ridicarea mașinii.',
            'rental_end_date' => 'Data de returnare a mașinii.',
            'rental_end_time' => 'Ora de returnare a mașinii.',
            'rental_end_datetime' => 'Data și ora combinate pentru returnare.',
            'pickup_address' => 'Adresa de preluare a mașinii.',
            'return_address' => 'Adresa de predare a mașinii.',
            'pickupaddress' => 'Adresa de preluare a mașinii (alias camelCase).',
            'returnaddress' => 'Adresa de predare a mașinii (alias camelCase).',
            'note' => 'Observațiile asociate rezervării.',
            'flight_number' => 'Numărul de zbor comunicat de client.',
            'car' => 'Informații detaliate despre mașina rezervată.',
            'car_name' => 'Modelul mașinii rezervate.',
            'car_image' => 'URL-ul imaginii pentru mașina rezervată.',
            'car_transmission' => 'Tipul cutiei de viteze a mașinii.',
            'car_fuel' => 'Tipul de combustibil al mașinii.',
            'car_license_plate' => 'Numărul de înmatriculare al mașinii.',
            'car_deposit' => 'Valoarea depozitului pentru mașină (formatată).',
            'car_deposit_raw' => 'Valoarea depozitului ca număr.',
            'carname' => 'Modelul mașinii rezervate (alias camelCase).',
            'with_deposit' => 'Indică dacă rezervarea are garanție (boolean).',
            'with_deposit_label' => 'Textul „Da/Nu” pentru garanție.',
            'rental_plan_type' => 'Tipul planului de închiriere (Cu garanție / Fără garanție).',
            'price_per_day' => 'Tariful pe zi al mașinii (formatat).',
            'price_per_day_raw' => 'Tariful pe zi ca număr.',
            'price_per_day_value' => 'Tariful pe zi ca număr (alias).',
            'priceperday' => 'Tariful pe zi al mașinii (alias camelCase).',
            'sub_total' => 'Subtotalul rezervării (fără taxe și reduceri).',
            'sub_total_raw' => 'Subtotalul rezervării ca număr.',
            'sub_total_value' => 'Subtotalul rezervării ca număr (alias).',
            'total_services' => 'Costul total al serviciilor suplimentare (formatat).',
            'total_services_signed' => 'Costul serviciilor suplimentare cu semn (+/-).',
            'total_services_raw' => 'Costul serviciilor suplimentare ca număr.',
            'total_services_value' => 'Costul serviciilor suplimentare ca număr (alias).',
            'coupon_amount' => 'Reducerea totală aplicată din cupoane (formatată).',
            'coupon_amount_signed' => 'Reducerea din cupon cu semn (-).',
            'coupon_amount_raw' => 'Reducerea din cupon ca număr.',
            'coupon_amount_value' => 'Reducerea din cupon ca număr (alias).',
            'coupon_code' => 'Codul de cupon aplicat rezervării.',
            'coupon_type' => 'Tipul cuponului aplicat.',
            'offers_discount' => 'Totalul reducerilor aplicate din oferte (formatat).',
            'offers_discount_signed' => 'Totalul reducerilor din oferte cu semn (-).',
            'offers_discount_raw' => 'Totalul reducerilor din oferte ca număr.',
            'offers_discount_value' => 'Totalul reducerilor din oferte ca număr (alias).',
            'applied_offers' => 'Lista ofertelor promoționale acceptate pentru rezervare.',
            'applied_offers_list' => 'Lista ofertelor promoționale acceptate (alias).',
            'applied_offers_count' => 'Numărul de oferte aplicate rezervării.',
            'applied_offers.[]' => 'O ofertă promoțională aplicată rezervării.',
            'applied_offers.[].id' => 'Identificatorul ofertei aplicate.',
            'applied_offers.[].title' => 'Titlul ofertei promoționale.',
            'applied_offers.[].offer_type' => 'Tipul promoției aplicate (percentage_discount, fixed_discount, etc.).',
            'applied_offers.[].offer_value' => 'Valoarea configurată a promoției.',
            'applied_offers.[].discount_label' => 'Eticheta de discount afișată în UI.',
            'applied_offers.[].discount_percent' => 'Procentul de reducere aplicat de ofertă, dacă este cazul.',
            'applied_offers.[].free_days' => 'Numărul de zile gratuite oferite de promoție.',
            'applied_offers.[].included_service' => 'Serviciul inclus gratuit de ofertă.',
            'applied_offers.[].discount_amount' => 'Valoarea reducerii aplicate de ofertă pentru planul selectat.',
            'applied_offers.[].discount_amount_raw' => 'Valoarea reducerii aplicate de ofertă ca număr.',
            'applied_offers.[].discount_amount_value' => 'Valoarea reducerii aplicate de ofertă ca număr (alias).',
            'applied_offers.[].discount_amount_formatted' => 'Valoarea reducerii aplicate de ofertă, formatată.',
            'applied_offers.[].discount_amount_signed' => 'Valoarea reducerii aplicate de ofertă, cu semn (-).',
            'applied_offers.[].discount_amount_deposit' => 'Reducerea calculată pe planul cu garanție.',
            'applied_offers.[].discount_amount_deposit_formatted' => 'Reducerea pentru planul cu garanție (formatată).',
            'applied_offers.[].discount_amount_deposit_signed' => 'Reducerea pentru planul cu garanție, cu semn (-).',
            'applied_offers.[].discount_amount_casco' => 'Reducerea calculată pe planul fără garanție.',
            'applied_offers.[].discount_amount_casco_formatted' => 'Reducerea pentru planul fără garanție (formatată).',
            'applied_offers.[].discount_amount_casco_signed' => 'Reducerea pentru planul fără garanție, cu semn (-).',
            'applied_offers.[].deposit_waiver' => 'Indică dacă oferta elimină garanția.',
            'tax_amount' => 'Totalul taxelor aplicate (formatat).',
            'tax_amount_raw' => 'Totalul taxelor ca număr.',
            'tax_amount_value' => 'Totalul taxelor ca număr (alias).',
            'advance_payment' => 'Avansul solicitat (formatat).',
            'advance_payment_signed' => 'Avansul cu semn (+/-).',
            'advance_payment_raw' => 'Avansul ca valoare numerică.',
            'advance_payment_value' => 'Avansul ca număr (alias).',
            'total' => 'Totalul rezervării (formatat).',
            'total_raw' => 'Totalul rezervării ca număr.',
            'total_value' => 'Totalul rezervării ca număr (alias).',
            'totalamount' => 'Totalul rezervării (alias camelCase).',
            'currency' => 'Moneda folosită pentru toate sumele din email.',
            'currency_symbol' => 'Simbolul monedei afișat lângă sume.',
            'wheel_prize_discount' => 'Reducerea aplicată din premiul Roata Norocului (formatată).',
            'wheel_prize_discount_signed' => 'Reducerea din premiu cu semn (-).',
            'wheel_prize_discount_raw' => 'Reducerea din premiu ca număr.',
            'wheel_prize_discount_value' => 'Reducerea din premiu ca număr (alias).',
            'wheel_prize' => 'Detalii despre premiul Roata Norocului.',
            'wheel_prize.title' => 'Titlul premiului Roata Norocului.',
            'wheel_prize.description' => 'Descrierea premiului Roata Norocului.',
            'wheel_prize.discount_label' => 'Textul care explică reducerea aplicată.',
            'wheel_prize.expiry_label' => 'Text despre valabilitatea premiului.',
            'services_count' => 'Numărul de servicii suplimentare adăugate.',
            'services_list' => 'Lista serviciilor suplimentare în format simplificat.',
            'services_list.[]' => 'Fiecare serviciu suplimentar din lista simplificată.',
            'services_list.[].name' => 'Numele serviciului suplimentar (format simplu).',
            'services_list.[].price' => 'Prețul serviciului suplimentar (format simplu).',
            'services' => 'Lista serviciilor suplimentare afișate în email.',
            'services.[]' => 'Fiecare serviciu suplimentar afișat în tabel.',
            'services.[].name' => 'Numele serviciului suplimentar afișat în tabel.',
            'services.[].price' => 'Prețul serviciului suplimentar afișat în tabel.',
            'payment' => 'Structură cu informații despre plăți și avans.',
            'payment.advance_required' => 'Dacă este necesară plata unui avans (boolean).',
            'payment.advance_formatted' => 'Valoarea avansului formatată.',
            'payment.total_formatted' => 'Totalul rezervării formatat.',
            'payment.link' => 'Linkul către plata online.',
            'payment.advance_instruction' => 'Instrucțiuni text pentru plata avansului.',
            'payment_link' => 'Linkul către plata online (variantă plată).',
            'payment_advance_instruction' => 'Instrucțiunile pentru avans (variantă plată).',
            'payment_advance_required' => 'Indicator boolean dacă avansul este necesar.',
            'paymentcallout' => 'Caseta de plată pentru mesajele despre avans.',
            'payment_callout' => 'Caseta de plată pentru mesajele despre avans.',
            'payment_callout.title' => 'Titlul casetei de plată.',
            'payment_callout.description' => 'Descrierea casetei de plată.',
            'payment_callout.button_label' => 'Textul butonului din caseta de plată.',
            'payment_callout.button_url' => 'Linkul butonului din caseta de plată.',
            'payment_callout.button_background' => 'Culoarea de fundal a butonului din caseta de plată.',
            'payment_callout.button_color' => 'Culoarea textului din butonul casetei de plată.',
            'site' => 'Detalii despre brandul DaCars folosite în email.',
            'site.title' => 'Numele brandului afișat în email.',
            'site.url' => 'URL-ul de bază al site-ului.',
            'site.logo' => 'URL absolut către logo-ul brandului.',
            'site.logo_path' => 'Calea către logo-ul stocat.',
            'site.logo_max_height' => 'Înălțimea maximă permisă pentru logo (px).',
            'site.description' => 'Descrierea scurtă a brandului.',
            'site.email' => 'Emailul de contact afișat în footer.',
            'site.phone' => 'Numărul principal de contact.',
            'site.phone_link' => 'Linkul „tel:” către numărul principal.',
            'site.support_phone' => 'Numărul de suport 24/7.',
            'site.support_phone_link' => 'Linkul „tel:” către numărul de suport.',
            'site.address' => 'Adresa punctului de predare / ridicare.',
            'site.availability' => 'Programul de funcționare.',
            'site.menu_items' => 'Elementele de meniu afișate în antet sau footer.',
            'site.menu_items.[]' => 'Fiecare element de meniu configurat.',
            'site.menu_items.[].label' => 'Eticheta unui link de meniu.',
            'site.menu_items.[].url' => 'URL-ul unui link de meniu.',
            'site.footer_links' => 'Linkurile utile afișate în footer.',
            'site.footer_links.[]' => 'Fiecare link util din footer.',
            'site.footer_links.[].label' => 'Eticheta unui link din footer.',
            'site.footer_links.[].url' => 'URL-ul unui link din footer.',
            'site.social_links' => 'Profilurile sociale afișate în footer.',
            'site.social_links.[]' => 'Fiecare profil social configurat.',
            'site.social_links.[].label' => 'Numele profilului social.',
            'site.social_links.[].url' => 'URL-ul profilului social.',
            'site.social_links.[].image' => 'Pictograma utilizată pentru profilul social.',
            'site_email' => 'Emailul de contact (variantă plată).',
            'site_phone' => 'Numărul principal de telefon (variantă plată).',
            'site_phone_link' => 'Linkul „tel:” pentru numărul principal (variantă plată).',
            'site_support_phone' => 'Numărul de suport (variantă plată).',
            'site_support_phone_link' => 'Linkul „tel:” pentru suport (variantă plată).',
            'site_address' => 'Adresa de predare standard (variantă plată).',
            'site_availability' => 'Programul de lucru (variantă plată).',
            'siteemail' => 'Emailul de contact (alias camelCase).',
            'sitephone' => 'Numărul principal de telefon (alias camelCase).',
            'sitesupportphone' => 'Numărul de suport (alias camelCase).',
            'colors' => 'Paleta de culori disponibilă în email.',
            'colors.berkeley' => 'Culoarea navy folosită în temă.',
            'colors.jade' => 'Culoarea verde principală.',
            'colors.jade_light' => 'Culoarea verde deschis folosită pentru accente.',
            'colors.eefie' => 'Culoarea închisă pentru texte.',
            'colors_berkeley' => 'Culoarea navy (variantă plată).',
            'colors_jade' => 'Culoarea verde principală (variantă plată).',
            'colors_jade_light' => 'Culoarea verde deschis (variantă plată).',
            'colors_jadelight' => 'Culoarea verde deschis (variantă plată).',
            'colors_eefie' => 'Culoarea închisă pentru texte (variantă plată).',
            'links' => 'Colecție de link-uri utile generate automat.',
            'links.home' => 'URL-ul către pagina principală.',
            'links.fleet' => 'URL-ul către pagina cu flota auto.',
            'links.offers' => 'URL-ul către pagina de oferte.',
            'links.checkout' => 'URL-ul către pagina de rezervare.',
            'links.blog' => 'URL-ul către blog.',
            'links.calendar' => 'Linkul către evenimentul Google Calendar generat.',
            'links.contact_phone' => 'Link „tel:” către numărul principal.',
            'links.support_phone' => 'Link „tel:” către numărul de suport.',
            'links.contact_email' => 'Link „mailto:” către adresa de contact.',
            'hero' => 'Setările secțiunii hero din email.',
            'hero.icon_char' => 'Emoji-ul sau simbolul afișat în cercul din hero.',
            'hero.icon_background' => 'Culoarea de fundal a icon-ului din hero.',
            'hero.icon_color' => 'Culoarea icon-ului din hero.',
            'hero.title_html' => 'Titlul principal al emailului (poate conține HTML).',
            'hero.message_lines' => 'Liniile de text afișate sub titlul principal.',
            'hero.message_lines.[]' => 'Fiecare linie de mesaj din hero.',
            'hero.badge_label' => 'Textul insignei afișate sub hero.',
            'hero.badge_background' => 'Culoarea de fundal a insignei.',
            'hero.badge_color' => 'Culoarea textului din insignă.',
            'cta_buttons' => 'Lista butoanelor de acțiune configurate în template.',
            'cta_buttons.[]' => 'Fiecare buton de acțiune configurat.',
            'cta_buttons.[].label' => 'Textul afișat pe butonul CTA.',
            'cta_buttons.[].url' => 'Linkul deschis la clic pe butonul CTA.',
            'cta_buttons.[].variant' => 'Varianta stilistică a butonului CTA (primary/secondary).',
            'support' => 'Blocul cu informații de suport 24/7.',
            'support.title' => 'Titlul blocului de suport.',
            'support.subtitle' => 'Subtitlul blocului de suport.',
            'support.phone_label' => 'Numărul de telefon afișat în blocul de suport.',
            'support.phone_url' => 'Link „tel:” pentru blocul de suport.',
            'support.note' => 'Mesajul suplimentar afișat în blocul de suport.',
            'general_info_rows' => 'Tabela cu informații generale despre rezervare.',
            'general_info_rows.[]' => 'Fiecare rând din tabela de informații generale.',
            'general_info_rows.[].[]' => 'Una dintre coloanele unui rând de informații generale.',
            'general_info_rows.[].[].label' => 'Eticheta unei valori din tabela de informații generale.',
            'general_info_rows.[].[].value' => 'Valoarea formatată din tabela de informații generale.',
            'general_info_rows.[].[].raw' => 'Indică dacă valoarea conține HTML și nu trebuie scăpată.',
            'customer_info_rows' => 'Tabela cu detalii despre client.',
            'customer_info_rows.[]' => 'Fiecare rând din tabela cu detalii despre client.',
            'customer_info_rows.[].[]' => 'Una dintre coloanele unui rând cu detalii despre client.',
            'customer_info_rows.[].[].label' => 'Eticheta afișată în tabela cu detalii despre client.',
            'customer_info_rows.[].[].value' => 'Valoarea afișată în tabela cu detalii despre client.',
            'customer_info_rows.[].[].raw' => 'Indică dacă valoarea conține HTML în tabela cu detalii despre client.',
            'car_info_rows' => 'Tabela cu detalii despre mașină.',
            'car_info_rows.[]' => 'Fiecare rând din tabela cu detalii despre mașină.',
            'car_info_rows.[].[]' => 'Una dintre coloanele unui rând cu detalii despre mașină.',
            'car_info_rows.[].[].label' => 'Eticheta afișată în tabela cu detalii despre mașină.',
            'car_info_rows.[].[].value' => 'Valoarea afișată în tabela cu detalii despre mașină.',
            'car_info_rows.[].[].raw' => 'Indică dacă valoarea conține HTML în tabela cu detalii despre mașină.',
            'pricing_info_rows' => 'Tabela cu detalii de cost.',
            'pricing_info_rows.[]' => 'Fiecare rând din tabela cu detalii de cost.',
            'pricing_info_rows.[].[]' => 'Una dintre coloanele unui rând cu detalii de cost.',
            'pricing_info_rows.[].[].label' => 'Eticheta afișată în tabela cu detalii de cost.',
            'pricing_info_rows.[].[].value' => 'Valoarea afișată în tabela cu detalii de cost.',
            'pricing_info_rows.[].[].raw' => 'Indică dacă valoarea conține HTML în tabela cu detalii de cost.',
            'reservation_highlights' => 'Cardurile rezumat afișate sub hero.',
            'reservation_highlights.[]' => 'Fiecare card de highlight.',
            'reservation_highlights.[].title' => 'Titlul unui card de highlight.',
            'reservation_highlights.[].icon_char' => 'Emoji-ul sau icon-ul unui card de highlight.',
            'reservation_highlights.[].icon_background' => 'Culoarea de fundal a icon-ului din card.',
            'reservation_highlights.[].icon_color' => 'Culoarea icon-ului din card.',
            'reservation_highlights.[].lines' => 'Liniile de text afișate într-un card de highlight.',
            'reservation_highlights.[].lines.[]' => 'Fiecare linie de text dintr-un card de highlight.',
            'reservation_highlights.[].lines.[].text' => 'Textul unei linii din cardul de highlight.',
            'reservation_highlights.[].lines.[].raw' => 'Indică dacă linia conține HTML care nu trebuie scăpat.',
            'pricing_summary' => 'Rezumatul final al costurilor.',
            'pricing_summary.title' => 'Titlul rezumatului de costuri.',
            'pricing_summary.lines' => 'Liniile din rezumatul de costuri.',
            'pricing_summary.lines.[]' => 'Fiecare linie din rezumatul de costuri.',
            'pricing_summary.lines.[].label' => 'Eticheta unei linii din rezumat.',
            'pricing_summary.lines.[].value' => 'Valoarea formatată pentru linia din rezumat.',
            'pricing_summary.total_value' => 'Totalul afișat în rezumat.',
            'pricing_summary.note' => 'Notița afișată sub rezumatul de costuri.',
            'flight_information' => 'Cardul cu informații despre zbor.',
            'flight_information.icon_char' => 'Emoji-ul/icon-ul pentru cardul de zbor.',
            'flight_information.icon_background' => 'Culoarea de fundal a icon-ului de zbor.',
            'flight_information.icon_color' => 'Culoarea icon-ului de zbor.',
            'flight_information.title' => 'Titlul cardului cu informații despre zbor.',
            'flight_information.value' => 'Numărul de zbor afișat în card.',
            'important_steps_title' => 'Titlul secțiunii „Ce urmează?”.',
            'important_steps' => 'Lista cu pașii următori după rezervare.',
            'important_steps.[]' => 'Fiecare pas din secțiunea „Ce urmează?”.',
            'important_steps.[].number' => 'Numărul afișat pentru pas.',
            'important_steps.[].title' => 'Titlul pasului din secțiunea „Ce urmează?”.',
            'important_steps.[].description' => 'Descrierea pasului din secțiunea „Ce urmează?”.',
            'important_steps_width' => 'Procentul folosit pentru lățimea fiecărui pas.',
            'header' => 'HTML-ul complet randat pentru antetul emailului.',
            'footer' => 'HTML-ul complet randat pentru footerul emailului.',
            'footer_note' => 'Textul scurt afișat sub cardul principal.',
            'date_time' => 'Data și ora curentă afișată în antet.',
            'links.contact_phone' => 'Link „tel:” către numărul principal de contact.',
            'links.support_phone' => 'Link „tel:” către numărul de suport 24/7.',
            'links.contact_email' => 'Link „mailto:” către adresa de contact.',
            'deposit_waived' => 'Indică dacă depozitul a fost eliminat printr-o ofertă.',
            'deposit_waived_label' => 'Textul afișat pentru starea depozitului (eliminat sau solicitat).',
            'support_phone' => 'Numărul de suport afișat în blocul „Contactează-ne”.',
            'support_phone_link' => 'Link „tel:” pentru blocul „Contactează-ne”.',
        ];
    }

    protected function sampleBookingForPreview(): Booking
    {
        $start = CarbonImmutable::now('Europe/Bucharest')->addDays(3)->setTime(11, 0);
        $end = $start->addDays(4)->setTime(11, 0);

        $booking = new Booking([
            'booking_number' => '#123456',
            'customer_name' => 'Client Exemplu',
            'customer_email' => 'client@example.com',
            'customer_phone' => '+40 723 817 551',
            'customer_age' => 32,
            'car_name' => 'Dacia Duster',
            'price_per_day' => 49,
            'sub_total' => 196,
            'total_services' => 25,
            'advance_payment' => 100,
            'total' => 221,
            'coupon_amount' => 10,
            'wheel_prize_discount' => 15,
            'tax_amount' => 5,
            'currency_id' => 'EUR',
            'with_deposit' => true,
            'offers_discount' => 39.2,
            'deposit_waived' => true,
            'note' => 'Client preferă ridicarea din parcarea de scurtă durată.',
            'status' => Booking::ST_PENDING,
            'flight_number' => 'RO1234',
        ]);

        $booking->id = 123456;
        $booking->pickup_address = 'Aeroport Henri Coandă, Otopeni';
        $booking->return_address = 'Aeroport Henri Coandă, Otopeni';
        $booking->rental_start_date = $start;
        $booking->rental_end_date = $end;
        $booking->created_at = $start->subDay();
        $booking->updated_at = $start;

        $car = new Car([
            'name' => 'Dacia Duster',
            'license_plate' => 'B-123-XYZ',
            'deposit' => 300,
        ]);
        $car->setRelation('transmission', new CarTransmission(['name' => 'Automată']));
        $car->setRelation('fuel', new CarFuel(['name' => 'Benzină']));

        $booking->setRelation('car', $car);

        $services = collect([
            new Service(['name' => 'Scaun copil', 'price' => 5]),
            new Service(['name' => 'Asigurare extinsă', 'price' => 12]),
        ]);

        $booking->setRelation('services', $services);

        $booking->applied_offers = [
            [
                'id' => 12,
                'title' => 'Weekend fără garanție',
                'offer_type' => 'percentage_discount',
                'offer_value' => '20',
                'discount_label' => '-20% reducere',
                'discount_percent' => 20,
                'discount_amount_deposit' => 39.2,
                'discount_amount_casco' => 39.2,
                'discount_amount' => 39.2,
            ],
            [
                'id' => 18,
                'title' => 'Depozit eliminat',
                'offer_type' => 'deposit_waiver',
                'offer_value' => null,
                'discount_label' => 'Fără depozit',
                'deposit_waiver' => true,
                'discount_amount_deposit' => 0,
                'discount_amount_casco' => 0,
                'discount_amount' => 0,
            ],
            [
                'id' => 22,
                'title' => 'Upgrade SUV gratuit',
                'offer_type' => 'free_service_upgrade',
                'offer_value' => 'SUV Premium',
                'discount_label' => 'Upgrade gratuit',
                'included_service' => 'SUV Premium',
                'discount_amount_deposit' => 0,
                'discount_amount_casco' => 0,
                'discount_amount' => 0,
            ],
        ];

        return $booking;
    }

    protected function defaultSteps(): array
    {
        return [
            ['number' => '1', 'title' => 'La aterizare', 'description' => 'Sună-ne imediat ce ai ajuns la terminal.'],
            ['number' => '2', 'title' => 'Ne întâlnim în 5 minute', 'description' => 'Un coleg DaCars vine în zona stabilită pentru predarea mașinii.'],
            ['number' => '3', 'title' => 'Drum bun!', 'description' => 'Primești cheile și poți porni spre destinație fără griji.'],
        ];
    }

    protected function stepWidth(int $count): string
    {
        $count = max(1, $count);
        $percentage = 100 / $count;

        return number_format($percentage, 2).'%';
    }

    protected function toTwoColumnRows(array $items): array
    {
        $clean = array_values(array_filter($items));
        $chunks = array_chunk($clean, 2);

        return array_map(function ($chunk) {
            if (count($chunk) === 1) {
                $chunk[] = null;
            }

            return $chunk;
        }, $chunks);
    }

    protected function currentDateTime(): string
    {
        return now('Europe/Bucharest')->format('d.m.Y H:i');
    }

    protected function bookingNumber(Booking $booking): string
    {
        return $booking->booking_number ?: ('#'.str_pad((string) $booking->id, 6, '0', STR_PAD_LEFT));
    }

    protected function firstName(?string $name): string
    {
        $name = trim((string) $name);

        if ($name === '') {
            return '';
        }

        $parts = preg_split('/\s+/', $name);

        return (string) ($parts[0] ?? $name);
    }

    protected function rentalDays(?CarbonImmutable $start, ?CarbonImmutable $end): int
    {
        if (! $start || ! $end) {
            return 1;
        }

        $timezone = $start->getTimezone()?->getName() ?: config('app.timezone', 'Europe/Bucharest');

        $startDate = Carbon::parse($start->format('Y-m-d H:i:s'), $timezone);
        $endDate = Carbon::parse($end->format('Y-m-d H:i:s'), $timezone);

        $diff = $startDate->floatDiffInDays($endDate);
        $days = (int) ceil($diff);

        if ($days <= 0) {
            return 1;
        }

        return $days;
    }

    protected function siteConfig(): array
    {
        if ($this->cachedSiteConfig !== null) {
            return $this->cachedSiteConfig;
        }

        $config = $this->settings->resolvedSite();
        $url = $config['url'] ?: config('app.url');
        if (! $url) {
            $url = 'https://dacars.ro';
        }

        $logoPath = $config['logo_path'] ?? ($config['logo'] ?? null);
        $logoPath = $logoPath ?: 'images/logo-308x154.webp';

        $logoHeight = isset($config['logo_max_height']) ? (int) $config['logo_max_height'] : 62;
        if ($logoHeight <= 0) {
            $logoHeight = 62;
        }

        return $this->cachedSiteConfig = [
            'title' => $config['title'] ?: config('app.name', 'DaCars'),
            'url' => $url,
            'logo' => $this->assetUrl($logoPath, $url),
            'logo_path' => $logoPath,
            'logo_max_height' => $logoHeight,
            'description' => $config['description'] ?? '',
            'email' => $config['email'] ?? 'contact@dacars.ro',
            'phone' => $config['phone'] ?? '+40 723 817 551',
            'phone_link' => $config['phone_link'] ?? '+40723817551',
            'support_phone' => $config['support_phone'] ?? '+40 723 817 551',
            'support_phone_link' => $config['support_phone_link'] ?? '+40722123456',
            'address' => $config['address'] ?? '',
            'availability' => $config['availability'] ?? '',
            'menu_items' => $this->mapMenuItems($config['menu_items'] ?? [], $url),
            'footer_links' => $this->mapMenuItems($config['footer_links'] ?? [], $url),
            'social_links' => $this->mapSocialLinks($config['social_links'] ?? [], $url),
        ];
    }

    protected function defaultLinks(array $site): array
    {
        $baseUrl = $site['url'] ?? config('app.url');
        $phoneLink = isset($site['phone_link']) ? preg_replace('/\s+/', '', (string) $site['phone_link']) : '';
        $supportLink = isset($site['support_phone_link']) ? preg_replace('/\s+/', '', (string) $site['support_phone_link']) : '';

        return [
            'home' => $this->absoluteUrl('/', $baseUrl),
            'fleet' => $this->absoluteUrl('/cars', $baseUrl),
            'offers' => $this->absoluteUrl('/offers', $baseUrl),
            'checkout' => $this->absoluteUrl('/checkout', $baseUrl),
            'blog' => $this->absoluteUrl('/blog', $baseUrl),
            'calendar' => '',
            'contact_phone' => $phoneLink ? 'tel:'.$phoneLink : '',
            'support_phone' => $supportLink ? 'tel:'.$supportLink : '',
            'contact_email' => ! empty($site['email']) ? 'mailto:'.$site['email'] : '',
        ];
    }

    protected function siteTitle(): string
    {
        return $this->siteConfig()['title'];
    }

    protected function siteContact(string $key): string
    {
        $site = $this->siteConfig();

        return $site[$key] ?? '';
    }

    protected function mapMenuItems(array $items, string $baseUrl): array
    {
        $mapped = [];

        foreach ($items as $item) {
            $label = $item['label'] ?? ($item['name'] ?? null);
            $url = $item['url'] ?? null;

            if (! $label || ! $url) {
                continue;
            }

            $mapped[] = [
                'label' => $label,
                'url' => $this->absoluteUrl($url, $baseUrl),
            ];
        }

        return $mapped;
    }

    protected function assetUrl(string $path, ?string $base = null): string
    {
        if (Str::startsWith($path, ['http://', 'https://', 'data:'])) {
            return $path;
        }

        if (Str::startsWith($path, '//')) {
            return $path;
        }

        return $this->absoluteUrl($path, $base);
    }

    protected function mapSocialLinks(array $links, string $baseUrl): array
    {
        $mapped = [];

        foreach ($links as $link) {
            $label = $link['label'] ?? ($link['name'] ?? null);
            $url = $link['url'] ?? null;

            if (! $label || ! $url) {
                continue;
            }

            $item = [
                'label' => $label,
                'url' => $this->absoluteUrl($url, $baseUrl),
            ];

            if (! empty($link['image'])) {
                $item['image'] = $this->absoluteUrl($link['image'], $baseUrl);
            }

            $mapped[] = $item;
        }

        return $mapped;
    }

    protected function absoluteUrl(string $path, ?string $base = null): string
    {
        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }

        $base = $base ?: config('app.url');
        $base = rtrim((string) $base, '/');
        $path = '/'.ltrim($path, '/');

        return $base.$path;
    }

    protected function colors(): array
    {
        if ($this->cachedColors !== null) {
            return $this->cachedColors;
        }

        $resolved = $this->settings->resolvedColors();
        $defaults = config('mail-templates.colors');

        $colors = [
            'berkeley' => $resolved['berkeley'] ?? $defaults['berkeley'] ?? '#1A3661',
            'jade' => $resolved['jade'] ?? $defaults['jade'] ?? '#206442',
            'jadeLight' => $resolved['jadeLight'] ?? $defaults['jadeLight'] ?? '#38B275',
            'eefie' => $resolved['eefie'] ?? $defaults['eefie'] ?? '#191919',
        ];

        return $this->cachedColors = $colors;
    }

    protected function statusLabel(?string $status): string
    {
        return match ($status) {
            Booking::ST_RESERVED => 'Confirmată',
            Booking::ST_COMPLETED => 'Finalizată',
            Booking::ST_CANCELLED => 'Anulată',
            Booking::ST_WAITING_ADVANCE_PAYMENT => 'Așteaptă avans',
            default => 'În așteptare',
        };
    }

    protected function resolveCouponTotal(Booking $booking): float
    {
        return $this->appliedCouponDiscount($booking);
    }

    protected function appliedCouponDiscount(Booking $booking): float
    {
        $subTotal = max(0.0, (float) ($booking->sub_total ?? 0.0));
        $services = max(0.0, (float) ($booking->total_services ?? 0.0));
        $tax = max(0.0, (float) ($booking->tax_amount ?? 0.0));
        $offers = max(0.0, (float) ($booking->offers_discount ?? 0.0));
        $beforeWheel = max(0.0, (float) ($booking->total_before_wheel_prize ?? 0.0));
        $total = max(0.0, (float) ($booking->total ?? 0.0));

        $preDiscount = round_money($subTotal + $services + $tax);
        $postDiscount = round_money($beforeWheel > 0.0 ? $beforeWheel : $total);

        if ($postDiscount <= 0.0) {
            $aggregate = $this->aggregateCouponInputAmount($booking);
            $offers = round_money($offers);

            if ($offers > 0.0 && $aggregate > $offers) {
                $aggregate = round_money(max(0.0, $aggregate - $offers));
            }

            return $aggregate;
        }

        $discount = max(0.0, $preDiscount - $postDiscount);
        if ($discount <= 0.0) {
            return 0.0;
        }

        $offers = round_money($offers);
        if ($offers > 0.0 && $discount >= $offers) {
            $discount = round_money(max(0.0, $discount - $offers));
        }

        $aggregate = $this->aggregateCouponInputAmount($booking);
        if ($aggregate > 0.0 && $discount > $aggregate) {
            $discount = $aggregate;
        }

        return round_money($discount);
    }

    protected function aggregateCouponInputAmount(Booking $booking): float
    {
        $amount = (float) ($booking->coupon_amount ?? 0.0);

        if ($amount <= 0.0) {
            return 0.0;
        }
        $priceService = app(CarPriceService::class);

        if ($booking->coupon_type === 'per_day') {
            $timezone = config('app.timezone', 'Europe/Bucharest');
            $days = max(1, (int) $priceService->rentalDays($booking->rental_start_date, $booking->rental_end_date));

            return round_money($amount * $days);
        }

        return round_money($amount);
    }

    protected function formatMoney(float $amount, string $currency, bool $includeSign = false): string
    {
        $symbol = $this->currencySymbol($currency);
        $sign = '';
        if ($includeSign) {
            $sign = $amount > 0 ? '+' : ($amount < 0 ? '-' : '');
        } elseif ($amount < 0) {
            $sign = '-';
        }

        $absolute = abs($amount);
        $formatted = number_format($absolute, 2, ',', '.');

        if (in_array($symbol, ['€', '$', '£'], true)) {
            return $sign.$symbol.$formatted;
        }

        return trim($sign.$formatted.' '.$symbol);
    }

    protected function currencySymbol(string $currency): string
    {
        return match (strtoupper($currency)) {
            'EUR', '€' => '€',
            'USD', '$' => '$',
            'GBP', '£' => '£',
            'RON', 'LEI', 'LEU' => 'RON',
            default => strtoupper($currency),
        };
    }

    protected function calendarLink(Booking $booking): string
    {
        $url = $this->absoluteUrl('/');
        $title = rawurlencode('Rezervare DaCars '.$this->bookingNumber($booking));
        $start = $booking->rental_start_date ? CarbonImmutable::parse($booking->rental_start_date)->format('Ymd\THis\Z') : '';
        $end = $booking->rental_end_date ? CarbonImmutable::parse($booking->rental_end_date)->format('Ymd\THis\Z') : '';

        return "https://www.google.com/calendar/render?action=TEMPLATE&text={$title}&dates={$start}/{$end}&details=".rawurlencode($url);
    }

    protected function isValidEmail(?string $email): bool
    {
        return is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL);
    }

    protected function escape(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
