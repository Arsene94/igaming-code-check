<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            'admin' => [
                'name' => 'Admin',
                'description' => 'Full administrative access across all modules and settings.',
                'permissions' => '*',
            ],
            'operational' => [
                'name' => 'Operational',
                'description' => 'Manages fleet operations, pricing and day-to-day availability.',
                'permissions' => [
                    'activity_logs' => ['view'],
                    'dashboard' => ['view_widget_activity'],
                    'metrics' => ['view_bookings_today', 'view_cars_total', 'view_bookings_total'],
                    'analytics_events' => ['*'],
                    'analytics_reports' => ['*'],
                    'reports' => ['*'],
                    'bookings' => ['view', 'create', 'update', 'update_date', 'extend', 'generate_contract', 'store_contract', 'export'],
                    'customers' => ['search_by_phone'],
                    'cars' => ['*'],
                    'car_makes' => ['*'],
                    'car_types' => ['*'],
                    'car_transmissions' => ['*'],
                    'car_fuels' => ['*'],
                    'car_categories' => ['*'],
                    'car_colors' => ['*'],
                    'faq_categories' => ['*'],
                    'faqs' => ['*'],
                    'services' => ['*'],
                    'taxes' => ['*'],
                    'dynamic_prices' => ['*'],
                    'price_calendars' => ['*'],
                    'prices' => ['*'],
                    'expenses' => ['*'],
                    'car_cashflows' => ['*'],
                    'activities' => ['*'],
                    'service_reports' => ['*'],
                ],
            ],
            'marketing' => [
                'name' => 'Marketing',
                'description' => 'Drives promotional campaigns, loyalty mechanics and brand communication.',
                'permissions' => [
                    'activity_logs' => ['view'],
                    'dashboard' => ['view_widget_activity'],
                    'metrics' => ['view_bookings_today', 'view_bookings_total'],
                    'analytics_events' => ['view'],
                    'analytics_reports' => ['*'],
                    'reports' => ['*'],
                    'mail_branding' => ['view', 'update'],
                    'mail_templates' => ['view', 'update', 'add_attachment', 'delete_attachment', 'view_translations', 'update_translations', 'delete_translations'],
                    'translations' => ['run_all'],
                    'cars' => ['generate_content'],
                    'wheel_of_fortunes' => ['view', 'create', 'update', 'delete', 'view_translations', 'update_translations', 'delete_translations'],
                    'wheel_of_fortune_periods' => ['view', 'create', 'update', 'delete'],
                    'wheel_of_fortune_prizes' => ['view'],
                    'coupons' => ['view', 'create', 'update', 'delete'],
                    'offers' => ['view', 'create', 'update', 'delete', 'view_translations', 'update_translations', 'delete_translations'],
                    'faq_categories' => ['*'],
                    'faqs' => ['*'],
                    'blog_categories' => ['*'],
                    'blog_tags' => ['*'],
                    'blog_posts' => ['*'],
                    'expenses' => ['view', 'create', 'update'],
                    'car_cashflows' => ['view', 'create', 'update'],
                    'activities' => ['view', 'view_summary'],
                ],
            ],
            'sales' => [
                'name' => 'Sales',
                'description' => 'Handles reservations and customer-facing sales processes.',
                'permissions' => [
                    'activity_logs' => ['view'],
                    'dashboard' => ['view_widget_activity'],
                    'metrics' => ['view_bookings_today', 'view_cars_total', 'view_bookings_total'],
                    'analytics_events' => ['view'],
                    'analytics_reports' => ['view_summary', 'view_pages', 'view_countries'],
                    'reports' => ['view_overview', 'view_weekly'],
                    'bookings' => ['view', 'create', 'update', 'update_date', 'extend', 'generate_contract', 'store_contract', 'export'],
                    'customers' => ['search_by_phone'],
                    'cars' => ['view'],
                    'car_categories' => ['view'],
                    'car_types' => ['view'],
                    'dynamic_prices' => ['view'],
                    'price_calendars' => ['view'],
                    'prices' => ['view'],
                    'services' => ['view'],
                    'faq_categories' => ['view'],
                    'faqs' => ['view'],
                    'taxes' => ['view'],
                    'coupons' => ['view', 'create', 'update'],
                    'expenses' => ['view'],
                    'car_cashflows' => ['view'],
                    'activities' => ['view', 'view_summary'],
                    'service_reports' => ['view'],
                ],
            ],
            'partner' => [
                'name' => 'Partner',
                'description' => 'External partner role without administrative permissions.',
                'permissions' => [],
            ],
        ];

        $permissions = Permission::all();
        $permissionsByName = $permissions->keyBy('name');
        $permissionsByGroup = $permissions->groupBy('group');

        foreach ($roles as $slug => $roleData) {
            $role = Role::updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $roleData['name'],
                    'description' => $roleData['description'] ?? null,
                    'is_default' => $roleData['is_default'] ?? 0,
                    'created_by' => $roleData['created_by'] ?? 1,
                    'updated_by' => $roleData['updated_by'] ?? 1,
                ]
            );

            $permissionIds = $this->resolvePermissionIds(
                $roleData['permissions'],
                $permissionsByName,
                $permissionsByGroup
            );

            $role->permissions()->sync($permissionIds);
        }
    }

    /**
     * @param  array|string  $definition
     */
    private function resolvePermissionIds($definition, Collection $permissionsByName, Collection $permissionsByGroup): array
    {
        if ($definition === '*') {
            return $permissionsByName->pluck('id')->all();
        }

        if (empty($definition)) {
            return [];
        }

        $ids = [];

        foreach ($definition as $group => $actions) {
            if (! is_array($actions)) {
                $actions = [$actions];
            }

            if (in_array('*', $actions, true)) {
                if ($permissionsByGroup->has($group)) {
                    $ids = array_merge($ids, $permissionsByGroup->get($group)->pluck('id')->all());
                }

                $actions = array_filter($actions, fn ($action) => $action !== '*');
            }

            foreach ($actions as $action) {
                $name = sprintf('%s.%s', $group, $action);

                if ($permissionsByName->has($name)) {
                    $ids[] = $permissionsByName->get($name)->id;
                }
            }
        }

        return array_values(array_unique($ids));
    }
}
