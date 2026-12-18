<?php

namespace Database\Seeders;

use App\Enums\AccountScope;
use App\Enums\MembershipStatus;
use App\Enums\RestaurantStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserStatus;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Local & testing environment fixture seeder.
 * Never runs in production environments.
 */
class DemoEnvironmentSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $now = now();

        // 1. Local development Platform Owner account (MFA configured via Google2FA secret)
        $devId = DB::table('users')->where('email', 'developer@restaurantos.local')->value('id');
        if (! $devId) {
            $devId = DB::table('users')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'name' => 'Platform Architect',
                'email' => 'developer@restaurantos.local',
                'phone' => '+213550000001',
                'email_verified_at' => $now,
                'password' => Hash::make('DevStrong!2026#'),
                'account_scope' => AccountScope::PLATFORM_DEVELOPER->value,
                'status' => UserStatus::ACTIVE->value,
                'locale' => 'en',
                'mfa_enabled' => true,
                'mfa_secret' => Crypt::encryptString('JBSWY3DPEHPK3PXP'),
                'mfa_recovery_codes' => Crypt::encryptString(json_encode(['DEVREC-1001', 'DEVREC-1002', 'DEVREC-1003', 'DEVREC-1004'])),
                'mfa_confirmed_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $platformOwnerRoleId = DB::table('roles')->where('name', 'platform_owner')->value('id');
        DB::table('user_platform_roles')->updateOrInsert(
            ['user_id' => $devId, 'role_id' => $platformOwnerRoleId],
            ['assigned_by' => $devId, 'created_at' => $now, 'updated_at' => $now]
        );

        // 2. Demo Tenant: Dar El Yasmine Bistro (Active)
        $ownerId = DB::table('users')->where('email', 'owner@elyasmine.local')->value('id');
        if (! $ownerId) {
            $ownerId = DB::table('users')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'name' => 'Karim Benali',
                'email' => 'owner@elyasmine.local',
                'phone' => '+213550112233',
                'email_verified_at' => $now,
                'password' => Hash::make('OwnerStrong!2026#'),
                'account_scope' => AccountScope::TENANT_MEMBER->value,
                'status' => UserStatus::ACTIVE->value,
                'locale' => 'fr',
                'mfa_enabled' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $kitchenId = DB::table('users')->where('email', 'kitchen@elyasmine.local')->value('id');
        if (! $kitchenId) {
            $kitchenId = DB::table('users')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'name' => 'Chef Yacine',
                'email' => 'kitchen@elyasmine.local',
                'phone' => '+213550112244',
                'email_verified_at' => $now,
                'password' => Hash::make('KitchenStrong!2026#'),
                'account_scope' => AccountScope::TENANT_MEMBER->value,
                'status' => UserStatus::ACTIVE->value,
                'locale' => 'ar',
                'mfa_enabled' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $restaurantId = DB::table('restaurants')->where('slug', 'dar-el-yasmine')->value('id');
        if (! $restaurantId) {
            $restaurantId = DB::table('restaurants')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'slug' => 'dar-el-yasmine',
                'name' => 'Dar El Yasmine',
                'translations' => json_encode([
                    'en' => ['name' => 'Dar El Yasmine', 'description' => 'Contemporary Mediterranean & Grill'],
                    'fr' => ['name' => 'Dar El Yasmine', 'description' => 'Cuisine Mediterraneenne & Grillades'],
                    'ar' => ['name' => 'دار الياسمين', 'description' => 'مطبخ متوسطي عصري ومشاوي'],
                ], JSON_UNESCAPED_UNICODE),
                'legal_name' => 'SARL Dar El Yasmine Restauration',
                'email' => 'contact@elyasmine.local',
                'phone' => '+21321556677',
                'address_line' => '18 Rue Didouche Mourad',
                'city' => 'Algiers',
                'country_code' => 'DZ',
                'commercial_register_number' => 'RC-16-0098421B22',
                'tax_id_number' => 'NIF-002216009842111',
                'currency_code' => 'DZD',
                'currency_minor_unit' => 2,
                'default_locale' => 'fr',
                'timezone' => 'Africa/Algiers',
                'status' => RestaurantStatus::ACTIVE->value,
                'approved_at' => $now,
                'approved_by' => $devId,
                'opening_hours' => json_encode([
                    'monday' => ['open' => '11:00', 'close' => '23:00', 'closed' => false],
                    'tuesday' => ['open' => '11:00', 'close' => '23:00', 'closed' => false],
                    'wednesday' => ['open' => '11:00', 'close' => '23:00', 'closed' => false],
                    'thursday' => ['open' => '11:00', 'close' => '23:30', 'closed' => false],
                    'friday' => ['open' => '14:00', 'close' => '23:59', 'closed' => false],
                    'saturday' => ['open' => '11:00', 'close' => '23:59', 'closed' => false],
                    'sunday' => ['open' => '11:00', 'close' => '23:00', 'closed' => false],
                ]),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $ownerRoleId = DB::table('roles')->where('name', 'restaurant_owner')->value('id');
        $kitchenRoleId = DB::table('roles')->where('name', 'kitchen_staff')->value('id');

        DB::table('restaurant_memberships')->updateOrInsert(
            ['restaurant_id' => $restaurantId, 'user_id' => $ownerId],
            [
                'role_id' => $ownerRoleId,
                'status' => MembershipStatus::ACTIVE->value,
                'joined_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );

        DB::table('restaurant_memberships')->updateOrInsert(
            ['restaurant_id' => $restaurantId, 'user_id' => $kitchenId],
            [
                'role_id' => $kitchenRoleId,
                'status' => MembershipStatus::ACTIVE->value,
                'invited_by' => $ownerId,
                'joined_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );

        DB::table('restaurant_settings')->updateOrInsert(
            ['restaurant_id' => $restaurantId],
            [
                'tax_rate_bps' => 1900,
                'tax_inclusive' => true,
                'service_charge_bps' => 0,
                'order_prefix' => 'DEY',
                'auto_accept_orders' => false,
                'allow_dine_in' => true,
                'allow_takeaway' => true,
                'allow_pickup' => true,
                'require_customer_phone' => true,
                'kds_sound_enabled' => true,
                'kds_sound_profile' => 'chime_standard',
                'kds_auto_refresh_seconds' => 5,
                'printer_paper_width_mm' => 80,
                'supported_locales' => json_encode(['ar', 'fr', 'en']),
                'online_payment_enabled' => false,
                'cash_payment_enabled' => true,
                'future_modules' => json_encode(config('restaurant_os.future_modules')),
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );

        $proPlan = DB::table('plans')->where('code', 'professional')->first();
        if ($proPlan && ! DB::table('subscriptions')->where('restaurant_id', $restaurantId)->exists()) {
            DB::table('subscriptions')->insert([
                'uuid' => (string) Str::uuid(),
                'restaurant_id' => $restaurantId,
                'plan_id' => $proPlan->id,
                'status' => SubscriptionStatus::ACTIVE->value,
                'billing_cycle' => 'monthly',
                'activation_method' => 'manual_developer',
                'price_minor' => $proPlan->price_monthly_minor,
                'currency_code' => $proPlan->currency_code,
                'starts_at' => $now,
                'ends_at' => $now->copy()->addMonth(),
                'approved_by' => $devId,
                'approved_at' => $now,
                'plan_snapshot' => json_encode([
                    'code' => $proPlan->code,
                    'max_menus' => $proPlan->max_menus,
                    'max_products' => $proPlan->max_products,
                    'max_staff' => $proPlan->max_staff,
                    'max_tables' => $proPlan->max_tables,
                ]),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // 3. Seed Demo Menu & Catalog for Dar El Yasmine (Powers Public Interactive Menu Demo)
        if (! DB::table('menus')->where('restaurant_id', $restaurantId)->exists()) {
            $theme = DB::table('menu_themes')->where('code', 'atelier_editorial')->first();
            $schemaJson = $theme ? $theme->default_schema : json_encode(['schema_version' => 1]);
            $menuId = DB::table('menus')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'restaurant_id' => $restaurantId,
                'theme_id' => $theme?->id,
                'name' => json_encode(['en' => 'Signature Dining Menu', 'fr' => 'Carte Signature', 'ar' => 'القائمة الرئيسية'], JSON_UNESCAPED_UNICODE),
                'slug' => 'signature-menu',
                'is_default' => true,
                'is_active' => true,
                'status' => 'published',
                'display_mode' => 'standard',
                'default_locale' => 'en',
                'draft_config' => $schemaJson,
                'published_config' => $schemaJson,
                'published_version' => 1,
                'published_at' => $now,
                'published_by' => $ownerId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('menu_versions')->insert([
                'restaurant_id' => $restaurantId,
                'menu_id' => $menuId,
                'version_number' => 1,
                'config_json' => $schemaJson,
                'change_summary' => 'Initial published menu design',
                'created_by' => $ownerId,
                'is_published' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $catStarters = DB::table('categories')->insertGetId([
                'restaurant_id' => $restaurantId,
                'menu_id' => $menuId,
                'name' => json_encode(['en' => 'Artisan Starters', 'fr' => 'Entrees Artisanales', 'ar' => 'المقبلات الفاخرة'], JSON_UNESCAPED_UNICODE),
                'description' => json_encode(['en' => 'Freshly prepared hot and cold mezzes', 'fr' => 'Mezzes chauds et froids prepares minute', 'ar' => 'مقبلات طازجة تحضر يوميا'], JSON_UNESCAPED_UNICODE),
                'sort_order' => 1,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $catGrills = DB::table('categories')->insertGetId([
                'restaurant_id' => $restaurantId,
                'menu_id' => $menuId,
                'name' => json_encode(['en' => 'Wood-Fired Grills', 'fr' => 'Grillades au Feu de Bois', 'ar' => 'مشاوي على الحطب'], JSON_UNESCAPED_UNICODE),
                'description' => json_encode(['en' => 'Prime cuts seared over olive wood', 'fr' => 'Pieces selectionnees saisies au bois d olivier', 'ar' => 'قطع مختارة مشوية على حطب الزيتون'], JSON_UNESCAPED_UNICODE),
                'sort_order' => 2,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $prod1 = DB::table('products')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'restaurant_id' => $restaurantId,
                'category_id' => $catStarters,
                'sku' => 'DEY-STR-01',
                'name' => json_encode(['en' => 'Roasted Pepper Hummus & Focaccia', 'fr' => 'Houmous Poivron Grille & Focaccia', 'ar' => 'حمص بالفلفل المشوي مع خبز فوكاشيا'], JSON_UNESCAPED_UNICODE),
                'description' => json_encode(['en' => 'Creamy chickpea tahini, charred red pepper, cold-pressed olive oil.', 'fr' => 'Houmous onctueux au tahini, poivron grille et huile d olive vierge.', 'ar' => 'حمص كريمي بالطحينة مع فلفل أحمر مشوي وزيت زيتون بكر.'], JSON_UNESCAPED_UNICODE),
                'base_price_minor' => 85000,
                'prep_time_minutes' => 8,
                'calories' => 420,
                'tags' => json_encode(['signature', 'vegan']),
                'is_available' => true,
                'is_featured' => true,
                'sort_order' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $prod2 = DB::table('products')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'restaurant_id' => $restaurantId,
                'category_id' => $catGrills,
                'sku' => 'DEY-GRL-01',
                'name' => json_encode(['en' => 'Charred Lamb Medallions', 'fr' => 'Medaillons d Agneau Braises', 'ar' => 'شرائح لحم الضأن المشوية'], JSON_UNESCAPED_UNICODE),
                'description' => json_encode(['en' => 'Rosemary garlic glaze, roasted seasonal vegetables, smoked jus.', 'fr' => 'Glacage romarin ail, legumes rotis et jus fume.', 'ar' => 'متبل بإكليل الجبل والثوم مع خضار مشوية وصلصة خاصة.'], JSON_UNESCAPED_UNICODE),
                'base_price_minor' => 260000,
                'prep_time_minutes' => 22,
                'calories' => 760,
                'tags' => json_encode(['signature', 'halal']),
                'is_available' => true,
                'is_featured' => true,
                'sort_order' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('product_variations')->insert([
                [
                    'restaurant_id' => $restaurantId,
                    'product_id' => $prod2,
                    'name' => json_encode(['en' => 'Single 220g', 'fr' => 'Classique 220g', 'ar' => 'حصّة عادية 220غ'], JSON_UNESCAPED_UNICODE),
                    'pricing_mode' => 'override',
                    'price_minor' => 260000,
                    'price_delta_minor' => 0,
                    'is_default' => true,
                    'is_available' => true,
                    'sort_order' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'restaurant_id' => $restaurantId,
                    'product_id' => $prod2,
                    'name' => json_encode(['en' => 'Chef Reserve 340g', 'fr' => 'Reserve du Chef 340g', 'ar' => 'حصّة الشيف 340غ'], JSON_UNESCAPED_UNICODE),
                    'pricing_mode' => 'override',
                    'price_minor' => 350000,
                    'price_delta_minor' => 90000,
                    'is_default' => false,
                    'is_available' => true,
                    'sort_order' => 2,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);

            DB::table('product_extras')->insert([
                [
                    'restaurant_id' => $restaurantId,
                    'product_id' => $prod2,
                    'extra_group_name' => json_encode(['en' => 'Sides', 'fr' => 'Accompagnements', 'ar' => 'الإضافات'], JSON_UNESCAPED_UNICODE),
                    'name' => json_encode(['en' => 'Truffle Herb Fries', 'fr' => 'Frites aux Herbes & Truffe', 'ar' => 'بطاطا بالأعشاب والكمأة'], JSON_UNESCAPED_UNICODE),
                    'price_minor' => 45000,
                    'max_quantity' => 3,
                    'is_available' => true,
                    'sort_order' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);

            DB::table('menu_categories')->insert([
                ['restaurant_id' => $restaurantId, 'menu_id' => $menuId, 'category_id' => $catStarters, 'sort_order' => 1, 'is_visible' => true, 'created_at' => $now, 'updated_at' => $now],
                ['restaurant_id' => $restaurantId, 'menu_id' => $menuId, 'category_id' => $catGrills, 'sort_order' => 2, 'is_visible' => true, 'created_at' => $now, 'updated_at' => $now],
            ]);

            DB::table('menu_products')->insert([
                ['restaurant_id' => $restaurantId, 'menu_id' => $menuId, 'category_id' => $catStarters, 'product_id' => $prod1, 'sort_order' => 1, 'is_visible' => true, 'is_featured' => true, 'created_at' => $now, 'updated_at' => $now],
                ['restaurant_id' => $restaurantId, 'menu_id' => $menuId, 'category_id' => $catGrills, 'product_id' => $prod2, 'sort_order' => 1, 'is_visible' => true, 'is_featured' => true, 'created_at' => $now, 'updated_at' => $now],
            ]);
        }

        // 3b. Demo Floor Tables & QR Codes for Dar El Yasmine
        $demoMenuId = DB::table('menus')->where('restaurant_id', $restaurantId)->value('id');
        if (! DB::table('restaurant_tables')->where('restaurant_id', $restaurantId)->exists()) {
            $t1 = DB::table('restaurant_tables')->insertGetId([
                'restaurant_id' => $restaurantId,
                'code' => 'T-01',
                'name' => json_encode(['en' => 'Table 01 — Olive Corner', 'fr' => 'Table 01 — Coin Olivier', 'ar' => 'طاولة 01 — ركن الزيتون'], JSON_UNESCAPED_UNICODE),
                'zone' => 'Main Dining',
                'capacity' => 4,
                'status' => 'available',
                'is_active' => true,
                'sort_order' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('restaurant_tables')->insert([
                [
                    'restaurant_id' => $restaurantId,
                    'code' => 'T-02',
                    'name' => json_encode(['en' => 'Table 02 — Window', 'fr' => 'Table 02 — Fenetre', 'ar' => 'طاولة 02 — النافذة'], JSON_UNESCAPED_UNICODE),
                    'zone' => 'Main Dining',
                    'capacity' => 2,
                    'status' => 'available',
                    'is_active' => true,
                    'sort_order' => 2,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'restaurant_id' => $restaurantId,
                    'code' => 'T-03',
                    'name' => json_encode(['en' => 'Terrace 01', 'fr' => 'Terrasse 01', 'ar' => 'شرفة 01'], JSON_UNESCAPED_UNICODE),
                    'zone' => 'Patio Terrace',
                    'capacity' => 6,
                    'status' => 'reserved',
                    'is_active' => true,
                    'sort_order' => 3,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);

            if (! DB::table('qr_codes')->where('restaurant_id', $restaurantId)->exists()) {
                $restToken = hash('sha256', 'dar-el-yasmine-restaurant-qr-seed');
                $tableToken = hash('sha256', 'dar-el-yasmine-table-01-qr-seed');
                $takeawayToken = hash('sha256', 'dar-el-yasmine-takeaway-qr-seed');

                DB::table('qr_codes')->insert([
                    [
                        'uuid' => (string) Str::uuid(),
                        'restaurant_id' => $restaurantId,
                        'table_id' => null,
                        'menu_id' => $demoMenuId,
                        'qr_type' => 'restaurant',
                        'label' => 'Main Entrance Menu QR',
                        'token' => $restToken,
                        'target_path' => '/q/'.$restToken,
                        'scan_count' => 0,
                        'is_active' => true,
                        'created_by' => $ownerId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                    [
                        'uuid' => (string) Str::uuid(),
                        'restaurant_id' => $restaurantId,
                        'table_id' => $t1,
                        'menu_id' => $demoMenuId,
                        'qr_type' => 'table',
                        'label' => 'Table T-01 Ordering QR',
                        'token' => $tableToken,
                        'target_path' => '/q/'.$tableToken,
                        'scan_count' => 0,
                        'is_active' => true,
                        'created_by' => $ownerId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                    [
                        'uuid' => (string) Str::uuid(),
                        'restaurant_id' => $restaurantId,
                        'table_id' => null,
                        'menu_id' => $demoMenuId,
                        'qr_type' => 'takeaway',
                        'label' => 'Takeaway Counter QR',
                        'token' => $takeawayToken,
                        'target_path' => '/q/'.$takeawayToken,
                        'scan_count' => 0,
                        'is_active' => true,
                        'created_by' => $ownerId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                ]);
            }
        }

        // 3c. Demo Kitchen Stations for Dar El Yasmine
        if (! DB::table('kitchen_stations')->where('restaurant_id', $restaurantId)->exists()) {
            $generalId = DB::table('kitchen_stations')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'restaurant_id' => $restaurantId,
                'code' => 'GENERAL',
                'name' => json_encode(['en' => 'General Kitchen', 'fr' => 'Cuisine Generale', 'ar' => 'المطبخ العام'], JSON_UNESCAPED_UNICODE),
                'color' => '#3B82F6',
                'icon' => 'Utensils',
                'is_default' => true,
                'is_active' => true,
                'sort_order' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $grillId = DB::table('kitchen_stations')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'restaurant_id' => $restaurantId,
                'code' => 'GRILL',
                'name' => json_encode(['en' => 'Wood-Fired Grill', 'fr' => 'Station Grill', 'ar' => 'محطة المشاوي'], JSON_UNESCAPED_UNICODE),
                'color' => '#F59E0B',
                'icon' => 'Flame',
                'is_default' => false,
                'is_active' => true,
                'sort_order' => 2,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $coldId = DB::table('kitchen_stations')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'restaurant_id' => $restaurantId,
                'code' => 'COLD_KITCHEN',
                'name' => json_encode(['en' => 'Cold & Garde-Manger', 'fr' => 'Cuisine Froide', 'ar' => 'المطبخ البارد'], JSON_UNESCAPED_UNICODE),
                'color' => '#06B6D4',
                'icon' => 'Snowflake',
                'is_default' => false,
                'is_active' => true,
                'sort_order' => 3,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('categories')
                ->where('restaurant_id', $restaurantId)
                ->whereNull('kitchen_station_id')
                ->where('sort_order', 1)
                ->update(['kitchen_station_id' => $coldId]);

            DB::table('categories')
                ->where('restaurant_id', $restaurantId)
                ->whereNull('kitchen_station_id')
                ->where('sort_order', '>', 1)
                ->update(['kitchen_station_id' => $grillId]);

            unset($generalId);
        }

        // 4. Pending restaurant + manual payment + support ticket + contact inquiry for Developer Portal queue
        $atlasOwnerId = DB::table('users')->where('email', 'founder@atlascoffee.local')->value('id');
        if (! $atlasOwnerId) {
            $atlasOwnerId = DB::table('users')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'name' => 'Salma Mansouri',
                'email' => 'founder@atlascoffee.local',
                'phone' => '+213550778899',
                'email_verified_at' => $now,
                'password' => Hash::make('AtlasStrong!2026#'),
                'account_scope' => AccountScope::TENANT_MEMBER->value,
                'status' => UserStatus::ACTIVE->value,
                'locale' => 'en',
                'mfa_enabled' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $atlasRestId = DB::table('restaurants')->where('slug', 'atlas-coffee-roasters')->value('id');
        if (! $atlasRestId) {
            $atlasRestId = DB::table('restaurants')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'slug' => 'atlas-coffee-roasters',
                'name' => 'Atlas Coffee Roasters',
                'translations' => json_encode([
                    'en' => ['name' => 'Atlas Coffee Roasters', 'description' => 'Specialty Espresso & Bakery'],
                    'fr' => ['name' => 'Atlas Coffee Roasters', 'description' => 'Cafe de Specialite & Boulangerie'],
                    'ar' => ['name' => 'محمصة أطلس', 'description' => 'قهوة مختصة ومخبوزات طازجة'],
                ], JSON_UNESCAPED_UNICODE),
                'email' => 'hello@atlascoffee.local',
                'phone' => '+213550778899',
                'address_line' => '42 Boulevard Colonel Amirouche',
                'city' => 'Oran',
                'country_code' => 'DZ',
                'currency_code' => 'DZD',
                'currency_minor_unit' => 2,
                'default_locale' => 'en',
                'timezone' => 'Africa/Algiers',
                'status' => RestaurantStatus::PENDING_APPROVAL->value,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('restaurant_memberships')->insert([
                'restaurant_id' => $atlasRestId,
                'user_id' => $atlasOwnerId,
                'role_id' => $ownerRoleId,
                'status' => MembershipStatus::ACTIVE->value,
                'joined_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('restaurant_settings')->insert([
                'restaurant_id' => $atlasRestId,
                'supported_locales' => json_encode(['ar', 'fr', 'en']),
                'future_modules' => json_encode(config('restaurant_os.future_modules')),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $basicPlan = DB::table('plans')->where('code', 'basic')->first();
            if ($basicPlan) {
                $pendingSubId = DB::table('subscriptions')->insertGetId([
                    'uuid' => (string) Str::uuid(),
                    'restaurant_id' => $atlasRestId,
                    'plan_id' => $basicPlan->id,
                    'status' => SubscriptionStatus::PENDING->value,
                    'billing_cycle' => 'monthly',
                    'activation_method' => 'manual_developer',
                    'price_minor' => $basicPlan->price_monthly_minor,
                    'currency_code' => $basicPlan->currency_code,
                    'plan_snapshot' => json_encode(['code' => $basicPlan->code, 'max_menus' => $basicPlan->max_menus]),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::table('subscription_payments')->insert([
                    'uuid' => (string) Str::uuid(),
                    'subscription_id' => $pendingSubId,
                    'restaurant_id' => $atlasRestId,
                    'amount_minor' => $basicPlan->price_monthly_minor,
                    'currency_code' => $basicPlan->currency_code,
                    'payment_method' => 'manual_transfer',
                    'status' => 'submitted',
                    'reference_number' => 'CCP-2026-884192',
                    'submitted_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        if (! DB::table('support_tickets')->where('ticket_number', 'TKT-2026-0001')->exists()) {
            $ticketId = DB::table('support_tickets')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'restaurant_id' => $restaurantId,
                'user_id' => $ownerId,
                'ticket_number' => 'TKT-2026-0001',
                'subject' => 'Request custom domain mapping for digital menu',
                'category' => 'technical',
                'priority' => 'medium',
                'status' => 'open',
                'last_reply_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('support_ticket_messages')->insert([
                'ticket_id' => $ticketId,
                'sender_id' => $ownerId,
                'body' => 'Hello platform team, we would like to prepare menu.elyasmine.dz for our main restaurant QR menu.',
                'is_internal_note' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if (! DB::table('contact_inquiries')->exists()) {
            DB::table('contact_inquiries')->insert([
                'uuid' => (string) Str::uuid(),
                'name' => 'Nabil Boudiaf',
                'email' => 'nabil@mediterra-group.dz',
                'phone' => '+213551990011',
                'restaurant_name' => 'Mediterra Hospitality',
                'subject' => 'Enterprise onboarding inquiry for 4 locations',
                'message' => 'We operate four dining concepts in Algiers and Constantine and would like an enterprise plan consultation.',
                'locale' => 'fr',
                'status' => 'new',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Phase 7: Seed Demo Cash Registers & Cashier/Supervisor Accounts
        $cashierRoleId = DB::table('roles')->where('name', 'cashier')->value('id');
        if ($cashierRoleId && ! DB::table('users')->where('email', 'pos.cashier@elyasmine.local')->exists()) {
            $cashierId = DB::table('users')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'name' => 'Meriem Mansouri',
                'email' => 'pos.cashier@elyasmine.local',
                'phone' => '+213550445566',
                'email_verified_at' => $now,
                'password' => Hash::make('CashierStrong!2026#'),
                'account_scope' => AccountScope::TENANT_MEMBER->value,
                'status' => UserStatus::ACTIVE->value,
                'locale' => 'fr',
                'mfa_enabled' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('restaurant_memberships')->insert([
                'restaurant_id' => $restaurantId,
                'user_id' => $cashierId,
                'role_id' => $cashierRoleId,
                'status' => MembershipStatus::ACTIVE->value,
                'joined_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if (! DB::table('cash_registers')->where('restaurant_id', $restaurantId)->exists()) {
            DB::table('cash_registers')->insert([
                [
                    'uuid' => (string) Str::uuid(),
                    'restaurant_id' => $restaurantId,
                    'code' => 'POS-01',
                    'name' => json_encode(['en' => 'Main Counter Register', 'fr' => 'Caisse Principale', 'ar' => 'صندوق الاستقبال الرئيسي'], JSON_UNESCAPED_UNICODE),
                    'location' => 'Front Desk',
                    'is_active' => true,
                    'requires_shift' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'uuid' => (string) Str::uuid(),
                    'restaurant_id' => $restaurantId,
                    'code' => 'POS-02',
                    'name' => json_encode(['en' => 'Terrace Register', 'fr' => 'Caisse Terrasse', 'ar' => 'صندوق الشرفة'], JSON_UNESCAPED_UNICODE),
                    'location' => 'Patio',
                    'is_active' => true,
                    'requires_shift' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);
        }
    }
}
