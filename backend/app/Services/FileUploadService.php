<?php

namespace App\Services;

use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FileUploadService
{
    private const ALLOWED_IMAGE_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function __construct(
        private readonly SecurityAuditService $audit,
    ) {}

    /**
     * Validates real magic-byte MIME type, non-empty size, safe folder path, and raster image dimensions.
     */
    public function storeTenantImage(
        UploadedFile $file,
        Restaurant $restaurant,
        string $folder,
        User $actor,
        Request $request,
        int $maxKilobytes = 3072,
    ): string {
        if (! $file->isValid()) {
            throw ValidationException::withMessages(['file' => ['Uploaded file is invalid.']]);
        }

        if ($file->getSize() === false || $file->getSize() <= 0) {
            throw ValidationException::withMessages(['file' => ['Uploaded file cannot be empty.']]);
        }

        if ($file->getSize() > $maxKilobytes * 1024) {
            throw ValidationException::withMessages(['file' => ["Image exceeds {$maxKilobytes} KB limit."]]);
        }

        if (str_contains($folder, '..') || str_contains($folder, "\0")) {
            $this->audit->recordSecurityEvent('invalid_upload_blocked', 'high', $actor, $restaurant->id, $request, [
                'reason' => 'path_traversal_attempt',
                'folder' => $folder,
            ]);
            throw ValidationException::withMessages(['file' => ['Invalid target upload directory.']]);
        }

        $realPath = $file->getRealPath();
        $finfo = $realPath ? finfo_open(FILEINFO_MIME_TYPE) : false;
        $detectedMime = ($finfo && $realPath) ? finfo_file($finfo, $realPath) : null;
        if ($finfo) {
            finfo_close($finfo);
        }

        if (! is_string($detectedMime) || ! array_key_exists($detectedMime, self::ALLOWED_IMAGE_MIMES)) {
            $this->audit->recordSecurityEvent('invalid_upload_blocked', 'high', $actor, $restaurant->id, $request, [
                'detected_mime' => $detectedMime,
                'client_mime' => $file->getClientMimeType(),
                'folder' => $folder,
            ]);

            throw ValidationException::withMessages([
                'file' => ['Only genuine JPEG, PNG, or WebP images are permitted.'],
            ]);
        }

        $imageInfo = $realPath ? @getimagesize($realPath) : false;
        if ($imageInfo === false || ($imageInfo[0] ?? 0) < 1 || ($imageInfo[1] ?? 0) < 1) {
            $this->audit->recordSecurityEvent('invalid_upload_blocked', 'high', $actor, $restaurant->id, $request, [
                'reason' => 'getimagesize_failed',
                'detected_mime' => $detectedMime,
            ]);

            throw ValidationException::withMessages([
                'file' => ['Uploaded file failed image integrity verification.'],
            ]);
        }

        $extension = self::ALLOWED_IMAGE_MIMES[$detectedMime];
        $safeFolder = trim(preg_replace('/[^a-z0-9_-]/i', '', $folder) ?: 'media', '/');
        $filename = Str::uuid()->toString().'.'.$extension;
        $directory = "tenants/{$restaurant->id}/{$safeFolder}";

        $stored = Storage::disk('public')->putFileAs($directory, $file, $filename);
        if ($stored === false || ! is_string($stored)) {
            throw ValidationException::withMessages(['file' => ['Failed to store uploaded image on disk.']]);
        }

        return $stored;
    }

    public function deletePublicFile(?string $path, ?Restaurant $restaurant = null): void
    {
        if (empty($path) || str_contains($path, '..')) {
            return;
        }

        if ($restaurant !== null && ! str_starts_with($path, "tenants/{$restaurant->id}/")) {
            return;
        }

        if (Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }
}
