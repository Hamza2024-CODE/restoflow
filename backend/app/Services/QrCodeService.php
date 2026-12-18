<?php

namespace App\Services;

use App\Enums\QrType;
use App\Enums\RestaurantStatus;
use App\Models\Menu;
use App\Models\PromotionalCampaign;
use App\Models\QrCode;
use App\Models\QrScanLog;
use App\Models\Restaurant;
use App\Models\RestaurantSetting;
use App\Models\RestaurantTable;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QrCodeService
{
    public function __construct(
        private readonly MenuRenderingService $menuRenderer,
        private readonly SecurityAuditService $audit,
    ) {}

    public function create(Restaurant $restaurant, array $data, User $actor, Request $request): QrCode
    {
        $type = QrType::from($data['qr_type']);
        $tableId = isset($data['table_id']) ? (int) $data['table_id'] : null;
        $menuId = isset($data['menu_id']) ? (int) $data['menu_id'] : null;
        $campaignId = isset($data['campaign_id']) ? (int) $data['campaign_id'] : null;

        if ($type === QrType::TABLE) {
            if ($tableId === null) {
                throw ValidationException::withMessages(['table_id' => ['A table selection is required for table QR codes.']]);
            }
            $tableOwned = RestaurantTable::withoutGlobalScopes()
                ->where('restaurant_id', $restaurant->id)
                ->whereNull('deleted_at')
                ->where('id', $tableId)
                ->exists();
            if (! $tableOwned) {
                throw ValidationException::withMessages(['table_id' => ['The selected table does not belong to this restaurant.']]);
            }
        } else {
            $tableId = null;
        }

        if ($menuId !== null) {
            $menuOwned = Menu::withoutGlobalScopes()
                ->where('restaurant_id', $restaurant->id)
                ->whereNull('deleted_at')
                ->where('id', $menuId)
                ->exists();
            if (! $menuOwned) {
                throw ValidationException::withMessages(['menu_id' => ['The selected menu does not belong to this restaurant.']]);
            }
        }

        if ($campaignId !== null) {
            $campaignOwned = PromotionalCampaign::withoutGlobalScopes()
                ->where('restaurant_id', $restaurant->id)
                ->whereNull('deleted_at')
                ->where('id', $campaignId)
                ->exists();
            if (! $campaignOwned) {
                throw ValidationException::withMessages(['campaign_id' => ['The selected campaign does not belong to this restaurant.']]);
            }
        }

        $token = $this->generateUniqueToken();

        return DB::transaction(function () use ($restaurant, $data, $type, $tableId, $menuId, $campaignId, $token, $actor, $request) {
            $qr = QrCode::create([
                'restaurant_id' => $restaurant->id,
                'table_id' => $tableId,
                'menu_id' => $menuId,
                'campaign_id' => $campaignId,
                'qr_type' => $type,
                'label' => trim((string) $data['label']),
                'token' => $token,
                'target_path' => '/q/'.$token,
                'scan_count' => 0,
                'is_active' => true,
                'created_by' => $actor->id,
            ]);

            $this->audit->recordAudit(
                'qr.created',
                'restaurant_user',
                $actor,
                $restaurant->id,
                QrCode::class,
                $qr->id,
                null,
                ['qr_type' => $type->value, 'label' => $qr->label, 'table_id' => $tableId],
                $request
            );

            return $qr->fresh(['table', 'menu']);
        });
    }

    public function regenerate(QrCode $qrCode, User $actor, Request $request): QrCode
    {
        $newToken = $this->generateUniqueToken();
        $oldHashPrefix = substr($qrCode->token, 0, 8);

        $qrCode->forceFill([
            'token' => $newToken,
            'target_path' => '/q/'.$newToken,
            'is_active' => true,
            'revoked_at' => null,
        ])->save();

        $this->audit->recordAudit(
            'qr.regenerated',
            'restaurant_user',
            $actor,
            $qrCode->restaurant_id,
            QrCode::class,
            $qrCode->id,
            ['token_prefix' => $oldHashPrefix],
            ['token_prefix' => substr($newToken, 0, 8)],
            $request
        );

        return $qrCode->fresh(['table', 'menu']);
    }

    public function revoke(QrCode $qrCode, User $actor, Request $request): QrCode
    {
        $qrCode->forceFill([
            'is_active' => false,
            'revoked_at' => now(),
        ])->save();

        $this->audit->recordAudit(
            'qr.revoked',
            'restaurant_user',
            $actor,
            $qrCode->restaurant_id,
            QrCode::class,
            $qrCode->id,
            ['is_active' => true],
            ['is_active' => false],
            $request
        );

        return $qrCode->fresh(['table', 'menu']);
    }

    /**
     * Resolves a scanned public QR token into published menu data + sanitized table & ordering capability context.
     *
     * @return array<string, mixed>|null
     */
    public function resolvePublicToken(string $token, Request $request, ?string $locale = null, bool $recordTelemetry = true): ?array
    {
        if (! preg_match('/^[a-f0-9]{64}$/i', $token)) {
            return null;
        }

        $qr = QrCode::withoutGlobalScopes()
            ->where('token', $token)
            ->where('is_active', true)
            ->whereNull('revoked_at')
            ->first();

        if (! $qr) {
            return null;
        }

        $restaurant = Restaurant::query()
            ->where('id', $qr->restaurant_id)
            ->whereIn('status', [RestaurantStatus::ACTIVE->value, RestaurantStatus::APPROVED->value])
            ->first();

        if (! $restaurant) {
            return null;
        }

        $table = null;
        if ($qr->qr_type === QrType::TABLE) {
            if (! $qr->table_id) {
                return null;
            }
            $table = RestaurantTable::withoutGlobalScopes()
                ->where('restaurant_id', $restaurant->id)
                ->where('id', $qr->table_id)
                ->whereNull('deleted_at')
                ->where('is_active', true)
                ->where('status', '!=', 'disabled')
                ->first();

            if (! $table) {
                return null;
            }
        }

        $menuSlug = null;
        if ($qr->menu_id) {
            $boundMenu = Menu::withoutGlobalScopes()
                ->where('restaurant_id', $restaurant->id)
                ->whereNull('deleted_at')
                ->find($qr->menu_id);
            if (! $boundMenu) {
                return null;
            }
            $menuSlug = $boundMenu->slug;
        }

        $menuPayload = $this->menuRenderer->resolvePublicMenu($restaurant->slug, $menuSlug);
        if ($menuPayload === null) {
            return null;
        }

        if ($recordTelemetry) {
            DB::transaction(function () use ($qr, $restaurant, $table, $request, $locale): void {
                QrCode::withoutGlobalScopes()->where('id', $qr->id)->update([
                    'scan_count' => DB::raw('scan_count + 1'),
                    'last_scanned_at' => now(),
                ]);

                QrScanLog::create([
                    'restaurant_id' => $restaurant->id,
                    'qr_code_id' => $qr->id,
                    'table_id' => $table?->id,
                    'ip_hash' => hash_hmac('sha256', (string) $request->ip(), (string) config('app.key')),
                    'user_agent' => $request->userAgent() ? mb_substr((string) $request->userAgent(), 0, 500) : null,
                    'locale' => $locale ?? app()->getLocale(),
                    'scanned_at' => now(),
                ]);
            });
        }

        $settings = RestaurantSetting::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->first();

        return [
            'qr' => [
                'uuid' => $qr->uuid,
                'token' => $qr->token,
                'qr_type' => $qr->qr_type->value,
                'label' => $qr->label,
                'table' => $table ? [
                    'code' => $table->code,
                    'name' => $table->name,
                    'zone' => $table->zone,
                    'capacity' => $table->capacity,
                    'status' => $table->status,
                ] : null,
            ],
            'ordering' => [
                'allow_dine_in' => $settings ? (bool) $settings->allow_dine_in : true,
                'allow_takeaway' => $settings ? (bool) $settings->allow_takeaway : true,
                'allow_pickup' => $settings ? (bool) $settings->allow_pickup : true,
                'require_customer_phone' => $settings ? (bool) $settings->require_customer_phone : true,
                'cash_payment_enabled' => $settings ? (bool) $settings->cash_payment_enabled : true,
                'online_payment_enabled' => $settings ? (bool) $settings->online_payment_enabled : false,
                'tax_rate_bps' => (int) ($settings?->tax_rate_bps ?? 0),
                'tax_inclusive' => $settings ? (bool) $settings->tax_inclusive : false,
                'service_charge_bps' => (int) ($settings?->service_charge_bps ?? 0),
            ],
            ...$menuPayload,
        ];
    }

    public function buildPublicUrl(QrCode $qrCode): string
    {
        return url('/q/'.$qrCode->token);
    }

    private function generateUniqueToken(): string
    {
        do {
            $token = bin2hex(random_bytes(32));
        } while (QrCode::withoutGlobalScopes()->where('token', $token)->exists());

        return $token;
    }
}
