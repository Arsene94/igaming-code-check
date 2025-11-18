<?php

use App\Http\Controllers\Analytics\PredictiveAnalyticsController;
use App\Http\Controllers\API\Admin\ActivityController as AdminActivityController;
use App\Http\Controllers\API\Admin\ActivityLogController;
use App\Http\Controllers\API\Admin\AnalyticsEventController as AdminAnalyticsEventController;
use App\Http\Controllers\API\Admin\AnalyticsReportController as AdminAnalyticsReportController;
use App\Http\Controllers\API\Admin\Blog\BlogCategoryController as AdminBlogCategoryController;
use App\Http\Controllers\API\Admin\Blog\BlogPostController as AdminBlogPostController;
use App\Http\Controllers\API\Admin\Blog\BlogTagController as AdminBlogTagController;
use App\Http\Controllers\API\Admin\Blog\BlogTranslationController;
use App\Http\Controllers\API\Admin\BookingController as AdminBookingController;
use App\Http\Controllers\API\Admin\BookingExportController;
use App\Http\Controllers\API\Admin\CarCashflowController;
use App\Http\Controllers\API\Admin\CarController as AdminCarController;
use App\Http\Controllers\API\Admin\CarTranslationsController as AdminCarTranslationsController;
use App\Http\Controllers\API\Admin\DashboardController;
use App\Http\Controllers\API\Admin\DynamicPriceController;
use App\Http\Controllers\API\Admin\ExpenseController as AdminExpenseController;
use App\Http\Controllers\API\Admin\FaqCategoryController as AdminFaqCategoryController;
use App\Http\Controllers\API\Admin\FaqController as AdminFaqController;
use App\Http\Controllers\API\Admin\FaqTranslationController;
use App\Http\Controllers\API\Admin\MailBrandingSettingsController as AdminMailBrandingSettingsController;
use App\Http\Controllers\API\Admin\MailTemplateController as AdminMailTemplateController;
use App\Http\Controllers\API\Admin\MailTemplateTranslationController as AdminMailTemplateTranslationController;
use App\Http\Controllers\API\Admin\MetricsController;
use App\Http\Controllers\API\Admin\OfferController as AdminOfferController;
use App\Http\Controllers\API\Admin\PermissionController as AdminPermissionController;
use App\Http\Controllers\API\Admin\RoleController as AdminRoleController;
use App\Http\Controllers\API\Admin\ServiceReportController as AdminServiceReportController;
use App\Http\Controllers\API\Admin\TranslationController;
use App\Http\Controllers\API\Admin\UserController as AdminUserController;
use App\Http\Controllers\API\AnalyticsEventIngestionController;
// Admin auth (users)
use App\Http\Controllers\API\AuthController;
use App\Http\Controllers\API\BlogPostController as PublicBlogPostController;
use App\Http\Controllers\API\BookingController;
// Customer auth (separate guard)
use App\Http\Controllers\API\CarCategoryController;
use App\Http\Controllers\API\CarColorController;
// Domain controllers
use App\Http\Controllers\API\CarController;
use App\Http\Controllers\API\CarFuelController;
use App\Http\Controllers\API\CarMakeController;
use App\Http\Controllers\API\CarTransmissionController;
use App\Http\Controllers\API\CarTypeController;
use App\Http\Controllers\API\CouponController;
use App\Http\Controllers\API\CustomerAuthController;
use App\Http\Controllers\API\CustomerPasswordController;
use App\Http\Controllers\API\FaqCategoryController;
use App\Http\Controllers\API\FaqController;
use App\Http\Controllers\API\FinancialAnalyticsController;
use App\Http\Controllers\API\MarketingAnalyticsController;
use App\Http\Controllers\API\OfferController;
use App\Http\Controllers\API\OperationalAnalyticsController;
use App\Http\Controllers\API\PasswordController;
use App\Http\Controllers\API\PriceCalendarController;
use App\Http\Controllers\API\PriceController;
use App\Http\Controllers\API\ServiceController;
use App\Http\Controllers\API\TaxController;
use App\Http\Controllers\API\TrackSourceController;
use App\Http\Controllers\API\WheelOfFortuneController;
use App\Http\Controllers\API\WheelOfFortunePeriodController;
use App\Http\Controllers\API\WheelOfFortunePrizeController;
use Illuminate\Support\Facades\Route;

Route::pattern('lang', '[A-Za-z][A-Za-z0-9_-]*');

Route::post('analytics/events', [AnalyticsEventIngestionController::class, 'store'])
    ->name('analytics.events.store');

Route::post('track-source', [TrackSourceController::class, 'store'])
    ->name('track-source.store');

Route::prefix('analytics/operational')->group(function () {
    Route::get('overview', [OperationalAnalyticsController::class, 'overview'])
        ->name('analytics.operational.overview');
    Route::get('car/{id}', [OperationalAnalyticsController::class, 'carDetails'])
        ->whereNumber('id')
        ->name('analytics.operational.car');
    Route::get('top', [OperationalAnalyticsController::class, 'topCars'])
        ->name('analytics.operational.top');
});

Route::prefix('analytics/financial')->group(function () {
    Route::get('summary', [FinancialAnalyticsController::class, 'summary'])
        ->name('analytics.financial.summary');
    Route::get('car/{id}', [FinancialAnalyticsController::class, 'car'])
        ->whereNumber('id')
        ->name('analytics.financial.car');
    Route::get('categories', [FinancialAnalyticsController::class, 'categories'])
        ->name('analytics.financial.categories');
});

Route::prefix('analytics/marketing')->group(function () {
    Route::get('overview', [MarketingAnalyticsController::class, 'overview'])
        ->name('analytics.marketing.overview');
    Route::get('sources', [MarketingAnalyticsController::class, 'sources'])
        ->name('analytics.marketing.sources');
    Route::get('retention', [MarketingAnalyticsController::class, 'retention'])
        ->name('analytics.marketing.retention');
});

Route::prefix('analytics/predictive')->group(function () {
    Route::get('forecast', [PredictiveAnalyticsController::class, 'forecast'])
        ->name('analytics.predictive.forecast');
    Route::get('recommendations', [PredictiveAnalyticsController::class, 'recommendations'])
        ->name('analytics.predictive.recommendations');
    Route::get('context', [PredictiveAnalyticsController::class, 'context'])
        ->name('analytics.predictive.context');
});

