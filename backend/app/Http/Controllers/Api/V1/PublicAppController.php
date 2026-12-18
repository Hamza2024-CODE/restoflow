<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Mobile & PWA Distribution Metadata Controller.
 * Reports exact binary release availability honestly without fabricating missing APK binaries.
 */
class PublicAppController extends Controller
{
    public function catalog(): JsonResponse
    {
        $apps = [
            $this->inspectRelease(
                slug: 'restaurant-manager',
                name: 'RestoFlow Manager',
                packageId: 'com.restaurantos.manager',
                apkRelativePath: 'releases/restaurant-manager.apk',
                sourcePath: 'mobile/restaurant_manager',
                pwaStartUrl: '/app',
                roles: ['restaurant_owner', 'restaurant_manager', 'cashier', 'supervisor']
            ),
            $this->inspectRelease(
                slug: 'kitchen-display',
                name: 'RestoFlow Kitchen',
                packageId: 'com.restaurantos.kitchen',
                apkRelativePath: 'releases/kitchen-display.apk',
                sourcePath: 'mobile/kitchen_display',
                pwaStartUrl: '/restaurant/kitchen',
                roles: ['kitchen_manager', 'kitchen_staff', 'restaurant_manager']
            ),
        ];

        return response()->json([
            'data' => $apps,
            'pwa' => [
                'manifest_url' => '/manifest.webmanifest',
                'ios_install_mode' => 'safari_add_to_home_screen',
                'android_install_mode' => 'pwa_or_apk',
            ],
        ]);
    }

    public function download(string $app): BinaryFileResponse|JsonResponse|Response
    {
        $map = [
            'restaurant-manager' => ['path' => 'releases/restaurant-manager.apk', 'filename' => 'RestoFlow-Manager.apk'],
            'kitchen-display' => ['path' => 'releases/kitchen-display.apk', 'filename' => 'RestoFlow-Kitchen.apk'],
        ];

        if (! isset($map[$app])) {
            return response()->json(['message' => 'Unknown application artifact.'], 404);
        }

        $rel = $map[$app];
        $disk = Storage::disk('public');
        if (! $disk->exists($rel['path'])) {
            return response()->json([
                'message' => 'Pre-built Android APK binary has not been uploaded to this server yet. Use the Flutter source project or iOS/Android PWA installation.',
                'apk_available' => false,
                'source_path' => $app === 'restaurant-manager' ? 'mobile/restaurant_manager' : 'mobile/kitchen_display',
            ], 404);
        }

        return response()->download($disk->path($rel['path']), $rel['filename'], [
            'Content-Type' => 'application/vnd.android.package-archive',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    /**
     * @param  array<int, string>  $roles
     * @return array<string, mixed>
     */
    private function inspectRelease(
        string $slug,
        string $name,
        string $packageId,
        string $apkRelativePath,
        string $sourcePath,
        string $pwaStartUrl,
        array $roles
    ): array {
        $disk = Storage::disk('public');
        $exists = $disk->exists($apkRelativePath);
        $fullPath = $exists ? $disk->path($apkRelativePath) : null;

        return [
            'slug' => $slug,
            'name' => $name,
            'package_id' => $packageId,
            'version' => '1.0.0',
            'min_android_sdk' => 23,
            'apk_available' => $exists,
            'status' => $exists ? 'apk_ready' : 'source_ready_build_required',
            'download_url' => $exists ? url("/api/v1/public/apps/{$slug}/download") : null,
            'size_bytes' => ($exists && $fullPath) ? filesize($fullPath) : null,
            'sha256' => ($exists && $fullPath) ? hash_file('sha256', $fullPath) : null,
            'source_path' => $sourcePath,
            'pwa_start_url' => $pwaStartUrl,
            'ios_support' => 'Add to Home Screen (Safari PWA)',
            'supported_roles' => $roles,
        ];
    }
}
