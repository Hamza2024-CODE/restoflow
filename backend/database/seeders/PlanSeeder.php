<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $plans = [
            [
                'code' => 'free_trial',
                'name' => [
                    'en' => 'Free Trial',
                    'fr' => 'Essai Gratuit',
                    'ar' => 'تجربة مجانية',
                ],
                'description' => [
                    'en' => '14-day full evaluation for new restaurants.',
                    'fr' => 'Evaluation complete de 14 jours pour nouveaux restaurants.',
                    'ar' => 'فترة تقييم كاملة لمدة 14 يوما للمطاعم الجديدة.',
                ],
                'price_monthly_minor' => 0,
                'price_yearly_minor' => 0,
                'currency_code' => 'DZD',
                'trial_days' => 14,
                'max_menus' => 1,
                'max_products' => 25,
                'max_staff' => 3,
                'max_tables' => 8,
                'features' => [
                    'reports' => false,
                    'custom_branding' => true,
                    'advanced_analytics' => false,
                    'custom_domain' => false,
                    'priority_support' => false,
                    'large_display_mode' => false,
                    'menu_studio_pro' => false,
                    'kds_enabled' => true,
                ],
                'is_active' => true,
                'is_featured' => false,
                'sort_order' => 1,
            ],
            [
                'code' => 'basic',
                'name' => [
                    'en' => 'Basic',
                    'fr' => 'Essentiel',
                    'ar' => 'الأساسية',
                ],
                'description' => [
                    'en' => 'Essential QR ordering, digital menu, and thermal invoicing for cafes and bistros.',
                    'fr' => 'Commande QR essentielle, menu digital et facturation pour cafes et bistros.',
                    'ar' => 'الطلب عبر رمز الاستجابة السريعة والقائمة الرقمية والفوترة للمقاهي والمطاعم الصغيرة.',
                ],
                'price_monthly_minor' => 390000,
                'price_yearly_minor' => 3900000,
                'currency_code' => 'DZD',
                'trial_days' => 14,
                'max_menus' => 2,
                'max_products' => 100,
                'max_staff' => 6,
                'max_tables' => 20,
                'features' => [
                    'reports' => true,
                    'custom_branding' => true,
                    'advanced_analytics' => false,
                    'custom_domain' => false,
                    'priority_support' => false,
                    'large_display_mode' => false,
                    'menu_studio_pro' => false,
                    'kds_enabled' => true,
                ],
                'is_active' => true,
                'is_featured' => false,
                'sort_order' => 2,
            ],
            [
                'code' => 'professional',
                'name' => [
                    'en' => 'Professional',
                    'fr' => 'Professionnel',
                    'ar' => 'الاحترافية',
                ],
                'description' => [
                    'en' => 'Full Menu Studio, Kitchen Display, Flutter apps, 4K TV signage, and analytics.',
                    'fr' => 'Menu Studio complet, Ecran Cuisine, apps Flutter, affichage TV 4K et analytique.',
                    'ar' => 'استوديو القائمة الكامل وشاشة المطبخ وتطبيقات أندرويد وشاشات العرض 4K والتحليلات.',
                ],
                'price_monthly_minor' => 790000,
                'price_yearly_minor' => 7900000,
                'currency_code' => 'DZD',
                'trial_days' => 14,
                'max_menus' => 5,
                'max_products' => 500,
                'max_staff' => 25,
                'max_tables' => 60,
                'features' => [
                    'reports' => true,
                    'custom_branding' => true,
                    'advanced_analytics' => true,
                    'custom_domain' => false,
                    'priority_support' => true,
                    'large_display_mode' => true,
                    'menu_studio_pro' => true,
                    'kds_enabled' => true,
                ],
                'is_active' => true,
                'is_featured' => true,
                'sort_order' => 3,
            ],
            [
                'code' => 'enterprise',
                'name' => [
                    'en' => 'Enterprise',
                    'fr' => 'Entreprise',
                    'ar' => 'المؤسسات',
                ],
                'description' => [
                    'en' => 'High-volume restaurant groups with custom domains, priority onboarding, and extended quotas.',
                    'fr' => 'Groupes de restauration a haut volume avec domaine personnalise et support prioritaire.',
                    'ar' => 'لمجموعات المطاعم عالية الطلب مع نطاق مخصص ودعم أولوية وحدود موسعة.',
                ],
                'price_monthly_minor' => 1490000,
                'price_yearly_minor' => 14900000,
                'currency_code' => 'DZD',
                'trial_days' => 14,
                'max_menus' => 25,
                'max_products' => 5000,
                'max_staff' => 150,
                'max_tables' => 300,
                'features' => [
                    'reports' => true,
                    'custom_branding' => true,
                    'advanced_analytics' => true,
                    'custom_domain' => true,
                    'priority_support' => true,
                    'large_display_mode' => true,
                    'menu_studio_pro' => true,
                    'kds_enabled' => true,
                ],
                'is_active' => true,
                'is_featured' => false,
                'sort_order' => 4,
            ],
        ];

        foreach ($plans as $plan) {
            DB::table('plans')->updateOrInsert(
                ['code' => $plan['code']],
                [
                    'name' => json_encode($plan['name'], JSON_UNESCAPED_UNICODE),
                    'description' => json_encode($plan['description'], JSON_UNESCAPED_UNICODE),
                    'price_monthly_minor' => $plan['price_monthly_minor'],
                    'price_yearly_minor' => $plan['price_yearly_minor'],
                    'currency_code' => $plan['currency_code'],
                    'trial_days' => $plan['trial_days'],
                    'max_menus' => $plan['max_menus'],
                    'max_products' => $plan['max_products'],
                    'max_staff' => $plan['max_staff'],
                    'max_tables' => $plan['max_tables'],
                    'features' => json_encode($plan['features'], JSON_UNESCAPED_UNICODE),
                    'is_active' => $plan['is_active'],
                    'is_featured' => $plan['is_featured'],
                    'sort_order' => $plan['sort_order'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }
    }
}
