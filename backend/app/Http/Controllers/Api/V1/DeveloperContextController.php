<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\AuditLog;
use App\Models\Restaurant;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeveloperContextController extends Controller
{
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'user' => new UserResource($user),
            'roles' => $user->platformRoles()->pluck('name'),
            'permissions' => $user->platformPermissionNames(),
        ]);
    }

    public function systemHealth(): JsonResponse
    {
        $dbVersion = null;
        try {
            $row = DB::selectOne('SELECT VERSION() AS version');
            $dbVersion = $row->version ?? null;
        } catch (\Throwable) {
            $dbVersion = 'unavailable';
        }

        return response()->json([
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'database_driver' => config('database.default'),
            'database_version' => $dbVersion,
            'realtime_driver' => config('restaurant_os.realtime.kds_driver'),
            'counts' => [
                'restaurants' => Restaurant::query()->count(),
                'users' => User::query()->count(),
                'audit_logs' => AuditLog::query()->count(),
                'security_events' => SecurityEvent::query()->count(),
            ],
        ]);
    }
}
