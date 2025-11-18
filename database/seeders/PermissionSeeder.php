<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'dashboard' => [
                'view_widget_activity',
            ],
            'metrics' => [
                'view_bookings_today',
                'view_cars_total',
                'view_bookings_total',
            ],
            'mail_branding' => [
                'view',
                'update',
            ],
            'mail_templates' => [
                'view',
                'update',
                'add_attachment',
                'delete_attachment',
                'view_translations',
                'update_translations',
                'delete_translations',
            ],
            'translations' => [
                'run_all',
            ],
            'activity_logs' => [
                'view',
                'create',
                'delete',
            ],
            'analytics_events' => [
                'view',
                'view_detail',
            ],
            'analytics_reports' => [
                'view_summary',
                'view_pages',
                'view_countries',
                'view_visitors',
            ],
            'blog_categories' => [
                'view',
                'create',
                'update',
                'delete',
                'view_translations',
                'update_translations',
                'delete_translations',
            ],
            'blog_tags' => [
                'view',
                'create',
                'update',
                'delete',
                'view_translations',
                'update_translations',
                'delete_translations',
            ],
            'blog_posts' => [
                'view',
                'create',
                'update',
                'delete',
                'view_translations',
                'update_translations',
                'delete_translations',
                'translate',
            ],
            'wheel_of_fortune_prizes' => [
                'view',
            ],
            'wheel_of_fortune_periods' => [
                'view',
                'create',
                'update',
                'delete',
            ],
            'wheel_of_fortunes' => [
                'view',
                'create',
                'update',
                'delete',
                'view_translations',
                'update_translations',
                'delete_translations',
            ],
            'offers' => [
                'view',
                'create',
                'update',
                'delete',
                'view_translations',
                'update_translations',
                'delete_translations',
            ],
            'dynamic_prices' => [
                'view',
                'create',
                'update',
                'delete',
            ],
            'expenses' => [
                'view',
                'create',
                'update',
                'delete',
            ],
            'car_cashflows' => [
                'view',
                'create',
                'update',
                'delete',
            ],
            'activities' => [
                'view',
                'create',
                'update',
                'delete',
                'view_summary',
                'dispatch_summary',
                'mark_paid',
            ],
            'bookings' => [
                'view',
                'create',
                'update',
                'update_date',
                'extend',
                'generate_contract',
                'store_contract',
                'export',
            ],
            'customers' => [
                'search_by_phone',
            ],
            'users' => [
                'view',
                'create',
                'update',
                'delete',
                'grant_super',
                'revoke_super',
            ],
            'roles' => [
                'view',
                'create',
                'update',
                'delete',
            ],
            'permissions' => [
                'view',
            ],
            'cars' => [
                'view',
                'create',
                'update',
                'delete',
                'sync_categories',
                'sync_colors',
                'generate_content',
                'view_translations',
                'update_translations',
                'delete_translations',
            ],
            'car_makes' => [
                'view',
                'create',
                'update',
                'delete',
                'view_translations',
                'update_translations',
                'delete_translations',
            ],
            'car_types' => [
                'view',
                'create',
                'update',
                'delete',
                'view_translations',
                'update_translations',
                'delete_translations',
            ],
            'car_transmissions' => [
                'view',
                'create',
                'update',
                'delete',
                'view_translations',
                'update_translations',
                'delete_translations',
            ],
            'car_fuels' => [
                'view',
                'create',
                'update',
                'delete',
                'view_translations',
                'update_translations',
                'delete_translations',
            ],
            'car_categories' => [
                'view',
                'create',
                'update',
                'delete',
                'view_translations',
                'update_translations',
                'delete_translations',
            ],
            'car_colors' => [
                'view',
                'create',
                'update',
                'delete',
                'view_translations',
                'update_translations',
                'delete_translations',
            ],
            'faq_categories' => [
                'view',
                'create',
                'update',
                'delete',
                'view_translations',
                'update_translations',
                'delete_translations',
            ],
            'faqs' => [
                'view',
                'create',
                'update',
                'delete',
                'view_translations',
                'update_translations',
                'delete_translations',
                'translate',
            ],
            'services' => [
                'view',
                'create',
                'update',
                'delete',
                'view_translations',
                'update_translations',
                'delete_translations',
            ],
            'taxes' => [
                'view',
                'create',
                'update',
                'delete',
                'view_translations',
                'update_translations',
                'delete_translations',
            ],
            'reports' => [
                'view_overview',
                'view_weekly',
                'view_monthly',
                'view_quarterly',
                'view_annual',
                'analytics',
                'insights',
                'performance',
                'kpi',
            ],
            'service_reports' => [
                'view',
                'create',
                'update',
                'delete',
            ],
            'price_calendars' => [
                'view',
                'create',
                'update',
                'delete',
            ],
            'prices' => [
                'view',
                'create',
                'update',
                'delete',
            ],
            'coupons' => [
                'view',
                'create',
                'update',
                'delete',
            ],
        ];

        foreach ($permissions as $group => $actions) {
            $uniqueActions = array_unique($actions);

            foreach ($uniqueActions as $action) {
                $name = sprintf('%s.%s', $group, $action);

                Permission::updateOrCreate(
                    ['name' => $name],
                    ['group' => $group]
                );
            }
        }
    }
}