// ---------- Public utility ----------
Route::post('password/forgot', [PasswordController::class, 'email'])->name('admin.password.email');
Route::post('password/reset', [PasswordController::class, 'reset'])->name('admin.password.reset');

// ---------- Wheel of Fortune (public) ----------
Route::get('wheel-of-fortunes/{lang?}', [WheelOfFortuneController::class, 'index'])
    ->name('wheel-of-fortunes.index');
Route::get('wheel-of-fortunes/{id}/{lang?}', [WheelOfFortuneController::class, 'show'])
    ->whereNumber('id')
    ->name('wheel-of-fortunes.show');
Route::post('wheel-of-fortunes', [WheelOfFortuneController::class, 'store'])
    ->name('wheel-of-fortunes.store');
Route::match(['put', 'patch'], 'wheel-of-fortunes/{id}', [WheelOfFortuneController::class, 'update'])
    ->name('wheel-of-fortunes.update');
Route::delete('wheel-of-fortunes/{id}', [WheelOfFortuneController::class, 'destroy'])
    ->name('wheel-of-fortunes.destroy');

Route::get('wheel-of-fortune-prizes', [WheelOfFortunePrizeController::class, 'index'])
    ->name('wheel-of-fortune-prizes.index');
Route::get('wheel-of-fortune-prizes/{id}', [WheelOfFortunePrizeController::class, 'show'])
    ->name('wheel-of-fortune-prizes.show');
Route::post('wheel-of-fortune-prizes', [WheelOfFortunePrizeController::class, 'store'])
    ->name('wheel-of-fortune-prizes.store');

Route::get('wheel-of-fortune-periods', [WheelOfFortunePeriodController::class, 'index'])
    ->name('wheel-of-fortune-periods.index');
Route::get('wheel-of-fortune-periods/{id}', [WheelOfFortunePeriodController::class, 'show'])
    ->name('wheel-of-fortune-periods.show');

Route::get('offers/{lang?}', [OfferController::class, 'index'])
    ->where('lang', '[A-Za-z][A-Za-z0-9_-]*')
    ->name('offers.index');

Route::get('faq-categories/{lang?}', [FaqCategoryController::class, 'index'])
    ->where('lang', '[A-Za-z][A-Za-z0-9_-]*')
    ->name('faq-categories.index');
Route::get('faq-categories/{id}/{lang?}', [FaqCategoryController::class, 'show'])
    ->whereNumber('id')
    ->name('faq-categories.show');

Route::get('faqs/{lang?}', [FaqController::class, 'index'])
    ->where('lang', '[A-Za-z][A-Za-z0-9_-]*')
    ->name('faqs.index');
Route::get('faqs/{id}/{lang?}', [FaqController::class, 'show'])
    ->whereNumber('id')
    ->name('faqs.show');

