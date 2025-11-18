<?php

namespace App\Providers;

use App\Models\ActivityLog;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\BlogTag;
use App\Models\Booking;
use App\Models\Car;
use App\Observers\BlogCategoryObserver;
use App\Observers\BlogPostObserver;
use App\Observers\BlogTagObserver;
use App\Observers\BookingObserver;
use App\Observers\CarObserver;
use App\Services\ActivityLogger;
use App\Services\Translation\TranslatableEntityRegistry;
use App\Services\Translation\TranslationManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Booking::observe(BookingObserver::class);
//        Car::observe(CarObserver::class);
        BlogCategory::observe(BlogCategoryObserver::class);
        BlogTag::observe(BlogTagObserver::class);
        BlogPost::observe(BlogPostObserver::class);

        $this->registerAutoTranslations();

        $activityLogModel = new ActivityLog();
        $activityLogConnection = $activityLogModel->getConnection();
        $activityLogTable = $activityLogModel->getTable();

        foreach (['created', 'updated', 'deleted', 'restored', 'forceDeleted'] as $event) {
            Event::listen("eloquent.{$event}: *", function (string $eventName, array $payload) use ($event, $activityLogTable, $activityLogConnection) {
                $model = $payload[0] ?? null;

                if (! $model instanceof Model) {
                    return;
                }

                static $activityLogTableExists = null;

                if ($activityLogTableExists !== true) {
                    $activityLogTableExists = $activityLogConnection
                        ->getSchemaBuilder()
                        ->hasTable($activityLogTable);
                }

                if ($activityLogTableExists !== true) {
                    return;
                }

                try {
                    app(ActivityLogger::class)->logModelEvent($model, $event);
                } catch (\Throwable $e) {
                    report($e);
                }
            });
        }
    }

    private function registerAutoTranslations(): void
    {
        $registry = app(TranslatableEntityRegistry::class);
        $manager = app(TranslationManager::class);

        foreach ($registry->all() as $definition) {
            $modelClass = $definition->modelClass;

            $modelClass::saved(function (Model $model) use ($manager): void {
                $manager->queueMissingTranslations($model);
            });
        }
    }
}
