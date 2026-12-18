<?php

namespace App\Services;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Validates and sanitizes Menu Studio JSON configurations.
 * Strictly prohibits arbitrary HTML, CSS, JavaScript, or unsafe URLs.
 */
class MenuStudioSchemaValidator
{
    private const ALLOWED_HEADING_FONTS = [
        'Playfair Display',
        'Cormorant Garamond',
        'Plus Jakarta Sans',
        'Inter',
        'Lora',
        'DM Sans',
        'Cairo',
    ];

    private const ALLOWED_BODY_FONTS = [
        'Plus Jakarta Sans',
        'Inter',
        'DM Sans',
        'Cairo',
        'Tajawal',
    ];

    private const ALLOWED_ARABIC_FONTS = [
        'Cairo',
        'Tajawal',
    ];

    private const ALLOWED_CATEGORY_STYLES = ['sticky_pills', 'tabs_underline', 'sidebar_list'];

    private const ALLOWED_CARD_STYLES = ['elevated_horizontal', 'bordered_compact', 'clean_photo_card', 'minimal_text'];

    private const ALLOWED_IMAGE_POSITIONS = ['left', 'right', 'top', 'hidden'];

    private const ALLOWED_BUTTON_STYLES = ['rounded', 'pill', 'sharp'];

    private const ALLOWED_SECTION_TYPES = ['header', 'banner', 'featured_row', 'category_nav', 'product_grid', 'promo_block', 'footer'];

    private const ALLOWED_ANIMATIONS = ['none', 'subtle_fade', 'slide_up', 'scale_in'];

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function validateAndSanitize(array $config): array
    {
        $this->rejectDangerousPayloads($config);

        $validator = Validator::make($config, [
            'schema_version' => ['required', 'integer', 'in:1'],
            'tier' => ['nullable', 'string', 'in:standard,pro'],

            'palette' => ['required', 'array'],
            'palette.background' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'palette.surface' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'palette.primary' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'palette.accent' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'palette.text' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'palette.muted' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],

            'typography' => ['required', 'array'],
            'typography.heading_font' => ['required', Rule::in(self::ALLOWED_HEADING_FONTS)],
            'typography.body_font' => ['required', Rule::in(self::ALLOWED_BODY_FONTS)],
            'typography.arabic_font' => ['required', Rule::in(self::ALLOWED_ARABIC_FONTS)],

            'layout' => ['required', 'array'],
            'layout.category_style' => ['required', Rule::in(self::ALLOWED_CATEGORY_STYLES)],
            'layout.card_style' => ['required', Rule::in(self::ALLOWED_CARD_STYLES)],
            'layout.image_position' => ['required', Rule::in(self::ALLOWED_IMAGE_POSITIONS)],
            'layout.button_style' => ['nullable', Rule::in(self::ALLOWED_BUTTON_STYLES)],
            'layout.columns_desktop' => ['required', 'integer', 'min:1', 'max:4'],
            'layout.columns_tv' => ['nullable', 'integer', 'min:2', 'max:4'],
            'layout.show_logo' => ['nullable', 'boolean'],
            'layout.show_search' => ['nullable', 'boolean'],
            'layout.show_prices' => ['nullable', 'boolean'],
            'layout.show_descriptions' => ['nullable', 'boolean'],
            'layout.show_prep_time' => ['nullable', 'boolean'],

            'branding' => ['nullable', 'array'],
            'branding.logo_position' => ['nullable', Rule::in(['start', 'center'])],
            'branding.banner_image_path' => ['nullable', 'string', 'max:500'],
            'branding.banner_title' => ['nullable', 'array'],
            'branding.banner_subtitle' => ['nullable', 'array'],

            'sections' => ['required', 'array', 'min:1', 'max:12'],
            'sections.*.id' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9_-]+$/i'],
            'sections.*.type' => ['required', Rule::in(self::ALLOWED_SECTION_TYPES)],
            'sections.*.visible' => ['required', 'boolean'],
            'sections.*.show_logo' => ['nullable', 'boolean'],
            'sections.*.show_search' => ['nullable', 'boolean'],
            'sections.*.show_hours' => ['nullable', 'boolean'],
            'sections.*.title' => ['nullable', 'array'],
            'sections.*.subtitle' => ['nullable', 'array'],

            'animations' => ['required', 'array'],
            'animations.preset' => ['required', Rule::in(self::ALLOWED_ANIMATIONS)],
            'animations.duration_ms' => ['required', 'integer', 'min:100', 'max:600'],
        ]);

        $validated = $validator->validate();

        // Sanitize all free-text fields via strip_tags and validate safe relative asset paths
        if (isset($validated['branding'])) {
            if (! empty($validated['branding']['banner_image_path'])) {
                $path = (string) $validated['branding']['banner_image_path'];
                if (str_contains($path, '..') || preg_match('/^(javascript|data):/i', $path)) {
                    throw ValidationException::withMessages(['draft_config.branding.banner_image_path' => ['Invalid banner path.']]);
                }
            }
            foreach (['banner_title', 'banner_subtitle'] as $key) {
                if (isset($validated['branding'][$key]) && is_array($validated['branding'][$key])) {
                    $validated['branding'][$key] = $this->sanitizeLocalizedMap($validated['branding'][$key]);
                }
            }
        }

        $validated['sections'] = array_values(array_map(function (array $section) {
            foreach (['title', 'subtitle'] as $textKey) {
                if (isset($section[$textKey]) && is_array($section[$textKey])) {
                    $section[$textKey] = $this->sanitizeLocalizedMap($section[$textKey]);
                }
            }

            return $section;
        }, $validated['sections']));

        return $validated;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function rejectDangerousPayloads(array $data): void
    {
        $forbiddenKeys = ['custom_css', 'custom_js', 'raw_html', 'script', 'onclick', 'onerror', 'onload'];
        array_walk_recursive($data, function ($value, $key) use ($forbiddenKeys): void {
            if (is_string($key) && in_array(mb_strtolower($key), $forbiddenKeys, true)) {
                throw ValidationException::withMessages(['draft_config' => ["Unsupported or unsafe key [{$key}] in Menu Studio schema."]]);
            }

            if (is_string($value) && preg_match('/<\s*script|javascript:|onerror\s*=|onload\s*=/i', $value)) {
                throw ValidationException::withMessages(['draft_config' => ['Executable code or script tags are forbidden in Menu Studio configuration.']]);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $map
     * @return array<string, string>
     */
    private function sanitizeLocalizedMap(array $map): array
    {
        $clean = [];
        foreach (['en', 'fr', 'ar'] as $loc) {
            if (isset($map[$loc]) && is_string($map[$loc])) {
                $clean[$loc] = mb_substr(trim(strip_tags($map[$loc])), 0, 240);
            }
        }

        return $clean;
    }
}