// ---------- Admin auth (users) ----------
Route::prefix('auth')->group(function () {
    Route::post('login', [AuthController::class, 'login']);
    Route::post('register', [AuthController::class, 'register']); // poți dezactiva în controller din config
    Route::post('password/forgot', [PasswordController::class, 'email']);
    Route::post('password/reset', [PasswordController::class, 'reset']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('auth/me', [AuthController::class, 'me']);
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::post('auth/logout-all', [AuthController::class, 'logoutAll']);

    Route::prefix('admin/analytics')->group(function () {
        Route::get('events', [AdminAnalyticsEventController::class, 'index'])
            ->middleware('permission:analytics_events.view');
        Route::get('events/{analyticsEvent}', [AdminAnalyticsEventController::class, 'show'])
            ->whereNumber('analyticsEvent')
            ->middleware('permission:analytics_events.view_detail');

        Route::prefix('reports')->group(function () {
            Route::get('summary', [AdminAnalyticsReportController::class, 'summary'])
                ->middleware('permission:analytics_reports.view_summary');
            Route::get('pages', [AdminAnalyticsReportController::class, 'pages'])
                ->middleware('permission:analytics_reports.view_pages');
            Route::get('countries', [AdminAnalyticsReportController::class, 'countries'])
                ->middleware('permission:analytics_reports.view_countries');
            Route::get('visitors', [AdminAnalyticsReportController::class, 'visitors'])
                ->middleware('permission:analytics_reports.view_visitors');
            Route::get('visitors/{visitorUuid}', [AdminAnalyticsReportController::class, 'visitor'])
                ->whereUuid('visitorUuid')
                ->middleware('permission:analytics_reports.view_visitors');
        });
    });

    Route::get('activities/weekly-summary', [AdminActivityController::class, 'weeklySummary'])
        ->middleware('permission:activities.view_summary');
    Route::post('activities/weekly-summary/dispatch', [AdminActivityController::class, 'dispatchWeeklySummary'])
        ->middleware('permission:activities.dispatch_summary');
    Route::post('activities/mark-paid', [AdminActivityController::class, 'markPaid'])
        ->middleware('permission:activities.mark_paid');
    Route::get('activities', [AdminActivityController::class, 'index'])
        ->middleware('permission:activities.view');
    Route::get('activities/{activity}', [AdminActivityController::class, 'show'])
        ->whereNumber('activity')
        ->middleware('permission:activities.view');
    Route::post('activities', [AdminActivityController::class, 'store'])
        ->middleware('permission:activities.create');
    Route::match(['put', 'patch'], 'activities/{activity}', [AdminActivityController::class, 'update'])
        ->whereNumber('activity')
        ->middleware('permission:activities.update');
    Route::delete('activities/{activity}', [AdminActivityController::class, 'destroy'])
        ->whereNumber('activity')
        ->middleware('permission:activities.delete');

    Route::get('activity-logs/actions', [ActivityLogController::class, 'actions'])
        ->middleware('permission:activity_logs.view');
    Route::get('activity-logs', [ActivityLogController::class, 'index'])
        ->middleware('permission:activity_logs.view');
    Route::post('activity-logs', [ActivityLogController::class, 'store'])
        ->middleware('permission:activity_logs.create');
    Route::delete('activity-logs/{activityLog}', [ActivityLogController::class, 'destroy'])
        ->middleware('permission:activity_logs.delete');

    Route::get('expenses', [AdminExpenseController::class, 'index'])
        ->middleware('permission:expenses.view');
    Route::get('expenses/{expense}', [AdminExpenseController::class, 'show'])
        ->middleware('permission:expenses.view');
    Route::post('expenses', [AdminExpenseController::class, 'store'])
        ->middleware('permission:expenses.create');
    Route::match(['put', 'patch'], 'expenses/{expense}', [AdminExpenseController::class, 'update'])
        ->middleware('permission:expenses.update');
    Route::delete('expenses/{expense}', [AdminExpenseController::class, 'destroy'])
        ->middleware('permission:expenses.delete');

    Route::get('car-cashflows', [CarCashflowController::class, 'index'])
        ->middleware('permission:car_cashflows.view');
    Route::get('car-cashflows/{cashflow}', [CarCashflowController::class, 'show'])
        ->whereNumber('cashflow')
        ->middleware('permission:car_cashflows.view');
    Route::post('car-cashflows', [CarCashflowController::class, 'store'])
        ->middleware('permission:car_cashflows.create');
    Route::match(['put', 'patch'], 'car-cashflows/{cashflow}', [CarCashflowController::class, 'update'])
        ->whereNumber('cashflow')
        ->middleware('permission:car_cashflows.update');
    Route::delete('car-cashflows/{cashflow}', [CarCashflowController::class, 'destroy'])
        ->whereNumber('cashflow')
        ->middleware('permission:car_cashflows.delete');

    Route::get('service-reports', [AdminServiceReportController::class, 'index'])
        ->middleware('permission:service_reports.view');
    Route::get('service-reports/{serviceReport}', [AdminServiceReportController::class, 'show'])
        ->middleware('permission:service_reports.view');
    Route::post('service-reports', [AdminServiceReportController::class, 'store'])
        ->middleware('permission:service_reports.create');
    Route::match(['put', 'patch'], 'service-reports/{serviceReport}', [AdminServiceReportController::class, 'update'])
        ->middleware('permission:service_reports.update');
    Route::delete('service-reports/{serviceReport}', [AdminServiceReportController::class, 'destroy'])
        ->middleware('permission:service_reports.delete');

    Route::get('mail-branding-settings', [AdminMailBrandingSettingsController::class, 'show'])
        ->middleware('permission:mail_branding.view');
    Route::put('mail-branding-settings', [AdminMailBrandingSettingsController::class, 'update'])
        ->middleware('permission:mail_branding.update');

    Route::get('mail-templates', [AdminMailTemplateController::class, 'index'])
        ->middleware('permission:mail_templates.view');
    Route::get('mail-templates/{template}', [AdminMailTemplateController::class, 'show'])
        ->where('template', '[A-Za-z0-9_.-]+')
        ->middleware('permission:mail_templates.view');
    Route::put('mail-templates/{template}', [AdminMailTemplateController::class, 'update'])
        ->where('template', '[A-Za-z0-9_.-]+')
        ->middleware('permission:mail_templates.update');
    Route::get('mail-templates/{template}/translations', [AdminMailTemplateTranslationController::class, 'index'])
        ->where('template', '[A-Za-z0-9_.-]+')
        ->middleware('permission:mail_templates.view_translations');
    Route::put('mail-templates/{template}/translations/{lang}', [AdminMailTemplateTranslationController::class, 'upsert'])
        ->where(['template' => '[A-Za-z0-9_.-]+', 'lang' => '[A-Za-z0-9_-]+'])
        ->middleware('permission:mail_templates.update_translations');
    Route::delete('mail-templates/{template}/translations/{lang}', [AdminMailTemplateTranslationController::class, 'destroy'])
        ->where(['template' => '[A-Za-z0-9_.-]+', 'lang' => '[A-Za-z0-9_-]+'])
        ->middleware('permission:mail_templates.delete_translations');
    Route::post('mail-templates/{template}/attachments', [AdminMailTemplateController::class, 'storeAttachment'])
        ->where('template', '[A-Za-z0-9_.-]+')
        ->middleware('permission:mail_templates.add_attachment');
    Route::delete('mail-templates/{template}/attachments/{attachment}', [AdminMailTemplateController::class, 'destroyAttachment'])
        ->where(['template' => '[A-Za-z0-9_.-]+', 'attachment' => '[A-Za-z0-9-]+'])
        ->middleware('permission:mail_templates.delete_attachment');

    Route::match(['put', 'patch'], 'wheel-of-fortune-prizes/{id}', [WheelOfFortunePrizeController::class, 'update'])
        ->name('wheel-of-fortune-prizes.update')
        ->middleware('permission:wheel_of_fortune_prizes.update');
    Route::delete('wheel-of-fortune-prizes/{id}', [WheelOfFortunePrizeController::class, 'destroy'])
        ->name('wheel-of-fortune-prizes.destroy')
        ->middleware('permission:wheel_of_fortune_prizes.delete');

    Route::post('wheel-of-fortune-periods', [WheelOfFortunePeriodController::class, 'store'])
        ->name('wheel-of-fortune-periods.store')
        ->middleware('permission:wheel_of_fortune_periods.create');
    Route::match(['put', 'patch'], 'wheel-of-fortune-periods/{id}', [WheelOfFortunePeriodController::class, 'update'])
        ->name('wheel-of-fortune-periods.update')
        ->middleware('permission:wheel_of_fortune_periods.update');
    Route::delete('wheel-of-fortune-periods/{id}', [WheelOfFortunePeriodController::class, 'destroy'])
        ->name('wheel-of-fortune-periods.destroy')
        ->middleware('permission:wheel_of_fortune_periods.delete');

    Route::get('offers/{id}/translations', [OfferController::class, 'listTranslations'])
        ->whereNumber('id')
        ->middleware('permission:offers.view_translations');
    Route::put('offers/{id}/translations/{lang}', [OfferController::class, 'upsertTranslation'])
        ->whereNumber('id')
        ->middleware('permission:offers.update_translations');
    Route::delete('offers/{id}/translations/{lang}', [OfferController::class, 'deleteTranslation'])
        ->whereNumber('id')
        ->middleware('permission:offers.delete_translations');
    Route::post('offers', [OfferController::class, 'store'])
        ->name('offers.store')
        ->middleware('permission:offers.create');
    Route::get('offers/{id}/{lang?}', [OfferController::class, 'show'])
        ->whereNumber('id')
        ->where('lang', '(?!(?:translations)$)[A-Za-z][A-Za-z0-9_-]*')
        ->name('offers.show')
        ->middleware('permission:offers.view');
    Route::match(['put', 'patch'], 'offers/{id}', [OfferController::class, 'update'])
        ->name('offers.update')
        ->middleware('permission:offers.update');
    Route::delete('offers/{id}', [OfferController::class, 'destroy'])
        ->name('offers.destroy')
        ->middleware('permission:offers.delete');
    Route::get('wheel-of-fortunes/{id}/translations', [WheelOfFortuneController::class, 'listTranslations'])
        ->middleware('permission:wheel_of_fortunes.view_translations');
    Route::put('wheel-of-fortunes/{id}/translations/{lang}', [WheelOfFortuneController::class, 'upsertTranslation'])
        ->middleware('permission:wheel_of_fortunes.update_translations');
    Route::delete('wheel-of-fortunes/{id}/translations/{lang}', [WheelOfFortuneController::class, 'deleteTranslation'])
        ->middleware('permission:wheel_of_fortunes.delete_translations');

    Route::post('cars/generate-missing-content', [AdminCarController::class, 'generateMissingContent'])
        ->middleware('permission:cars.generate_content')
        ->name('cars.generate_content');

    Route::get('cars/generate-missing-content/status/{job}', [AdminCarController::class, 'generateMissingContentStatus'])
        ->where('job', '[A-Fa-f0-9-]+')
        ->middleware('permission:cars.generate_content')
        ->name('cars.generate_content.status');

    Route::get('admin/cars/expiring-documents', [AdminCarController::class, 'expiringDocuments'])
        ->middleware('permission:cars.view');

    Route::get('translate/all/{lang}', [TranslationController::class, 'translateAll'])
        ->where('lang', '[A-Za-z0-9_-]+')
        ->middleware('permission:translations.run_all')
        ->name('translations.run');

    Route::get('translate/all/{lang}/status/{job}', [TranslationController::class, 'status'])
        ->where(['lang' => '[A-Za-z0-9_-]+', 'job' => '[A-Fa-f0-9-]+'])
        ->middleware('permission:translations.run_all')
        ->name('translations.status');

    Route::get('widgets/activity/{period?}', [DashboardController::class, 'getWidgetActivity'])
        ->whereIn('period', ['azi', 'maine', '2zile', '3zile', '4zile', '5zile', 'today', 'tomorrow', '2days', '3days', '4days', '5days'])
        ->middleware('permission:dashboard.view_widget_activity');
    Route::prefix('admin/metrics')->group(function () {
        Route::get('bookings-today', [MetricsController::class, 'bookingsToday'])
            ->middleware('permission:metrics.view_bookings_today');
        Route::get('cars-total', [MetricsController::class, 'carsTotal'])
            ->middleware('permission:metrics.view_cars_total');
        Route::get('bookings-total', [MetricsController::class, 'bookingsTotal'])
            ->middleware('permission:metrics.view_bookings_total');
    });

    Route::prefix('admin/reports')->group(function () {
        Route::get('overview', [MetricsController::class, 'reportsOverview'])
            ->middleware('permission:reports.view_overview');
        Route::get('weekly', [MetricsController::class, 'reportsWeekly'])
            ->middleware('permission:reports.view_weekly');
        Route::get('monthly', [MetricsController::class, 'reportsMonthly'])
            ->middleware('permission:reports.view_monthly');
        Route::get('monthly/cars', [MetricsController::class, 'reportsMonthlyCars'])
            ->middleware('permission:reports.view_monthly');
        Route::get('quarterly', [MetricsController::class, 'reportsQuarterly'])
            ->middleware('permission:reports.view_quarterly');
        Route::get('annual', [MetricsController::class, 'reportsAnnual'])
            ->middleware('permission:reports.view_annual');
    });

    Route::get('admin/bookings/export', BookingExportController::class)
        ->middleware('permission:bookings.export')
        ->name('admin.bookings.export');

    Route::post('admin/bookings', [AdminBookingController::class, 'store'])
        ->middleware('permission:bookings.create');
    Route::post('bookings/contract/{booking?}', [AdminBookingController::class, 'generateContract'])
        ->middleware('permission:bookings.generate_contract');
    Route::post('bookings/store-contract', [AdminBookingController::class, 'storeAndGenerateContract'])
        ->middleware('permission:bookings.store_contract');
    Route::post('/bookings/{booking}/extend', [AdminBookingController::class, 'extend'])
        ->middleware('permission:bookings.extend');
    Route::put('/bookings/{booking}/update-date', [AdminBookingController::class, 'updateDate'])
        ->middleware('permission:bookings.update_date');
    Route::put('/bookings/{booking}', [AdminBookingController::class, 'update'])
        ->middleware('permission:bookings.update');
    Route::delete('/bookings/{booking}/services/{service}', [AdminBookingController::class, 'detachService'])
        ->middleware('permission:bookings.update');

    Route::post('/customers/get/byphone', [AdminBookingController::class, 'getCustomerByPhone'])
        ->middleware('permission:customers.search_by_phone');

    // Users
    Route::get('/users', [AdminUserController::class, 'index'])
        ->middleware('permission:users.view');
    Route::post('/users', [AdminUserController::class, 'store'])
        ->middleware('permission:users.create');
    Route::get('/users/{user}', [AdminUserController::class, 'show'])
        ->middleware('permission:users.view');
    Route::put('/users/{user}', [AdminUserController::class, 'update'])
        ->middleware('permission:users.update');
    Route::delete('/users/{user}', [AdminUserController::class, 'destroy'])
        ->middleware('permission:users.delete');
    Route::post('/users/{user}/super', [AdminUserController::class, 'makeSuper'])
        ->middleware('permission:users.grant_super');
    Route::delete('/users/{user}/super', [AdminUserController::class, 'removeSuper'])
        ->middleware('permission:users.revoke_super');

    // Roles & permissions
    Route::get('/roles', [AdminRoleController::class, 'index'])
        ->middleware('permission:roles.view');
    Route::post('/roles', [AdminRoleController::class, 'store'])
        ->middleware('permission:roles.create');
    Route::put('/roles/{role}', [AdminRoleController::class, 'update'])
        ->middleware('permission:roles.update');
    Route::delete('/roles/{role}', [AdminRoleController::class, 'destroy'])
        ->middleware('permission:roles.delete');

    Route::get('/permissions/grouped', [AdminPermissionController::class, 'grouped'])
        ->middleware('permission:permissions.view');

    Route::get('/permissions', [AdminPermissionController::class, 'index'])
        ->middleware('permission:permissions.view');
});

// ---------- Customer auth ----------
Route::prefix('customer')->group(function () {
    Route::post('register', [CustomerAuthController::class, 'register']);
    Route::post('login', [CustomerAuthController::class, 'login']);
    Route::post('password/forgot', [CustomerPasswordController::class, 'sendLink']);
    Route::post('password/reset', [CustomerPasswordController::class, 'reset']);
    Route::post('verify', [CustomerAuthController::class, 'verify']); // optional
});

// Protected customer-only area (Sanctum token issued to customers)
Route::middleware(['auth:sanctum', 'customer'])->prefix('customer')->group(function () {
    Route::get('me', [CustomerAuthController::class, 'me']);
    Route::post('logout', [CustomerAuthController::class, 'logout']);
    Route::post('logout-all', [CustomerAuthController::class, 'logoutAll']);
});

// ---------- Bookings ----------
Route::prefix('bookings')->group(function () {
    Route::get('/', [BookingController::class, 'index']);
    Route::get('/{booking}', [BookingController::class, 'show']);
    Route::post('/availability/check', [BookingController::class, 'availability']);
    Route::post('/quote', [BookingController::class, 'quote']);
    Route::post('/', [BookingController::class, 'store']);

    // only authenticated customers can create/manage their own bookings
    Route::middleware(['auth:sanctum'])->group(function () {
        Route::patch('/{booking}/cancel', [BookingController::class, 'cancel']);
        Route::delete('/{booking}', [BookingController::class, 'destroy']);
    });
});

// ---------- Cars (public read) ----------
Route::get('cars/{lang?}', [CarController::class, 'index']);
Route::get('cars/{id}/{lang?}', [CarController::class, 'show'])
    ->whereNumber('id')
    ->where('lang', '(?!(?:info-for-booking|availability)$)[A-Za-z][A-Za-z0-9_-]*');
Route::get('cars/{id}/info-for-booking/{lang?}', [CarController::class, 'infoForBooking'])
    ->whereNumber('id');
Route::get('cars/{id}/availability/{lang?}', [CarController::class, 'availability'])
    ->whereNumber('id');
// optional: record a view (if you keep dacars_car_views table)
Route::post('cars/{id}/view', [CarController::class, 'pingView'])->middleware('throttle:120,1');

// ---------- Lookups (public read) ----------
Route::get('car-makes/{lang?}', [CarMakeController::class, 'index']);
Route::get('car-makes/{id}/{lang?}', [CarMakeController::class, 'show'])
    ->whereNumber('id');

Route::get('car-types/{lang?}', [CarTypeController::class, 'index']);
Route::get('car-types/{id}/{lang?}', [CarTypeController::class, 'show'])
    ->whereNumber('id');

Route::get('car-transmissions/{lang?}', [CarTransmissionController::class, 'index']);
Route::get('car-transmissions/{id}/{lang?}', [CarTransmissionController::class, 'show'])
    ->whereNumber('id');

Route::get('car-fuels/{lang?}', [CarFuelController::class, 'index']);
Route::get('car-fuels/{id}/{lang?}', [CarFuelController::class, 'show'])
    ->whereNumber('id');

Route::get('car-categories/{lang?}', [CarCategoryController::class, 'index']);
Route::get('car-categories/{id}/{lang?}', [CarCategoryController::class, 'show'])
    ->whereNumber('id');

Route::get('car-colors/{lang?}', [CarColorController::class, 'index']);
Route::get('car-colors/{id}/{lang?}', [CarColorController::class, 'show'])
    ->whereNumber('id');

Route::get('services/{lang?}', [ServiceController::class, 'index']);
Route::get('services/{id}/{lang?}', [ServiceController::class, 'show'])
    ->whereNumber('id');

Route::get('taxes/{lang?}', [TaxController::class, 'index']);
Route::get('taxes/{id}/{lang?}', [TaxController::class, 'show'])
    ->whereNumber('id');

Route::get('prices', [PriceController::class, 'index']);
Route::get('prices/{id}', [PriceController::class, 'show']);

// Coupons
Route::get('coupons/validate', [CouponController::class, 'validateCode'])
    ->middleware('throttle:60,1');
Route::post('coupons/validate', [CouponController::class, 'applyToCar'])
    ->middleware('throttle:60,1');
Route::get('coupons', [CouponController::class, 'index']);
Route::get('coupons/{id}', [CouponController::class, 'show']);

// ---------- Blog (public read) ----------
Route::get('blog-categories', [AdminBlogCategoryController::class, 'index']);
Route::get('blog-categories/{id}', [AdminBlogCategoryController::class, 'show']);

Route::get('blog-tags', [AdminBlogTagController::class, 'index']);
Route::get('blog-tags/{id}', [AdminBlogTagController::class, 'show']);

Route::get('blog-posts/{id}/{lang?}', [PublicBlogPostController::class, 'show'])
    ->whereNumber('id')
    ->where('lang', '[A-Za-z][A-Za-z0-9_-]*')
    ->name('blog-posts.show');
Route::get('blog-posts/{lang?}', [PublicBlogPostController::class, 'index'])
    ->where('lang', '[A-Za-z][A-Za-z0-9_-]*')
    ->name('blog-posts.index');

// ---------- Admin-only: CRUD + translations + pivots ----------
Route::middleware(['auth:sanctum'])->group(function () {

    // Cars CRUD + pivots
    Route::post('cars', [AdminCarController::class, 'store'])
        ->name('cars.store')
        ->middleware('permission:cars.create');
    Route::match(['put', 'patch'], 'cars/{id}', [AdminCarController::class, 'update'])
        ->name('cars.update')
        ->middleware('permission:cars.update');
    Route::delete('cars/{id}', [AdminCarController::class, 'destroy'])
        ->name('cars.destroy')
        ->middleware('permission:cars.delete');
    Route::post('cars/{id}/sync-categories', [AdminCarController::class, 'syncCategories'])
        ->middleware('permission:cars.sync_categories');
    Route::post('cars/{id}/sync-colors', [AdminCarController::class, 'syncColors'])
        ->middleware('permission:cars.sync_colors');

    // Car translations (read-only listing for now)
    Route::get('cars/{id}/translations', [AdminCarTranslationsController::class, 'index'])
        ->name('cars.translations.index')
        ->middleware('permission:cars.view_translations');

    // Makes
    Route::post('car-makes', [CarMakeController::class, 'store'])
        ->name('car-makes.store')
        ->middleware('permission:car_makes.create');
    Route::match(['put', 'patch'], 'car-makes/{id}', [CarMakeController::class, 'update'])
        ->name('car-makes.update')
        ->middleware('permission:car_makes.update');
    Route::delete('car-makes/{id}', [CarMakeController::class, 'destroy'])
        ->name('car-makes.destroy')
        ->middleware('permission:car_makes.delete');
    Route::get('car-makes/{id}/translations', [CarMakeController::class, 'listTranslations'])
        ->middleware('permission:car_makes.view_translations');
    Route::put('car-makes/{id}/translations/{lang}', [CarMakeController::class, 'upsertTranslation'])
        ->middleware('permission:car_makes.update_translations');
    Route::delete('car-makes/{id}/translations/{lang}', [CarMakeController::class, 'deleteTranslation'])
        ->middleware('permission:car_makes.delete_translations');

    // Types
    Route::post('car-types', [CarTypeController::class, 'store'])
        ->name('car-types.store')
        ->middleware('permission:car_types.create');
    Route::match(['put', 'patch'], 'car-types/{id}', [CarTypeController::class, 'update'])
        ->name('car-types.update')
        ->middleware('permission:car_types.update');
    Route::delete('car-types/{id}', [CarTypeController::class, 'destroy'])
        ->name('car-types.destroy')
        ->middleware('permission:car_types.delete');
    Route::get('car-types/{id}/translations', [CarTypeController::class, 'listTranslations'])
        ->middleware('permission:car_types.view_translations');
    Route::put('car-types/{id}/translations/{lang}', [CarTypeController::class, 'upsertTranslation'])
        ->middleware('permission:car_types.update_translations');
    Route::delete('car-types/{id}/translations/{lang}', [CarTypeController::class, 'deleteTranslation'])
        ->middleware('permission:car_types.delete_translations');

    // Transmissions
    Route::post('car-transmissions', [CarTransmissionController::class, 'store'])
        ->name('car-transmissions.store')
        ->middleware('permission:car_transmissions.create');
    Route::match(['put', 'patch'], 'car-transmissions/{id}', [CarTransmissionController::class, 'update'])
        ->name('car-transmissions.update')
        ->middleware('permission:car_transmissions.update');
    Route::delete('car-transmissions/{id}', [CarTransmissionController::class, 'destroy'])
        ->name('car-transmissions.destroy')
        ->middleware('permission:car_transmissions.delete');
    Route::get('car-transmissions/{id}/translations', [CarTransmissionController::class, 'listTranslations'])
        ->middleware('permission:car_transmissions.view_translations');
    Route::put('car-transmissions/{id}/translations/{lang}', [CarTransmissionController::class, 'upsertTranslation'])
        ->middleware('permission:car_transmissions.update_translations');
    Route::delete('car-transmissions/{id}/translations/{lang}', [CarTransmissionController::class, 'deleteTranslation'])
        ->middleware('permission:car_transmissions.delete_translations');

    // Fuels
    Route::post('car-fuels', [CarFuelController::class, 'store'])
        ->name('car-fuels.store')
        ->middleware('permission:car_fuels.create');
    Route::match(['put', 'patch'], 'car-fuels/{id}', [CarFuelController::class, 'update'])
        ->name('car-fuels.update')
        ->middleware('permission:car_fuels.update');
    Route::delete('car-fuels/{id}', [CarFuelController::class, 'destroy'])
        ->name('car-fuels.destroy')
        ->middleware('permission:car_fuels.delete');
    Route::get('car-fuels/{id}/translations', [CarFuelController::class, 'listTranslations'])
        ->middleware('permission:car_fuels.view_translations');
    Route::put('car-fuels/{id}/translations/{lang}', [CarFuelController::class, 'upsertTranslation'])
        ->middleware('permission:car_fuels.update_translations');
    Route::delete('car-fuels/{id}/translations/{lang}', [CarFuelController::class, 'deleteTranslation'])
        ->middleware('permission:car_fuels.delete_translations');

    // Categories
    Route::post('car-categories', [CarCategoryController::class, 'store'])
        ->name('car-categories.store')
        ->middleware('permission:car_categories.create');
    Route::match(['put', 'patch'], 'car-categories/{id}', [CarCategoryController::class, 'update'])
        ->name('car-categories.update')
        ->middleware('permission:car_categories.update');
    Route::delete('car-categories/{id}', [CarCategoryController::class, 'destroy'])
        ->name('car-categories.destroy')
        ->middleware('permission:car_categories.delete');
    Route::get('car-categories/{id}/translations', [CarCategoryController::class, 'listTranslations'])
        ->middleware('permission:car_categories.view_translations');
    Route::put('car-categories/{id}/translations/{lang}', [CarCategoryController::class, 'upsertTranslation'])
        ->middleware('permission:car_categories.update_translations');
    Route::delete('car-categories/{id}/translations/{lang}', [CarCategoryController::class, 'deleteTranslation'])
        ->middleware('permission:car_categories.delete_translations');

    // Colors
    Route::post('car-colors', [CarColorController::class, 'store'])
        ->name('car-colors.store')
        ->middleware('permission:car_colors.create');
    Route::match(['put', 'patch'], 'car-colors/{id}', [CarColorController::class, 'update'])
        ->name('car-colors.update')
        ->middleware('permission:car_colors.update');
    Route::delete('car-colors/{id}', [CarColorController::class, 'destroy'])
        ->name('car-colors.destroy')
        ->middleware('permission:car_colors.delete');
    Route::get('car-colors/{id}/translations', [CarColorController::class, 'listTranslations'])
        ->middleware('permission:car_colors.view_translations');
    Route::put('car-colors/{id}/translations/{lang}', [CarColorController::class, 'upsertTranslation'])
        ->middleware('permission:car_colors.update_translations');
    Route::delete('car-colors/{id}/translations/{lang}', [CarColorController::class, 'deleteTranslation'])
        ->middleware('permission:car_colors.delete_translations');

    // Services
    Route::post('services', [ServiceController::class, 'store'])
        ->name('services.store')
        ->middleware('permission:services.create');
    Route::match(['put', 'patch'], 'services/{id}', [ServiceController::class, 'update'])
        ->name('services.update')
        ->middleware('permission:services.update');
    Route::delete('services/{id}', [ServiceController::class, 'destroy'])
        ->name('services.destroy')
        ->middleware('permission:services.delete');
    Route::get('services/{id}/translations', [ServiceController::class, 'listTranslations'])
        ->middleware('permission:services.view_translations');
    Route::put('services/{id}/translations/{lang}', [ServiceController::class, 'upsertTranslation'])
        ->middleware('permission:services.update_translations');
    Route::delete('services/{id}/translations/{lang}', [ServiceController::class, 'deleteTranslation'])
        ->middleware('permission:services.delete_translations');

    // FAQ categories
    Route::post('faq-categories', [FaqCategoryController::class, 'store'])
        ->name('faq-categories.store')
        ->middleware('permission:faq_categories.create');
    Route::match(['put', 'patch'], 'faq-categories/{id}', [FaqCategoryController::class, 'update'])
        ->name('faq-categories.update')
        ->middleware('permission:faq_categories.update');
    Route::delete('faq-categories/{id}', [FaqCategoryController::class, 'destroy'])
        ->name('faq-categories.destroy')
        ->middleware('permission:faq_categories.delete');
    Route::get('faq-categories/{id}/translations', [FaqCategoryController::class, 'listTranslations'])
        ->middleware('permission:faq_categories.view_translations');
    Route::put('faq-categories/{id}/translations/{lang}', [FaqCategoryController::class, 'upsertTranslation'])
        ->middleware('permission:faq_categories.update_translations');
    Route::delete('faq-categories/{id}/translations/{lang}', [FaqCategoryController::class, 'deleteTranslation'])
        ->middleware('permission:faq_categories.delete_translations');

    // FAQs
    Route::post('faqs', [FaqController::class, 'store'])
        ->name('faqs.store')
        ->middleware('permission:faqs.create');
    Route::match(['put', 'patch'], 'faqs/{id}', [FaqController::class, 'update'])
        ->name('faqs.update')
        ->middleware('permission:faqs.update');
    Route::delete('faqs/{id}', [FaqController::class, 'destroy'])
        ->name('faqs.destroy')
        ->middleware('permission:faqs.delete');
    Route::get('faqs/{id}/translations', [FaqController::class, 'listTranslations'])
        ->middleware('permission:faqs.view_translations');
    Route::put('faqs/{id}/translations/{lang}', [FaqController::class, 'upsertTranslation'])
        ->middleware('permission:faqs.update_translations');
    Route::delete('faqs/{id}/translations/{lang}', [FaqController::class, 'deleteTranslation'])
        ->middleware('permission:faqs.delete_translations');
    Route::post('faqs/translate/batch', [FaqTranslationController::class, 'translate'])
        ->middleware('permission:faqs.translate')
        ->name('faqs.translations.translate');
    Route::get('faqs/translate/batch/{job}', [FaqTranslationController::class, 'status'])
        ->middleware('permission:faqs.translate')
        ->name('faqs.translations.status');

    // Taxes
    Route::post('taxes', [TaxController::class, 'store'])
        ->name('taxes.store')
        ->middleware('permission:taxes.create');
    Route::match(['put', 'patch'], 'taxes/{id}', [TaxController::class, 'update'])
        ->name('taxes.update')
        ->middleware('permission:taxes.update');
    Route::delete('taxes/{id}', [TaxController::class, 'destroy'])
        ->name('taxes.destroy')
        ->middleware('permission:taxes.delete');
    Route::get('taxes/{id}/translations', [TaxController::class, 'listTranslations'])
        ->middleware('permission:taxes.view_translations');
    Route::put('taxes/{id}/translations/{lang}', [TaxController::class, 'upsertTranslation'])
        ->middleware('permission:taxes.update_translations');
    Route::delete('taxes/{id}/translations/{lang}', [TaxController::class, 'deleteTranslation'])
        ->middleware('permission:taxes.delete_translations');

    // Prices
    Route::post('prices', [PriceController::class, 'store'])
        ->name('prices.store')
        ->middleware('permission:prices.create');
    Route::match(['put', 'patch'], 'prices/{id}', [PriceController::class, 'update'])
        ->name('prices.update')
        ->middleware('permission:prices.update');
    Route::delete('prices/{id}', [PriceController::class, 'destroy'])
        ->name('prices.destroy')
        ->middleware('permission:prices.delete');

    // Price calendar
    Route::get('price-calendar', [PriceCalendarController::class, 'index'])
        ->name('price-calendar.index')
        ->middleware('permission:price_calendars.view');
    Route::get('price-calendar/{id}', [PriceCalendarController::class, 'show'])
        ->name('price-calendar.show')
        ->whereNumber('id')
        ->middleware('permission:price_calendars.view');
    Route::post('price-calendar', [PriceCalendarController::class, 'store'])
        ->name('price-calendar.store')
        ->middleware('permission:price_calendars.create');
    Route::match(['put', 'patch'], 'price-calendar/{id}', [PriceCalendarController::class, 'update'])
        ->name('price-calendar.update')
        ->whereNumber('id')
        ->middleware('permission:price_calendars.update');
    Route::delete('price-calendar/{id}', [PriceCalendarController::class, 'destroy'])
        ->name('price-calendar.destroy')
        ->whereNumber('id')
        ->middleware('permission:price_calendars.delete');

    // Coupons
    Route::post('coupons', [CouponController::class, 'store'])
        ->name('coupons.store')
        ->middleware('permission:coupons.create');
    Route::match(['put', 'patch'], 'coupons/{id}', [CouponController::class, 'update'])
        ->name('coupons.update')
        ->middleware('permission:coupons.update');
    Route::delete('coupons/{id}', [CouponController::class, 'destroy'])
        ->name('coupons.destroy')
        ->middleware('permission:coupons.delete');

    // Blog management
    Route::get('admin/blog-posts', [AdminBlogPostController::class, 'index'])
        ->middleware('permission:blog_posts.view');
    Route::get('admin/blog-posts/{id}', [AdminBlogPostController::class, 'show'])
        ->whereNumber('id')
        ->middleware('permission:blog_posts.view');
    Route::get('admin/faq-categories/{lang?}', [AdminFaqCategoryController::class, 'index'])
        ->where('lang', '[A-Za-z][A-Za-z0-9_-]*')
        ->middleware('permission:faq_categories.view');
    Route::get('admin/faqs/{lang?}', [AdminFaqController::class, 'index'])
        ->where('lang', '[A-Za-z][A-Za-z0-9_-]*')
        ->middleware('permission:faqs.view');
    Route::get('admin/offers/{lang?}', [AdminOfferController::class, 'index'])
        ->where('lang', '[A-Za-z][A-Za-z0-9_-]*')
        ->middleware('permission:offers.view');
    Route::post('blog-categories', [AdminBlogCategoryController::class, 'store'])
        ->middleware('permission:blog_categories.create');
    Route::put('blog-categories/{id}', [AdminBlogCategoryController::class, 'update'])
        ->middleware('permission:blog_categories.update');
    Route::delete('blog-categories/{id}', [AdminBlogCategoryController::class, 'destroy'])
        ->middleware('permission:blog_categories.delete');
    Route::get('blog-categories/{id}/translations', [AdminBlogCategoryController::class, 'listTranslations'])
        ->middleware('permission:blog_categories.view_translations');
    Route::put('blog-categories/{id}/translations/{lang}', [AdminBlogCategoryController::class, 'upsertTranslation'])
        ->middleware('permission:blog_categories.update_translations');
    Route::delete('blog-categories/{id}/translations/{lang}', [AdminBlogCategoryController::class, 'deleteTranslation'])
        ->middleware('permission:blog_categories.delete_translations');

    Route::get('blog-tags/{id}/translations', [AdminBlogTagController::class, 'listTranslations'])
        ->middleware('permission:blog_tags.view_translations');
    Route::put('blog-tags/{id}/translations/{lang}', [AdminBlogTagController::class, 'upsertTranslation'])
        ->middleware('permission:blog_tags.update_translations');
    Route::delete('blog-tags/{id}/translations/{lang}', [AdminBlogTagController::class, 'deleteTranslation'])
        ->middleware('permission:blog_tags.delete_translations');

    Route::post('blog-tags', [AdminBlogTagController::class, 'store'])
        ->middleware('permission:blog_tags.create');
    Route::put('blog-tags/{id}', [AdminBlogTagController::class, 'update'])
        ->middleware('permission:blog_tags.update');
    Route::delete('blog-tags/{id}', [AdminBlogTagController::class, 'destroy'])
        ->middleware('permission:blog_tags.delete');

    Route::post('blog-posts', [AdminBlogPostController::class, 'store'])
        ->middleware('permission:blog_posts.create');
    Route::put('blog-posts/{id}', [AdminBlogPostController::class, 'update'])
        ->middleware('permission:blog_posts.update');
    Route::delete('blog-posts/{id}', [AdminBlogPostController::class, 'destroy'])
        ->middleware('permission:blog_posts.delete');
    Route::get('blog-posts/{id}/translations', [AdminBlogPostController::class, 'listTranslations'])
        ->middleware('permission:blog_posts.view_translations');
    Route::put('blog-posts/{id}/translations/{lang}', [AdminBlogPostController::class, 'upsertTranslation'])
        ->middleware('permission:blog_posts.update_translations');
    Route::delete('blog-posts/{id}/translations/{lang}', [AdminBlogPostController::class, 'deleteTranslation'])
        ->middleware('permission:blog_posts.delete_translations');
    Route::post('blog-posts/translate/batch', [BlogTranslationController::class, 'translate'])
        ->middleware('permission:blog_posts.translate')
        ->name('blog.translations.translate');
    Route::get('blog-posts/translate/batch/{job}', [BlogTranslationController::class, 'status'])
        ->middleware('permission:blog_posts.translate')
        ->name('blog.translations.status');

    // Dynamic prices
    Route::get('dynamic-prices', [DynamicPriceController::class, 'index'])
        ->name('dynamic-prices.index')
        ->middleware('permission:dynamic_prices.view');
    Route::get('dynamic-prices/{id}', [DynamicPriceController::class, 'show'])
        ->name('dynamic-prices.show')
        ->middleware('permission:dynamic_prices.view');
    Route::post('dynamic-prices', [DynamicPriceController::class, 'store'])
        ->name('dynamic-prices.store')
        ->middleware('permission:dynamic_prices.create');
    Route::match(['put', 'patch'], 'dynamic-prices/{id}', [DynamicPriceController::class, 'update'])
        ->name('dynamic-prices.update')
        ->middleware('permission:dynamic_prices.update');
    Route::delete('dynamic-prices/{id}', [DynamicPriceController::class, 'destroy'])
        ->name('dynamic-prices.destroy')
        ->middleware('permission:dynamic_prices.delete');
});
