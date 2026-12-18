<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $permissions = [
            // Platform developer permissions
            ['name' => 'developer.dashboard.view', 'module' => 'developer', 'guard_scope' => 'platform', 'description' => 'View platform developer dashboard and KPIs'],
            ['name' => 'developer.restaurants.view', 'module' => 'restaurants', 'guard_scope' => 'platform', 'description' => 'View all platform restaurants'],
            ['name' => 'developer.restaurants.manage', 'module' => 'restaurants', 'guard_scope' => 'platform', 'description' => 'Approve, reject, suspend, and reactivate restaurants'],
            ['name' => 'developer.subscriptions.manage', 'module' => 'subscriptions', 'guard_scope' => 'platform', 'description' => 'Manage tenant subscriptions'],
            ['name' => 'developer.payments.verify', 'module' => 'payments', 'guard_scope' => 'platform', 'description' => 'Verify or reject manual subscription payments'],
            ['name' => 'developer.plans.manage', 'module' => 'plans', 'guard_scope' => 'platform', 'description' => 'Create and edit subscription plans'],
            ['name' => 'developer.users.manage', 'module' => 'users', 'guard_scope' => 'platform', 'description' => 'Manage platform and tenant users'],
            ['name' => 'developer.support.manage', 'module' => 'support', 'guard_scope' => 'platform', 'description' => 'Respond to and resolve support tickets'],
            ['name' => 'developer.audit.view', 'module' => 'security', 'guard_scope' => 'platform', 'description' => 'View audit logs and activity history'],
            ['name' => 'developer.security.view', 'module' => 'security', 'guard_scope' => 'platform', 'description' => 'View security events and login attempts'],
            ['name' => 'developer.health.view', 'module' => 'operations', 'guard_scope' => 'platform', 'description' => 'Monitor system health, backups, API usage, and storage'],
            ['name' => 'developer.settings.manage', 'module' => 'settings', 'guard_scope' => 'platform', 'description' => 'Update global platform settings'],
            ['name' => 'platform.billing.manage', 'module' => 'platform_billing', 'guard_scope' => 'platform', 'description' => 'Manage platform subscription billing, cycles, and platform invoices'],
            ['name' => 'platform.plans.manage', 'module' => 'platform_billing', 'guard_scope' => 'platform', 'description' => 'Manage subscription plan pricing, quotas, and features'],
            ['name' => 'platform.gateway.manage', 'module' => 'platform_billing', 'guard_scope' => 'platform', 'description' => 'Configure platform payment gateway adapters and credentials'],
            ['name' => 'platform.billing.reconcile', 'module' => 'platform_billing', 'guard_scope' => 'platform', 'description' => 'Reconcile platform subscription payments, webhooks, and cycles'],

            // Restaurant tenant permissions
            ['name' => 'restaurant.dashboard.view', 'module' => 'dashboard', 'guard_scope' => 'restaurant', 'description' => 'View restaurant operational dashboard'],
            ['name' => 'restaurant.profile.manage', 'module' => 'profile', 'guard_scope' => 'restaurant', 'description' => 'Manage restaurant identity, logo, hours, and contacts'],
            ['name' => 'restaurant.settings.manage', 'module' => 'settings', 'guard_scope' => 'restaurant', 'description' => 'Configure taxes, KDS settings, locales, and ordering rules'],
            ['name' => 'restaurant.staff.manage', 'module' => 'staff', 'guard_scope' => 'restaurant', 'description' => 'Invite, assign roles, and suspend restaurant staff'],
            ['name' => 'menu.manage', 'module' => 'menus', 'guard_scope' => 'restaurant', 'description' => 'Create and organize menus'],
            ['name' => 'menu.studio.edit', 'module' => 'menus', 'guard_scope' => 'restaurant', 'description' => 'Edit Menu Studio drafts and layouts'],
            ['name' => 'menu.publish', 'module' => 'menus', 'guard_scope' => 'restaurant', 'description' => 'Publish and restore Menu Studio versions'],
            ['name' => 'signage.view', 'module' => 'signage', 'guard_scope' => 'restaurant', 'description' => 'View restaurant TV screens and digital signage playlists'],
            ['name' => 'signage.manage', 'module' => 'signage', 'guard_scope' => 'restaurant', 'description' => 'Create, configure, rotate tokens, and manage TV signage playlists'],
            ['name' => 'catalog.manage', 'module' => 'catalog', 'guard_scope' => 'restaurant', 'description' => 'Manage categories, products, variations, extras, and availability'],
            ['name' => 'tables.view', 'module' => 'tables', 'guard_scope' => 'restaurant', 'description' => 'View tables and floor zones'],
            ['name' => 'tables.manage', 'module' => 'tables', 'guard_scope' => 'restaurant', 'description' => 'Create, edit, and update table status'],
            ['name' => 'qr.view', 'module' => 'qr', 'guard_scope' => 'restaurant', 'description' => 'View and download restaurant and table QR codes'],
            ['name' => 'qr.manage', 'module' => 'qr', 'guard_scope' => 'restaurant', 'description' => 'Generate, regenerate, and revoke QR tokens'],
            ['name' => 'orders.view', 'module' => 'orders', 'guard_scope' => 'restaurant', 'description' => 'View restaurant orders and history'],
            ['name' => 'orders.manage', 'module' => 'orders', 'guard_scope' => 'restaurant', 'description' => 'Accept, reject, cancel, and complete orders'],
            ['name' => 'kitchen.view', 'module' => 'kitchen', 'guard_scope' => 'restaurant', 'description' => 'Access Kitchen Display System board'],
            ['name' => 'kitchen.update', 'module' => 'kitchen', 'guard_scope' => 'restaurant', 'description' => 'Advance kitchen order preparation statuses and priority'],
            ['name' => 'kitchen.manage', 'module' => 'kitchen', 'guard_scope' => 'restaurant', 'description' => 'Full KDS overrides, cancellations, item reopening, and configuration'],
            ['name' => 'kitchen.orders.view', 'module' => 'kitchen', 'guard_scope' => 'restaurant', 'description' => 'View active kitchen order tickets and queue'],
            ['name' => 'kitchen.orders.update', 'module' => 'kitchen', 'guard_scope' => 'restaurant', 'description' => 'Confirm, start, and complete active kitchen orders'],
            ['name' => 'kitchen.items.update', 'module' => 'kitchen', 'guard_scope' => 'restaurant', 'description' => 'Start and complete individual kitchen items'],
            ['name' => 'kitchen.stations.view', 'module' => 'kitchen', 'guard_scope' => 'restaurant', 'description' => 'View kitchen preparation stations'],
            ['name' => 'kitchen.stations.manage', 'module' => 'kitchen', 'guard_scope' => 'restaurant', 'description' => 'Create, edit, delete, and assign kitchen stations'],
            ['name' => 'kitchen.metrics.view', 'module' => 'kitchen', 'guard_scope' => 'restaurant', 'description' => 'View kitchen preparation timing and delay metrics'],
            ['name' => 'customers.view', 'module' => 'customers', 'guard_scope' => 'restaurant', 'description' => 'View restaurant customer directory'],
            ['name' => 'customers.manage', 'module' => 'customers', 'guard_scope' => 'restaurant', 'description' => 'Edit customer records and notes'],
            ['name' => 'invoices.view', 'module' => 'invoices', 'guard_scope' => 'restaurant', 'description' => 'View customer invoices and credit notes'],
            ['name' => 'invoices.issue', 'module' => 'invoices', 'guard_scope' => 'restaurant', 'description' => 'Issue immutable sequential customer invoices'],
            ['name' => 'invoices.download', 'module' => 'invoices', 'guard_scope' => 'restaurant', 'description' => 'Download and stream customer invoice PDFs'],
            ['name' => 'invoices.print', 'module' => 'invoices', 'guard_scope' => 'restaurant', 'description' => 'Download PDF and print A4/thermal invoices'],
            ['name' => 'invoices.credit_notes.create', 'module' => 'invoices', 'guard_scope' => 'restaurant', 'description' => 'Draft or issue corrective credit notes for customer invoices'],
            ['name' => 'invoices.credit_notes.approve', 'module' => 'invoices', 'guard_scope' => 'restaurant', 'description' => 'Approve credit notes and full invoice reversals'],
            ['name' => 'payments.view', 'module' => 'payments', 'guard_scope' => 'restaurant', 'description' => 'View order payment records'],
            ['name' => 'payments.manage', 'module' => 'payments', 'guard_scope' => 'restaurant', 'description' => 'Record cash payments and manage refunds'],
            ['name' => 'pos.view', 'module' => 'pos', 'guard_scope' => 'restaurant', 'description' => 'Access POS terminal workspace'],
            ['name' => 'pos.sell', 'module' => 'pos', 'guard_scope' => 'restaurant', 'description' => 'Submit POS checkout orders and accept payments'],
            ['name' => 'pos.discount.apply', 'module' => 'pos', 'guard_scope' => 'restaurant', 'description' => 'Apply configured coupons and standard POS discounts'],
            ['name' => 'pos.discount.override', 'module' => 'pos', 'guard_scope' => 'restaurant', 'description' => 'Apply custom discretionary discount overrides above standard limits'],
            ['name' => 'pos.payments.view', 'module' => 'pos', 'guard_scope' => 'restaurant', 'description' => 'View POS payment records and receipts'],
            ['name' => 'pos.refunds.create', 'module' => 'pos', 'guard_scope' => 'restaurant', 'description' => 'Create POS refund requests'],
            ['name' => 'pos.refunds.approve', 'module' => 'pos', 'guard_scope' => 'restaurant', 'description' => 'Approve and settle pending POS refunds'],
            ['name' => 'pos.registers.view', 'module' => 'pos', 'guard_scope' => 'restaurant', 'description' => 'View cash registers, shifts, and drawer balances'],
            ['name' => 'pos.registers.manage', 'module' => 'pos', 'guard_scope' => 'restaurant', 'description' => 'Create, edit, and oversee all cash registers and shifts'],
            ['name' => 'pos.registers.open', 'module' => 'pos', 'guard_scope' => 'restaurant', 'description' => 'Open cashier shift sessions on cash registers'],
            ['name' => 'pos.registers.close', 'module' => 'pos', 'guard_scope' => 'restaurant', 'description' => 'Close own active register shift session'],
            ['name' => 'pos.registers.reconcile', 'module' => 'pos', 'guard_scope' => 'restaurant', 'description' => 'Reconcile and close any cash register shift with variance audit'],
            ['name' => 'pos.reports.view', 'module' => 'pos', 'guard_scope' => 'restaurant', 'description' => 'View POS daily sales, cashier, payment method, and shift reports'],
            ['name' => 'discounts.manage', 'module' => 'discounts', 'guard_scope' => 'restaurant', 'description' => 'Manage coupons and promotional discounts'],
            ['name' => 'reports.view', 'module' => 'reports', 'guard_scope' => 'restaurant', 'description' => 'View sales, product, and operational analytics'],
            ['name' => 'subscription.view', 'module' => 'subscription', 'guard_scope' => 'restaurant', 'description' => 'View active plan and billing history'],
            ['name' => 'subscription.manage', 'module' => 'subscription', 'guard_scope' => 'restaurant', 'description' => 'Upgrade plans and submit subscription payments'],
            ['name' => 'billing.view', 'module' => 'billing', 'guard_scope' => 'restaurant', 'description' => 'View tenant platform subscription summary and status'],
            ['name' => 'billing.subscribe', 'module' => 'billing', 'guard_scope' => 'restaurant', 'description' => 'Subscribe to platform plans and initiate checkout sessions'],
            ['name' => 'billing.change_plan', 'module' => 'billing', 'guard_scope' => 'restaurant', 'description' => 'Upgrade or schedule downgrade of platform subscription plan'],
            ['name' => 'billing.cancel', 'module' => 'billing', 'guard_scope' => 'restaurant', 'description' => 'Cancel or toggle auto-renewal on platform subscription'],
            ['name' => 'billing.invoices.view', 'module' => 'billing', 'guard_scope' => 'restaurant', 'description' => 'View and download platform subscription invoices'],
            ['name' => 'billing.payments.view', 'module' => 'billing', 'guard_scope' => 'restaurant', 'description' => 'View platform subscription payment transactions and billing cycles'],
            ['name' => 'support.manage', 'module' => 'support', 'guard_scope' => 'restaurant', 'description' => 'Open and reply to platform support tickets'],
            ['name' => 'restaurant.audit.view', 'module' => 'security', 'guard_scope' => 'restaurant', 'description' => 'View tenant-scoped restaurant audit logs'],
        ];

        $permissionIds = [];
        foreach ($permissions as $perm) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $perm['name']],
                [
                    'module' => $perm['module'],
                    'guard_scope' => $perm['guard_scope'],
                    'description' => $perm['description'],
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );
            $permissionIds[$perm['name']] = DB::table('permissions')->where('name', $perm['name'])->value('id');
        }

        $roles = [
            'platform_owner' => [
                'guard_scope' => 'platform',
                'display_name' => ['en' => 'Platform Owner', 'fr' => 'Proprietaire Plateforme', 'ar' => 'مالك المنصة'],
                'description' => 'Full platform engineering and commercial administration authority',
                'permissions' => array_keys(array_filter(
                    $permissionIds,
                    fn ($_, $k) => str_starts_with($k, 'developer.') || str_starts_with($k, 'platform.'),
                    ARRAY_FILTER_USE_BOTH
                )),
            ],
            'platform_support' => [
                'guard_scope' => 'platform',
                'display_name' => ['en' => 'Platform Support', 'fr' => 'Support Plateforme', 'ar' => 'دعم المنصة'],
                'description' => 'Read-only platform visibility and customer support handling',
                'permissions' => ['developer.dashboard.view', 'developer.restaurants.view', 'developer.support.manage', 'developer.audit.view'],
            ],
            'restaurant_owner' => [
                'guard_scope' => 'restaurant',
                'display_name' => ['en' => 'Restaurant Owner', 'fr' => 'Proprietaire du Restaurant', 'ar' => 'مالك المطعم'],
                'description' => 'Complete ownership and billing authority within the assigned restaurant',
                'permissions' => array_keys(array_filter(
                    $permissionIds,
                    fn ($_, $k) => ! str_starts_with($k, 'developer.') && ! str_starts_with($k, 'platform.'),
                    ARRAY_FILTER_USE_BOTH
                )),
            ],
            'restaurant_manager' => [
                'guard_scope' => 'restaurant',
                'display_name' => ['en' => 'Restaurant Manager', 'fr' => 'Directeur du Restaurant', 'ar' => 'مدير المطعم'],
                'description' => 'Full daily operations, staff, catalog, and reporting management',
                'permissions' => [
                    'restaurant.dashboard.view', 'restaurant.profile.manage', 'restaurant.settings.manage',
                    'restaurant.staff.manage', 'menu.manage', 'menu.studio.edit', 'menu.publish',
                    'signage.view', 'signage.manage',
                    'catalog.manage', 'tables.view', 'tables.manage', 'qr.view', 'qr.manage',
                    'orders.view', 'orders.manage', 'kitchen.view', 'kitchen.update', 'kitchen.manage',
                    'kitchen.orders.view', 'kitchen.orders.update', 'kitchen.items.update',
                    'kitchen.stations.view', 'kitchen.stations.manage', 'kitchen.metrics.view',
                    'pos.view', 'pos.sell', 'pos.discount.apply', 'pos.discount.override',
                    'pos.payments.view', 'pos.refunds.create', 'pos.refunds.approve',
                    'pos.registers.view', 'pos.registers.manage', 'pos.registers.open',
                    'pos.registers.close', 'pos.registers.reconcile', 'pos.reports.view',
                    'customers.view', 'customers.manage', 'invoices.view', 'invoices.issue',
                    'invoices.download', 'invoices.print', 'invoices.credit_notes.create', 'invoices.credit_notes.approve',
                    'payments.view', 'payments.manage', 'discounts.manage', 'reports.view',
                    'subscription.view', 'billing.view', 'billing.invoices.view', 'billing.payments.view',
                    'support.manage', 'restaurant.audit.view',
                ],
            ],
            'menu_editor' => [
                'guard_scope' => 'restaurant',
                'display_name' => ['en' => 'Menu Studio Editor', 'fr' => 'Editeur de Menu', 'ar' => 'محرر القائمة'],
                'description' => 'Designs visual menus, categories, products, and QR codes',
                'permissions' => [
                    'restaurant.dashboard.view', 'menu.manage', 'menu.studio.edit', 'menu.publish',
                    'signage.view', 'signage.manage',
                    'catalog.manage', 'qr.view', 'qr.manage',
                ],
            ],
            'cashier' => [
                'guard_scope' => 'restaurant',
                'display_name' => ['en' => 'Cashier', 'fr' => 'Caissier', 'ar' => 'أمين الصندوق'],
                'description' => 'Handles POS sales checkout, cash payments, own shift operations, and invoice printing',
                'permissions' => [
                    'restaurant.dashboard.view', 'orders.view', 'orders.manage',
                    'invoices.view', 'invoices.issue', 'invoices.download', 'invoices.print',
                    'invoices.credit_notes.create', 'payments.view', 'payments.manage', 'tables.view',
                    'kitchen.orders.view', 'kitchen.stations.view', 'customers.view',
                    'pos.view', 'pos.sell', 'pos.discount.apply', 'pos.payments.view',
                    'pos.refunds.create', 'pos.registers.view', 'pos.registers.open', 'pos.registers.close',
                ],
            ],
            'supervisor' => [
                'guard_scope' => 'restaurant',
                'display_name' => ['en' => 'Floor & POS Supervisor', 'fr' => 'Superviseur Caisse', 'ar' => 'مشرف نقطة البيع'],
                'description' => 'Supervises cashiers, authorizes discount overrides, approves refunds, and reconciles registers',
                'permissions' => [
                    'restaurant.dashboard.view', 'orders.view', 'orders.manage', 'tables.view', 'tables.manage',
                    'customers.view', 'invoices.view', 'invoices.issue', 'invoices.download', 'invoices.print',
                    'invoices.credit_notes.create', 'invoices.credit_notes.approve',
                    'payments.view', 'payments.manage',
                    'pos.view', 'pos.sell', 'pos.discount.apply', 'pos.discount.override',
                    'pos.payments.view', 'pos.refunds.create', 'pos.refunds.approve',
                    'pos.registers.view', 'pos.registers.open', 'pos.registers.close',
                    'pos.registers.reconcile', 'pos.reports.view',
                ],
            ],
            'waiter' => [
                'guard_scope' => 'restaurant',
                'display_name' => ['en' => 'Waiter / Floor Staff', 'fr' => 'Serveur', 'ar' => 'نادل'],
                'description' => 'Manages floor tables and assists dine-in orders',
                'permissions' => [
                    'orders.view', 'orders.manage', 'tables.view', 'tables.manage', 'qr.view',
                ],
            ],
            'kitchen_manager' => [
                'guard_scope' => 'restaurant',
                'display_name' => ['en' => 'Kitchen Manager', 'fr' => 'Chef de Cuisine', 'ar' => 'رئيس المطبخ'],
                'description' => 'Manages kitchen stations, priorities, item workflows, overrides, and KDS metrics',
                'permissions' => [
                    'restaurant.dashboard.view', 'orders.view', 'kitchen.view', 'kitchen.update', 'kitchen.manage',
                    'kitchen.orders.view', 'kitchen.orders.update', 'kitchen.items.update',
                    'kitchen.stations.view', 'kitchen.stations.manage', 'kitchen.metrics.view',
                ],
            ],
            'kitchen_staff' => [
                'guard_scope' => 'restaurant',
                'display_name' => ['en' => 'Kitchen Staff', 'fr' => 'Personnel de Cuisine', 'ar' => 'طاقم المطبخ'],
                'description' => 'Dedicated Kitchen Display System preparation and status transitions',
                'permissions' => [
                    'kitchen.view', 'kitchen.update', 'orders.view',
                    'kitchen.orders.view', 'kitchen.orders.update', 'kitchen.items.update', 'kitchen.stations.view',
                ],
            ],
        ];

        foreach ($roles as $roleName => $config) {
            DB::table('roles')->updateOrInsert(
                ['name' => $roleName],
                [
                    'guard_scope' => $config['guard_scope'],
                    'display_name' => json_encode($config['display_name'], JSON_UNESCAPED_UNICODE),
                    'description' => $config['description'],
                    'is_system' => true,
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );

            $roleId = DB::table('roles')->where('name', $roleName)->value('id');
            DB::table('role_permissions')->where('role_id', $roleId)->delete();

            $pivotRows = [];
            foreach ($config['permissions'] as $permName) {
                if (isset($permissionIds[$permName])) {
                    $pivotRows[] = [
                        'role_id' => $roleId,
                        'permission_id' => $permissionIds[$permName],
                    ];
                }
            }

            if ($pivotRows !== []) {
                DB::table('role_permissions')->insert($pivotRows);
            }
        }
    }
}
