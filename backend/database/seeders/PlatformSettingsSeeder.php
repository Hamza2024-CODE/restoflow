<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PlatformSettingsSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $settings = [
            [
                'key' => 'platform.identity',
                'group' => 'general',
                'value' => [
                    'name' => 'Restaurant OS',
                    'support_email' => 'support@restaurantos.example',
                    'default_locale' => 'en',
                    'supported_locales' => ['ar', 'fr', 'en'],
                    'default_currency' => 'DZD',
                ],
            ],
            [
                'key' => 'platform.onboarding',
                'group' => 'onboarding',
                'value' => [
                    'require_developer_approval' => true,
                    'default_trial_plan_code' => 'free_trial',
                    'allow_self_registration' => true,
                ],
            ],
            [
                'key' => 'platform.billing',
                'group' => 'billing',
                'value' => [
                    'manual_payment_enabled' => true,
                    'default_tax_rate_bps' => 1900,
                    'grace_period_days' => 7,
                    'retry_schedule_hours' => [24, 72, 144],
                    'invoice_prefix' => 'PLAT',
                    'enabled_gateways' => ['sandbox_test', 'manual_transfer', 'chargily_v2'],
                    'issuer_legal' => [
                        'legal_name' => 'RestoFlow Platform SaaS',
                        'address' => 'Hydra Business Center, Algiers, Algeria',
                        'commercial_register' => 'RC-PENDING-PLATFORM',
                        'tax_id' => 'NIF-PENDING-PLATFORM',
                        'nis' => 'NIS-PENDING-PLATFORM',
                        'support_email' => 'billing@restoflow.example',
                    ],
                    'manual_payment_instructions' => [
                        'en' => 'Contact the platform administrator and upload your payment receipt reference for verification.',
                        'fr' => 'Contactez l administrateur de la plateforme et soumettez la reference de paiement pour verification.',
                        'ar' => 'تواصل مع مسؤول المنصة وارفع مرجع إيصال الدفع للتحقق والتفعيل.',
                    ],
                ],
            ],
            [
                'key' => 'platform.security',
                'group' => 'security',
                'value' => [
                    'enforce_developer_mfa' => true,
                    'max_failed_login_attempts' => 5,
                    'lockout_minutes' => 15,
                ],
            ],
        ];

        foreach ($settings as $item) {
            DB::table('platform_settings')->updateOrInsert(
                ['key' => $item['key']],
                [
                    'group' => $item['group'],
                    'value' => json_encode($item['value'], JSON_UNESCAPED_UNICODE),
                    'is_encrypted' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }
    }
}
