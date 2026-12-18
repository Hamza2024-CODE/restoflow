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
                'model_3d_path' => '/models/les-jumelles-mezze.glb',
                'model_3d_config' => json_encode(['auto_rotate' => true, 'scale' => 1.0]),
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
                'model_3d_path' => '/models/dar-lamb-platter.glb',
                'model_3d_config' => json_encode(['auto_rotate' => true, 'scale' => 1.0]),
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

        // Phase 11 Demo Enhancement: Full Live Seed for "Restaurant Les Jumelles" (Oran, Algeria)
        $this->seedRestaurantLesJumelles($now, $devId, $ownerRoleId, $kitchenRoleId, $cashierRoleId);
    }

    private function seedRestaurantLesJumelles(mixed $now, ?int $devId, ?int $ownerRoleId, ?int $kitchenRoleId, ?int $cashierRoleId): void
    {
        $ownerEmail = 'owner@lesjumelles.local';
        $ownerId = DB::table('users')->where('email', $ownerEmail)->value('id');
        if (! $ownerId) {
            $ownerId = DB::table('users')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'name' => 'Amine Les Jumelles',
                'email' => $ownerEmail,
                'phone' => '+213770189910',
                'email_verified_at' => $now,
                'password' => Hash::make('JumellesOwner!2026#'),
                'account_scope' => AccountScope::TENANT_MEMBER->value,
                'status' => UserStatus::ACTIVE->value,
                'locale' => 'fr',
                'mfa_enabled' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $kitchenId = DB::table('users')->where('email', 'kitchen@lesjumelles.local')->value('id');
        if (! $kitchenId) {
            $kitchenId = DB::table('users')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'name' => 'Chef Mourad',
                'email' => 'kitchen@lesjumelles.local',
                'phone' => '+213770189911',
                'email_verified_at' => $now,
                'password' => Hash::make('JumellesKitchen!2026#'),
                'account_scope' => AccountScope::TENANT_MEMBER->value,
                'status' => UserStatus::ACTIVE->value,
                'locale' => 'ar',
                'mfa_enabled' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $cashierId = DB::table('users')->where('email', 'cashier@lesjumelles.local')->value('id');
        if (! $cashierId) {
            $cashierId = DB::table('users')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'name' => 'Sarah Caissiere',
                'email' => 'cashier@lesjumelles.local',
                'phone' => '+213770189912',
                'email_verified_at' => $now,
                'password' => Hash::make('JumellesCashier!2026#'),
                'account_scope' => AccountScope::TENANT_MEMBER->value,
                'status' => UserStatus::ACTIVE->value,
                'locale' => 'fr',
                'mfa_enabled' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $restId = DB::table('restaurants')->where('slug', 'les-jumelles')->value('id');
        if (! $restId) {
            $restId = DB::table('restaurants')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'slug' => 'les-jumelles',
                'name' => 'Restaurant Les Jumelles',
                'translations' => json_encode([
                    'en' => [
                        'name' => 'Restaurant Les Jumelles',
                        'description' => 'Where the sea and gastronomy meet — Front de mer, Oran',
                    ],
                    'fr' => [
                        'name' => 'Restaurant Les Jumelles',
                        'description' => 'Là où la mer et la gastronomie se rencontrent — Front de mer, Oran',
                    ],
                    'ar' => [
                        'name' => 'مطعم التوأمتين — Les Jumelles',
                        'description' => 'حيث يلتقي البحر بفن الطهي الأصيل — الواجهة البحرية، وهران',
                    ],
                ], JSON_UNESCAPED_UNICODE),
                'legal_name' => 'SARL Restaurant Les Jumelles Oran',
                'cover_path' => '/images/les-jumelles-banner.jpg',
                'email' => 'contact@lesjumelles-oran.dz',
                'phone' => '0770 18 99 10',
                'secondary_phone' => '042 30 50 26',
                'website' => 'https://www.instagram.com/restaurant_jumelles/',
                'address_line' => '19 Rue Larbi Bentayeb, Front de Mer',
                'city' => 'TEBASSI · Oran',
                'postal_code' => '03510',
                'country_code' => 'DZ',
                'commercial_register_number' => 'RC-31-0148209B24',
                'tax_id_number' => 'NIF-002431014820911',
                'currency_code' => 'DZD',
                'currency_minor_unit' => 2,
                'default_locale' => 'fr',
                'timezone' => 'Africa/Algiers',
                'status' => RestaurantStatus::ACTIVE->value,
                'approved_at' => $now,
                'approved_by' => $devId,
                'opening_hours' => json_encode([
                    'monday' => ['open' => '12:00', 'close' => '23:30', 'closed' => false],
                    'tuesday' => ['open' => '12:00', 'close' => '23:30', 'closed' => false],
                    'wednesday' => ['open' => '12:00', 'close' => '23:30', 'closed' => false],
                    'thursday' => ['open' => '12:00', 'close' => '23:30', 'closed' => false],
                    'friday' => ['open' => '14:00', 'close' => '23:59', 'closed' => false],
                    'saturday' => ['open' => '12:00', 'close' => '23:30', 'closed' => false],
                    'sunday' => ['open' => '12:00', 'close' => '23:30', 'closed' => false],
                ]),
                'metadata' => json_encode([
                    'cuisine_type' => 'Restaurant Algérien · Poissons & Gastronomie Front de Mer',
                    'instagram_url' => 'https://www.instagram.com/restaurant_jumelles/',
                    'facebook_url' => 'https://www.facebook.com/Restaurantlesjumelles31/',
                    'maps_url' => 'https://www.google.com/maps/search/?api=1&query=Restaurant+les+jumelles+19+Rue+Larbi+Bentayeb+Oran',
                ], JSON_UNESCAPED_UNICODE),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if ($ownerRoleId) {
            DB::table('restaurant_memberships')->updateOrInsert(
                ['restaurant_id' => $restId, 'user_id' => $ownerId],
                ['role_id' => $ownerRoleId, 'status' => MembershipStatus::ACTIVE->value, 'joined_at' => $now, 'created_at' => $now, 'updated_at' => $now]
            );
        }
        if ($kitchenRoleId) {
            DB::table('restaurant_memberships')->updateOrInsert(
                ['restaurant_id' => $restId, 'user_id' => $kitchenId],
                ['role_id' => $kitchenRoleId, 'status' => MembershipStatus::ACTIVE->value, 'invited_by' => $ownerId, 'joined_at' => $now, 'created_at' => $now, 'updated_at' => $now]
            );
        }
        if ($cashierRoleId) {
            DB::table('restaurant_memberships')->updateOrInsert(
                ['restaurant_id' => $restId, 'user_id' => $cashierId],
                ['role_id' => $cashierRoleId, 'status' => MembershipStatus::ACTIVE->value, 'invited_by' => $ownerId, 'joined_at' => $now, 'created_at' => $now, 'updated_at' => $now]
            );
        }

        DB::table('restaurant_settings')->updateOrInsert(
            ['restaurant_id' => $restId],
            [
                'tax_rate_bps' => 900,
                'tax_inclusive' => true,
                'service_charge_bps' => 0,
                'order_prefix' => 'JUM',
                'auto_accept_orders' => false,
                'allow_dine_in' => true,
                'allow_takeaway' => true,
                'allow_pickup' => true,
                'require_customer_phone' => false,
                'kds_sound_enabled' => true,
                'kds_sound_profile' => 'chime_standard',
                'kds_auto_refresh_seconds' => 5,
                'printer_paper_width_mm' => 80,
                'supported_locales' => json_encode(['ar', 'fr', 'en']),
                'online_payment_enabled' => false,
                'cash_payment_enabled' => true,
                'pos_require_open_register' => true,
                'pos_allow_partial_payment' => false,
                'pos_allow_takeaway_anonymous' => true,
                'future_modules' => json_encode(config('restaurant_os.future_modules')),
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );

        $proPlan = DB::table('plans')->where('code', 'professional')->first();
        if ($proPlan && ! DB::table('subscriptions')->where('restaurant_id', $restId)->exists()) {
            DB::table('subscriptions')->insert([
                'uuid' => (string) Str::uuid(),
                'restaurant_id' => $restId,
                'plan_id' => $proPlan->id,
                'status' => SubscriptionStatus::ACTIVE->value,
                'billing_cycle' => 'monthly',
                'activation_method' => 'manual_developer',
                'price_minor' => $proPlan->price_monthly_minor,
                'currency_code' => $proPlan->currency_code,
                'starts_at' => $now,
                'ends_at' => $now->copy()->addMonths(3),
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

        // Kitchen stations
        if (! DB::table('kitchen_stations')->where('restaurant_id', $restId)->exists()) {
            $stGeneral = DB::table('kitchen_stations')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'restaurant_id' => $restId,
                'code' => 'GENERAL',
                'name' => json_encode(['en' => 'General Kitchen', 'fr' => 'Cuisine Générale', 'ar' => 'المطبخ العام'], JSON_UNESCAPED_UNICODE),
                'color' => '#3B82F6',
                'icon' => 'Utensils',
                'is_default' => true,
                'is_active' => true,
                'sort_order' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $stGrill = DB::table('kitchen_stations')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'restaurant_id' => $restId,
                'code' => 'GRILL',
                'name' => json_encode(['en' => 'Seafront Fish & Grill', 'fr' => 'Grillade & Poissons', 'ar' => 'مشويات السمك'], JSON_UNESCAPED_UNICODE),
                'color' => '#F59E0B',
                'icon' => 'Flame',
                'is_default' => false,
                'is_active' => true,
                'sort_order' => 2,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $stHot = DB::table('kitchen_stations')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'restaurant_id' => $restId,
                'code' => 'HOT_KITCHEN',
                'name' => json_encode(['en' => 'Paella & Hot Cuisine', 'fr' => 'Paella & Cuisine Chaude', 'ar' => 'البايلا والطهي الساخن'], JSON_UNESCAPED_UNICODE),
                'color' => '#06B6D4',
                'icon' => 'ChefHat',
                'is_default' => false,
                'is_active' => true,
                'sort_order' => 3,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $stGeneral = DB::table('kitchen_stations')->where('restaurant_id', $restId)->where('code', 'GENERAL')->value('id');
            $stGrill = DB::table('kitchen_stations')->where('restaurant_id', $restId)->where('code', 'GRILL')->value('id') ?: $stGeneral;
            $stHot = DB::table('kitchen_stations')->where('restaurant_id', $restId)->where('code', 'HOT_KITCHEN')->value('id') ?: $stGeneral;
        }

        // Menu + Categories + Gourmet Seafood & Algerian Menu
        if (! DB::table('menus')->where('restaurant_id', $restId)->exists()) {
            $theme = DB::table('menu_themes')->where('code', 'atelier_editorial')->first();
            $schema = $theme ? json_decode($theme->default_schema, true) : ['schema_version' => 1];
            $schema['branding']['banner_image_path'] = '/images/les-jumelles-banner.jpg';
            $schema['branding']['banner_title'] = [
                'en' => 'Les Jumelles — Oran Seafront Gastronomy',
                'fr' => 'Les Jumelles — Là où la mer et la gastronomie se rencontrent',
                'ar' => 'مطعم التوأمتين — حيث يلتقي البحر بفن الطهي',
            ];
            $schema['branding']['banner_subtitle'] = [
                'en' => '19 Rue Larbi Bentayeb, Oran · Open 12:00 – 23:30 · Tel: 0770 18 99 10',
                'fr' => '19 Rue Larbi Bentayeb, Front de mer Oran · Ouvert 12:00 – 23:30 · Tél : 0770 18 99 10',
                'ar' => '19 شارع العربي بن طيب، الواجهة البحرية وهران · 12:00 – 23:30 · هاتف: 0770189910',
            ];
            $schemaJson = json_encode($schema, JSON_UNESCAPED_UNICODE);

            $menuId = DB::table('menus')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'restaurant_id' => $restId,
                'theme_id' => $theme?->id,
                'name' => json_encode(['en' => 'Les Jumelles Carte', 'fr' => 'Carte Les Jumelles', 'ar' => 'قائمة التوأمتين'], JSON_UNESCAPED_UNICODE),
                'slug' => 'carte-les-jumelles',
                'is_default' => true,
                'is_active' => true,
                'status' => 'published',
                'display_mode' => 'standard',
                'default_locale' => 'fr',
                'draft_config' => $schemaJson,
                'published_config' => $schemaJson,
                'published_version' => 1,
                'published_at' => $now,
                'published_by' => $ownerId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('menu_versions')->insert([
                'restaurant_id' => $restId,
                'menu_id' => $menuId,
                'version_number' => 1,
                'config_json' => $schemaJson,
                'change_summary' => 'Carte officielle Front de Mer Oran',
                'created_by' => $ownerId,
                'is_published' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $catStarters = DB::table('categories')->insertGetId([
                'restaurant_id' => $restId,
                'menu_id' => $menuId,
                'kitchen_station_id' => $stGeneral,
                'name' => json_encode(['en' => 'Seafront Starters & Salads', 'fr' => 'Entrées & Salades', 'ar' => 'المقبلات والسلطات'], JSON_UNESCAPED_UNICODE),
                'description' => json_encode(['en' => 'Fresh coastal starters served daily', 'fr' => 'Entrées fraîches préparées chaque jour', 'ar' => 'مقبلات بحرية طازجة تحضر يومياً'], JSON_UNESCAPED_UNICODE),
                'sort_order' => 1,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $catFish = DB::table('categories')->insertGetId([
                'restaurant_id' => $restId,
                'menu_id' => $menuId,
                'kitchen_station_id' => $stGrill,
                'name' => json_encode(['en' => 'Grilled Fish & Seafood', 'fr' => 'Poissons & Grillades Mer', 'ar' => 'الأسماك والمشويات البحرية'], JSON_UNESCAPED_UNICODE),
                'description' => json_encode(['en' => 'Mediterranean daily catch flame-seared', 'fr' => 'Pêche du jour grillée à la braise', 'ar' => 'صيد البحر المتوسط الطازج مشوي على الجمر'], JSON_UNESCAPED_UNICODE),
                'sort_order' => 2,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $catPaella = DB::table('categories')->insertGetId([
                'restaurant_id' => $restId,
                'menu_id' => $menuId,
                'kitchen_station_id' => $stHot,
                'name' => json_encode(['en' => 'Signature Paella & Algerian Dishes', 'fr' => 'Paella & Spécialités Maison', 'ar' => 'البايلا وأطباق الدار'], JSON_UNESCAPED_UNICODE),
                'description' => json_encode(['en' => 'Saffron paella and authentic Algerian plates', 'fr' => 'Paella au safran et recettes algériennes signatures', 'ar' => 'بايلا بالزعفران وأطباق جزائرية أصيلة'], JSON_UNESCAPED_UNICODE),
                'sort_order' => 3,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $catDrinks = DB::table('categories')->insertGetId([
                'restaurant_id' => $restId,
                'menu_id' => $menuId,
                'kitchen_station_id' => $stGeneral,
                'name' => json_encode(['en' => 'Desserts & Drinks', 'fr' => 'Desserts & Boissons', 'ar' => 'التحلية والمشروبات'], JSON_UNESCAPED_UNICODE),
                'description' => json_encode(['en' => 'Sweet finales and cold coastal refreshments', 'fr' => 'Douceurs et rafraîchissements maison', 'ar' => 'حلويات ومشروبات منعشة'], JSON_UNESCAPED_UNICODE),
                'sort_order' => 4,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $itemsSpec = [
                [
                    'cat' => $catStarters,
                    'station' => $stGeneral,
                    'sku' => 'JUM-ENT-01',
                    'name' => ['en' => 'Crispy Shrimp Bourek Duo', 'fr' => 'Bourek aux Crevettes & Fromage', 'ar' => 'بوراك بالجمبري والجبن'],
                    'desc' => ['en' => 'Golden pastry rolls filled with Oran coast shrimp, parsley, and aged cheese.', 'fr' => 'Feuilles croustillantes garnies de crevettes fraîches, persil et fromage fondant.', 'ar' => 'رقائق مقرمشة محشوة بالجمبري الطازج والجبن والليمون.'],
                    'price' => 75000,
                    'prep' => 10,
                    'cal' => 380,
                    'featured' => false,
                    'img' => '/images/dish-mezze-feast.jpg',
                    'glb' => '/models/les-jumelles-mezze.glb',
                ],
                [
                    'cat' => $catStarters,
                    'station' => $stGeneral,
                    'sku' => 'JUM-ENT-02',
                    'name' => ['en' => 'Front de Mer Coastal Salad', 'fr' => 'Salade Front de Mer', 'ar' => 'سلطة الواجهة البحرية'],
                    'desc' => ['en' => 'Mixed greens, smoked calamari, cherry tomatoes, olives, citrus vinaigrette.', 'fr' => 'Jeunes pousses, anneaux de calamars, tomates cerises et vinaigrette citron.', 'ar' => 'خضار طازجة مع حبار مشوي وزيتون وتتبيلة الليمون.'],
                    'price' => 95000,
                    'prep' => 8,
                    'cal' => 310,
                    'featured' => false,
                    'img' => '/images/dish-mezze-feast.jpg',
                    'glb' => '/models/les-jumelles-mezze.glb',
                ],
                [
                    'cat' => $catFish,
                    'station' => $stGrill,
                    'sku' => 'JUM-POI-01',
                    'name' => ['en' => 'Grilled Mediterranean Sea Bream', 'fr' => 'Dorade Royale Grillée', 'ar' => 'سمك الدوراد الملكي المشوي'],
                    'desc' => ['en' => 'Whole flame-grilled sea bream with king prawns, charred lemon, and roasted garlic herb oil.', 'fr' => 'Dorade royale entière grillée sur braise avec gambas, citron grillé et légumes.', 'ar' => 'سمكة دوراد كاملة مشوية مع القمرون والخضار وصلصة الثوم والليمون.'],
                    'price' => 240000,
                    'prep' => 20,
                    'cal' => 620,
                    'featured' => true,
                    'img' => '/images/les-jumelles-seafood.jpg',
                    'glb' => '/models/les-jumelles-seafood.glb',
                    'vars' => [
                        ['name' => ['en' => 'Solo Plate (500g)', 'fr' => 'Assiette Individuelle', 'ar' => 'طبق فردي'], 'price' => 240000, 'default' => true],
                        ['name' => ['en' => 'Shared Seafront Duo', 'fr' => 'Duo Front de Mer', 'ar' => 'طبق مزدوج لشخصين'], 'price' => 450000, 'default' => false],
                    ],
                    'extras' => [
                        ['name' => ['en' => 'Extra King Prawns (3 pcs)', 'fr' => 'Sup. Gambas Grillées (3 pcs)', 'ar' => 'إضافة جمبري مشوي'], 'price' => 65000],
                    ],
                ],
                [
                    'cat' => $catFish,
                    'station' => $stGrill,
                    'sku' => 'JUM-POI-02',
                    'name' => ['en' => 'Oran Mixed Fisherman Grill', 'fr' => 'Assiette Pêcheur Front de Mer', 'ar' => 'مشكل الصياد البحري'],
                    'desc' => ['en' => 'Red mullet, calamari, prawns, sautéed vegetables, and coastal chermoula sauce.', 'fr' => 'Rougets, calamars, gambas grillées et sauce chermoula maison.', 'ar' => 'تشكيلة أسماك وجمبري وحبار مشوية مع صلصة الشرمولة الوهرانية.'],
                    'price' => 360000,
                    'prep' => 25,
                    'cal' => 840,
                    'featured' => true,
                    'img' => '/images/les-jumelles-seafood.jpg',
                    'glb' => '/models/les-jumelles-seafood.glb',
                ],
                [
                    'cat' => $catPaella,
                    'station' => $stHot,
                    'sku' => 'JUM-PAE-01',
                    'name' => ['en' => 'Royal Seafood Saffron Paella', 'fr' => 'Paella Royale aux Fruits de Mer', 'ar' => 'بايلا ملكية بفواكه البحر'],
                    'desc' => ['en' => 'Slow-simmered saffron bomba rice with mussels, calamari rings, prawns, and peppers.', 'fr' => 'Riz safrané mijoté aux moules, anneaux de calamars, gambas et poivrons grillés.', 'ar' => 'أرز بالزعفران مطهو على مهل مع المحار والحبار والقمرون والفلفل المشوي.'],
                    'price' => 280000,
                    'prep' => 25,
                    'cal' => 790,
                    'featured' => true,
                    'img' => '/images/les-jumelles-paella.jpg',
                    'glb' => '/models/les-jumelles-paella.glb',
                    'vars' => [
                        ['name' => ['en' => 'Classic Pan (1 Person)', 'fr' => 'Poêle Individuelle', 'ar' => 'طبق فردي'], 'price' => 280000, 'default' => true],
                        ['name' => ['en' => 'Grand Duo Pan (2 Persons)', 'fr' => 'Grande Poêle Duo', 'ar' => 'طاجين بايلا لشخصين'], 'price' => 520000, 'default' => false],
                    ],
                    'extras' => [
                        ['name' => ['en' => 'Extra Mussels & Aioli', 'fr' => 'Sup. Moules & Aïoli', 'ar' => 'إضافة محار وصلصة ثوم'], 'price' => 50000],
                    ],
                ],
                [
                    'cat' => $catPaella,
                    'station' => $stHot,
                    'sku' => 'JUM-ALG-01',
                    'name' => ['en' => 'Les Jumelles Royal Lamb Dish', 'fr' => 'Souris d’Agneau Confite Maison', 'ar' => 'طبق اللحم المطبوخ على الطريقة الجزائرية'],
                    'desc' => ['en' => 'Slow-braised spiced lamb with caramelized onions and seasonal herbs.', 'fr' => 'Agneau confit aux épices douces, légumes rôtis et jus parfumé.', 'ar' => 'لحم ضأن مطهو بالتوابل الأصيلة مع خضار موسمية.'],
                    'price' => 250000,
                    'prep' => 20,
                    'cal' => 740,
                    'featured' => false,
                    'img' => '/images/dish-lamb-platter.jpg',
                    'glb' => '/models/dar-lamb-platter.glb',
                ],
                [
                    'cat' => $catDrinks,
                    'station' => $stGeneral,
                    'sku' => 'JUM-DRS-01',
                    'name' => ['en' => 'Warm Dark Chocolate Fondant', 'fr' => 'Fondant au Chocolat Chaud', 'ar' => 'فوندون الشوكولاتة الساخن'],
                    'desc' => ['en' => 'Molten chocolate cake paired with vanilla bean glaze.', 'fr' => 'Cœur coulant au chocolat noir servi tiède avec crème vanille.', 'ar' => 'كيكة الشوكولاتة الساخنة بحشوة ذائبة مع الفانيليا.'],
                    'price' => 65000,
                    'prep' => 12,
                    'cal' => 450,
                    'featured' => false,
                    'img' => '/images/les-jumelles-banner.jpg',
                    'glb' => '/models/les-jumelles-dessert.glb',
                ],
                [
                    'cat' => $catDrinks,
                    'station' => $stGeneral,
                    'sku' => 'JUM-DRK-01',
                    'name' => ['en' => 'Fresh Oran Mint Lemonade', 'fr' => 'Citronnade Fraîche à la Menthe', 'ar' => 'عصير ليمون بالنعناع الطازج'],
                    'desc' => ['en' => 'Hand-pressed lemon juice with crushed garden mint leaves.', 'fr' => 'Citrons pressés minute avec menthe fraîche du jardin.', 'ar' => 'ليمون طازج معصور يدوياً مع أوراق النعناع.'],
                    'price' => 35000,
                    'prep' => 5,
                    'cal' => 110,
                    'featured' => false,
                    'img' => '/images/les-jumelles-banner.jpg',
                    'glb' => '/models/les-jumelles-dessert.glb',
                ],
            ];

            $insertedProducts = [];
            foreach ($itemsSpec as $idx => $spec) {
                $pid = DB::table('products')->insertGetId([
                    'uuid' => (string) Str::uuid(),
                    'restaurant_id' => $restId,
                    'category_id' => $spec['cat'],
                    'kitchen_station_id' => $spec['station'],
                    'sku' => $spec['sku'],
                    'name' => json_encode($spec['name'], JSON_UNESCAPED_UNICODE),
                    'description' => json_encode($spec['desc'], JSON_UNESCAPED_UNICODE),
                    'base_price_minor' => $spec['price'],
                    'prep_time_minutes' => $spec['prep'],
                    'calories' => $spec['cal'],
                    'tags' => json_encode(['halal', $spec['featured'] ? 'signature' : 'fresh']),
                    'model_3d_path' => $spec['glb'],
                    'model_3d_config' => json_encode(['auto_rotate' => true, 'scale' => 1.0]),
                    'is_available' => true,
                    'is_featured' => $spec['featured'],
                    'sort_order' => $idx + 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::table('product_images')->insert([
                    'restaurant_id' => $restId,
                    'product_id' => $pid,
                    'disk' => 'public',
                    'path' => $spec['img'],
                    'is_primary' => true,
                    'sort_order' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                foreach ($spec['vars'] ?? [] as $vIdx => $var) {
                    DB::table('product_variations')->insert([
                        'restaurant_id' => $restId,
                        'product_id' => $pid,
                        'name' => json_encode($var['name'], JSON_UNESCAPED_UNICODE),
                        'pricing_mode' => 'override',
                        'price_minor' => $var['price'],
                        'price_delta_minor' => 0,
                        'is_default' => $var['default'],
                        'is_available' => true,
                        'sort_order' => $vIdx + 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                foreach ($spec['extras'] ?? [] as $eIdx => $ext) {
                    DB::table('product_extras')->insert([
                        'restaurant_id' => $restId,
                        'product_id' => $pid,
                        'extra_group_name' => json_encode(['en' => 'Accompaniments', 'fr' => 'Suppléments', 'ar' => 'إضافات'], JSON_UNESCAPED_UNICODE),
                        'name' => json_encode($ext['name'], JSON_UNESCAPED_UNICODE),
                        'price_minor' => $ext['price'],
                        'max_quantity' => 5,
                        'is_available' => true,
                        'sort_order' => $eIdx + 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                $insertedProducts[$spec['sku']] = ['id' => $pid, 'cat' => $spec['cat'], 'name' => $spec['name'], 'price' => $spec['price'], 'station' => $spec['station'], 'featured' => $spec['featured']];
            }

            foreach ([$catStarters, $catFish, $catPaella, $catDrinks] as $sIdx => $cid) {
                DB::table('menu_categories')->insert([
                    'restaurant_id' => $restId,
                    'menu_id' => $menuId,
                    'category_id' => $cid,
                    'sort_order' => $sIdx + 1,
                    'is_visible' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $pSort = 1;
            foreach ($insertedProducts as $info) {
                DB::table('menu_products')->insert([
                    'restaurant_id' => $restId,
                    'menu_id' => $menuId,
                    'category_id' => $info['cat'],
                    'product_id' => $info['id'],
                    'sort_order' => $pSort++,
                    'is_visible' => true,
                    'is_featured' => $info['featured'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        $menuId = DB::table('menus')->where('restaurant_id', $restId)->value('id');

        // Tables & QR codes
        if (! DB::table('restaurant_tables')->where('restaurant_id', $restId)->exists()) {
            $t1 = DB::table('restaurant_tables')->insertGetId([
                'restaurant_id' => $restId,
                'code' => 'T-01',
                'name' => json_encode(['en' => 'Seafront Terrace 01', 'fr' => 'Terrasse Mer 01', 'ar' => 'تراس البحر 01'], JSON_UNESCAPED_UNICODE),
                'zone' => 'Front de Mer',
                'capacity' => 4,
                'status' => 'available',
                'is_active' => true,
                'sort_order' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('restaurant_tables')->insert([
                [
                    'restaurant_id' => $restId,
                    'code' => 'T-02',
                    'name' => json_encode(['en' => 'Seafront Terrace 02', 'fr' => 'Terrasse Mer 02', 'ar' => 'تراس البحر 02'], JSON_UNESCAPED_UNICODE),
                    'zone' => 'Front de Mer',
                    'capacity' => 6,
                    'status' => 'occupied',
                    'is_active' => true,
                    'sort_order' => 2,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'restaurant_id' => $restId,
                    'code' => 'T-03',
                    'name' => json_encode(['en' => 'Panoramic Hall 01', 'fr' => 'Salle Panorama 01', 'ar' => 'القاعة البانورامية 01'], JSON_UNESCAPED_UNICODE),
                    'zone' => 'Salle Principale',
                    'capacity' => 4,
                    'status' => 'available',
                    'is_active' => true,
                    'sort_order' => 3,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'restaurant_id' => $restId,
                    'code' => 'T-04',
                    'name' => json_encode(['en' => 'Family Salon VIP', 'fr' => 'Salon Famille VIP', 'ar' => 'جناح العائلات VIP'], JSON_UNESCAPED_UNICODE),
                    'zone' => 'Salon Privé',
                    'capacity' => 8,
                    'status' => 'available',
                    'is_active' => true,
                    'sort_order' => 4,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);
        }

        $t1 = DB::table('restaurant_tables')->where('restaurant_id', $restId)->where('code', 'T-01')->value('id');

        if ($menuId && ! DB::table('qr_codes')->where('restaurant_id', $restId)->exists()) {
            $qrMainToken = hash('sha256', 'les-jumelles-main-qr-seed');
            $qrTableToken = hash('sha256', 'les-jumelles-table-01-qr-seed');
            DB::table('qr_codes')->insert([
                [
                    'uuid' => (string) Str::uuid(),
                    'restaurant_id' => $restId,
                    'table_id' => null,
                    'menu_id' => $menuId,
                    'qr_type' => 'restaurant',
                    'label' => 'Entrée Principale — Front de Mer',
                    'token' => $qrMainToken,
                    'target_path' => '/q/'.$qrMainToken,
                    'scan_count' => 14,
                    'is_active' => true,
                    'created_by' => $ownerId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'uuid' => (string) Str::uuid(),
                    'restaurant_id' => $restId,
                    'table_id' => $t1,
                    'menu_id' => $menuId,
                    'qr_type' => 'table',
                    'label' => 'Table T-01 Terrasse Mer',
                    'token' => $qrTableToken,
                    'target_path' => '/q/'.$qrTableToken,
                    'scan_count' => 6,
                    'is_active' => true,
                    'created_by' => $ownerId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);
        }

        // Cash registers + 1 active open shift so POS works immediately out of the box
        if (! DB::table('cash_registers')->where('restaurant_id', $restId)->exists()) {
            DB::table('cash_registers')->insert([
                [
                    'uuid' => (string) Str::uuid(),
                    'restaurant_id' => $restId,
                    'code' => 'POS-01',
                    'name' => json_encode(['en' => 'Main Seafront Counter', 'fr' => 'Caisse Principale Front de Mer', 'ar' => 'صندوق الاستقبال الرئيسي'], JSON_UNESCAPED_UNICODE),
                    'location' => 'Accueil & Salle',
                    'is_active' => true,
                    'requires_shift' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'uuid' => (string) Str::uuid(),
                    'restaurant_id' => $restId,
                    'code' => 'POS-02',
                    'name' => json_encode(['en' => 'Terrace Quick Bar', 'fr' => 'Caisse Terrasse', 'ar' => 'صندوق التراس السريع'], JSON_UNESCAPED_UNICODE),
                    'location' => 'Terrasse Mer',
                    'is_active' => true,
                    'requires_shift' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);
        }

        $reg1Id = DB::table('cash_registers')->where('restaurant_id', $restId)->where('code', 'POS-01')->value('id');
        if ($reg1Id && ! DB::table('cash_register_sessions')->where('restaurant_id', $restId)->exists()) {
            DB::table('cash_register_sessions')->insert([
                'uuid' => (string) Str::uuid(),
                'restaurant_id' => $restId,
                'cash_register_id' => $reg1Id,
                'opened_by' => $ownerId,
                'status' => 'open',
                'currency_code' => 'DZD',
                'opening_balance_minor' => 2000000,
                'expected_cash_minor' => 2000000,
                'opened_at' => $now->copy()->subHours(2),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Backfill real 3D GLB model paths on existing demo dishes if not already set
        $glbMap = [
            'DEY-STR-01' => '/models/les-jumelles-mezze.glb',
            'DEY-GRL-01' => '/models/dar-lamb-platter.glb',
            'JUM-ENT-01' => '/models/les-jumelles-mezze.glb',
            'JUM-ENT-02' => '/models/les-jumelles-mezze.glb',
            'JUM-POI-01' => '/models/les-jumelles-seafood.glb',
            'JUM-POI-02' => '/models/les-jumelles-seafood.glb',
            'JUM-PAE-01' => '/models/les-jumelles-paella.glb',
            'JUM-ALG-01' => '/models/dar-lamb-platter.glb',
            'JUM-DRS-01' => '/models/les-jumelles-dessert.glb',
            'JUM-DRK-01' => '/models/les-jumelles-dessert.glb',
        ];
        foreach ($glbMap as $sku => $glbPath) {
            DB::table('products')
                ->where('sku', $sku)
                ->whereNull('model_3d_path')
                ->update([
                    'model_3d_path' => $glbPath,
                    'model_3d_config' => json_encode(['auto_rotate' => true, 'scale' => 1.0]),
                ]);
        }

        // Two live demo kitchen orders so KDS screen immediately shows realistic tickets to test
        $dorade = DB::table('products')->where('restaurant_id', $restId)->where('sku', 'JUM-POI-01')->first();
        $paella = DB::table('products')->where('restaurant_id', $restId)->where('sku', 'JUM-PAE-01')->first();
        $bourek = DB::table('products')->where('restaurant_id', $restId)->where('sku', 'JUM-ENT-01')->first();
        $mixGrill = DB::table('products')->where('restaurant_id', $restId)->where('sku', 'JUM-POI-02')->first();

        if ($dorade && $paella && $bourek && $mixGrill) {
            $ord1Id = DB::table('orders')->where('restaurant_id', $restId)->where('order_number', 'JUM-2026-101')->value('id');
            if (! $ord1Id) {
                $ord1Id = DB::table('orders')->insertGetId([
                    'uuid' => (string) Str::uuid(),
                    'restaurant_id' => $restId,
                    'table_id' => $t1,
                    'order_number' => 'JUM-2026-101',
                    'tracking_token' => hash('sha256', 'jumelles-demo-order-101'),
                    'order_type' => 'dine_in',
                    'status' => 'pending',
                    'priority' => 'high',
                    'priority_score' => 210,
                    'priority_reason' => 'vip_table',
                    'customer_name' => 'Walid K.',
                    'customer_phone' => '0550123456',
                    'table_label_snapshot' => 'T-01',
                    'currency_code' => 'DZD',
                    'subtotal_minor' => $dorade->base_price_minor + $paella->base_price_minor,
                    'total_minor' => $dorade->base_price_minor + $paella->base_price_minor,
                    'payment_method' => 'cash',
                    'payment_status' => 'unpaid',
                    'customer_notes' => 'Bien grillée sans trop de sel',
                    'estimated_prep_minutes' => 20,
                    'kitchen_received_at' => $now->copy()->subMinutes(4),
                    'locale' => 'fr',
                    'created_at' => $now->copy()->subMinutes(4),
                    'updated_at' => $now,
                ]);
            }

            if (! DB::table('order_items')->where('order_id', $ord1Id)->exists()) {
                DB::table('order_items')->insert([
                    [
                        'restaurant_id' => $restId,
                        'order_id' => $ord1Id,
                        'product_id' => $dorade->id,
                        'kitchen_station_id' => $dorade->kitchen_station_id,
                        'product_name_snapshot' => $dorade->name,
                        'unit_price_minor' => $dorade->base_price_minor,
                        'quantity' => 1,
                        'line_total_minor' => $dorade->base_price_minor,
                        'kitchen_status' => 'pending',
                        'requires_kitchen' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                    [
                        'restaurant_id' => $restId,
                        'order_id' => $ord1Id,
                        'product_id' => $paella->id,
                        'kitchen_station_id' => $paella->kitchen_station_id,
                        'product_name_snapshot' => $paella->name,
                        'unit_price_minor' => $paella->base_price_minor,
                        'quantity' => 1,
                        'line_total_minor' => $paella->base_price_minor,
                        'kitchen_status' => 'pending',
                        'requires_kitchen' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                ]);
            }

            $ord2Id = DB::table('orders')->where('restaurant_id', $restId)->where('order_number', 'JUM-2026-102')->value('id');
            if (! $ord2Id) {
                $ord2Id = DB::table('orders')->insertGetId([
                    'uuid' => (string) Str::uuid(),
                    'restaurant_id' => $restId,
                    'table_id' => null,
                    'order_number' => 'JUM-2026-102',
                    'tracking_token' => hash('sha256', 'jumelles-demo-order-102'),
                    'order_type' => 'takeaway',
                    'status' => 'preparing',
                    'priority' => 'normal',
                    'priority_score' => 130,
                    'customer_name' => 'Rania M.',
                    'customer_phone' => '0661445588',
                    'currency_code' => 'DZD',
                    'subtotal_minor' => $bourek->base_price_minor + $mixGrill->base_price_minor,
                    'total_minor' => $bourek->base_price_minor + $mixGrill->base_price_minor,
                    'payment_method' => 'cash',
                    'payment_status' => 'paid',
                    'estimated_prep_minutes' => 18,
                    'kitchen_received_at' => $now->copy()->subMinutes(10),
                    'accepted_at' => $now->copy()->subMinutes(9),
                    'preparing_at' => $now->copy()->subMinutes(7),
                    'locale' => 'fr',
                    'created_at' => $now->copy()->subMinutes(10),
                    'updated_at' => $now,
                ]);
            }

            if (! DB::table('order_items')->where('order_id', $ord2Id)->exists()) {
                DB::table('order_items')->insert([
                    [
                        'restaurant_id' => $restId,
                        'order_id' => $ord2Id,
                        'product_id' => $bourek->id,
                        'kitchen_station_id' => $bourek->kitchen_station_id,
                        'product_name_snapshot' => $bourek->name,
                        'unit_price_minor' => $bourek->base_price_minor,
                        'quantity' => 1,
                        'line_total_minor' => $bourek->base_price_minor,
                        'kitchen_status' => 'completed',
                        'requires_kitchen' => true,
                        'started_at' => $now->copy()->subMinutes(7),
                        'completed_at' => $now->copy()->subMinutes(3),
                        'prep_duration_seconds' => 240,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                    [
                        'restaurant_id' => $restId,
                        'order_id' => $ord2Id,
                        'product_id' => $mixGrill->id,
                        'kitchen_station_id' => $mixGrill->kitchen_station_id,
                        'product_name_snapshot' => $mixGrill->name,
                        'unit_price_minor' => $mixGrill->base_price_minor,
                        'quantity' => 1,
                        'line_total_minor' => $mixGrill->base_price_minor,
                        'kitchen_status' => 'preparing',
                        'requires_kitchen' => true,
                        'started_at' => $now->copy()->subMinutes(6),
                        'completed_at' => null,
                        'prep_duration_seconds' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                ]);
            }
        }
    }
}
