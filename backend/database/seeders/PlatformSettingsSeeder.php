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
