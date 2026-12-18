<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MenuThemeSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $themes = [
            [
                'code' => 'atelier_editorial',
                'name' => [
                    'en' => 'Atelier Editorial',
                    'fr' => 'Atelier Editorial',
                    'ar' => 'أتيليه التحريري',
                ],
                'description' => [
                    'en' => 'Clean warm ivory editorial grid built for fine casual dining and cafes.',
                    'fr' => 'Grille editoriale ivoire epuree pour bistros modernes et cafes.',
                    'ar' => 'تصميم تحريري دافئ مخصص للمطاعم العصرية والمقاهي.',
                ],
                'default_schema' => [
                    'schema_version' => 1,
                    'tier' => 'standard',
                    'palette' => [
                        'background' => '#FAF8F5',
                        'surface' => '#FFFFFF',
                        'primary' => '#18181B',
                        'accent' => '#B45309',
                        'text' => '#18181B',
                        'muted' => '#71717A',
                    ],
                    'typography' => [
                        'heading_font' => 'Playfair Display',
                        'body_font' => 'Plus Jakarta Sans',
                        'arabic_font' => 'Cairo',
                    ],
                    'layout' => [
                        'category_style' => 'sticky_pills',
                        'card_style' => 'elevated_horizontal',
                        'image_position' => 'right',
                        'columns_desktop' => 2,
                        'columns_tv' => 3,
                    ],
                    'sections' => [
                        ['id' => 'header', 'type' => 'header', 'visible' => true, 'show_logo' => true, 'show_search' => true],
                        ['id' => 'promo_banner', 'type' => 'banner', 'visible' => true],
                        ['id' => 'categories', 'type' => 'category_nav', 'visible' => true],
                        ['id' => 'catalog', 'type' => 'product_grid', 'visible' => true],
                        ['id' => 'footer', 'type' => 'footer', 'visible' => true, 'show_hours' => true],
                    ],
                    'animations' => [
                        'preset' => 'subtle_fade',
                        'duration_ms' => 260,
                    ],
                ],
            ],
            [
                'code' => 'bistro_noir',
                'name' => [
                    'en' => 'Bistro Noir',
                    'fr' => 'Bistro Noir',
                    'ar' => 'بيسترو نوار',
                ],
                'description' => [
                    'en' => 'High-contrast dark slate presentation suited for steakhouses and evening lounges.',
                    'fr' => 'Presentation sombre a fort contraste pour grilladeries et restaurants du soir.',
                    'ar' => 'تصميم داكن عالي التباين مناسب لمطاعم المشاوي والسهرات.',
                ],
                'default_schema' => [
                    'schema_version' => 1,
                    'tier' => 'pro',
                    'palette' => [
                        'background' => '#09090B',
                        'surface' => '#18181B',
                        'primary' => '#F4F4F5',
                        'accent' => '#D97706',
                        'text' => '#FAFAFA',
                        'muted' => '#A1A1AA',
                    ],
                    'typography' => [
                        'heading_font' => 'Cormorant Garamond',
                        'body_font' => 'Inter',
                        'arabic_font' => 'Cairo',
                    ],
                    'layout' => [
                        'category_style' => 'tabs_underline',
                        'card_style' => 'bordered_compact',
                        'image_position' => 'top',
                        'columns_desktop' => 3,
                        'columns_tv' => 4,
                    ],
                    'sections' => [
                        ['id' => 'header', 'type' => 'header', 'visible' => true, 'show_logo' => true, 'show_search' => true],
                        ['id' => 'featured', 'type' => 'featured_row', 'visible' => true],
                        ['id' => 'categories', 'type' => 'category_nav', 'visible' => true],
                        ['id' => 'catalog', 'type' => 'product_grid', 'visible' => true],
                        ['id' => 'footer', 'type' => 'footer', 'visible' => true, 'show_hours' => true],
                    ],
                    'animations' => [
                        'preset' => 'slide_up',
                        'duration_ms' => 240,
                    ],
                ],
            ],
            [
                'code' => 'mediterranean_fresh',
                'name' => [
                    'en' => 'Mediterranean Fresh',
                    'fr' => 'Fraicheur Mediterraneenne',
                    'ar' => 'نضارة المتوسط',
                ],
                'description' => [
                    'en' => 'Crisp white and botanical emerald theme tailored for fast-casual and seafood.',
                    'fr' => 'Theme blanc lumineux et emeraude pour restauration rapide haut de gamme.',
                    'ar' => 'تصميم أبيض وزمردي مشرق للمطاعم السريعة الراقية والمأكولات البحرية.',
                ],
                'default_schema' => [
                    'schema_version' => 1,
                    'tier' => 'standard',
                    'palette' => [
                        'background' => '#F8FAFC',
                        'surface' => '#FFFFFF',
                        'primary' => '#0F172A',
                        'accent' => '#059669',
                        'text' => '#0F172A',
                        'muted' => '#64748B',
                    ],
                    'typography' => [
                        'heading_font' => 'Plus Jakarta Sans',
                        'body_font' => 'Inter',
                        'arabic_font' => 'Cairo',
                    ],
                    'layout' => [
                        'category_style' => 'sticky_pills',
                        'card_style' => 'clean_photo_card',
                        'image_position' => 'top',
                        'columns_desktop' => 3,
                        'columns_tv' => 4,
                    ],
                    'sections' => [
                        ['id' => 'header', 'type' => 'header', 'visible' => true, 'show_logo' => true, 'show_search' => true],
                        ['id' => 'promo_banner', 'type' => 'banner', 'visible' => true],
                        ['id' => 'categories', 'type' => 'category_nav', 'visible' => true],
                        ['id' => 'catalog', 'type' => 'product_grid', 'visible' => true],
                        ['id' => 'footer', 'type' => 'footer', 'visible' => true, 'show_hours' => true],
                    ],
                    'animations' => [
                        'preset' => 'none',
                        'duration_ms' => 180,
                    ],
                ],
            ],
        ];

        foreach ($themes as $theme) {
            DB::table('menu_themes')->updateOrInsert(
                ['code' => $theme['code']],
                [
                    'name' => json_encode($theme['name'], JSON_UNESCAPED_UNICODE),
                    'description' => json_encode($theme['description'], JSON_UNESCAPED_UNICODE),
                    'is_system' => true,
                    'is_active' => true,
                    'default_schema' => json_encode($theme['default_schema'], JSON_UNESCAPED_UNICODE),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }
    }
}
