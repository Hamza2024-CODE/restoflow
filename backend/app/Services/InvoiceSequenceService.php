<?php

namespace App\Services;

use App\Models\InvoiceSequence;
use App\Models\PlatformSetting;
use App\Models\Restaurant;
use App\Models\RestaurantSetting;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Atomic, tenant-scoped sequential invoice number generator.
 * Guarantees uniqueness per (restaurant_id, document_type, sequence_year) under concurrent transactions.
 */
class InvoiceSequenceService
{
    /**
     * Allocate the next consecutive sequence number for a customer invoice or credit note.
     *
     * @return array{number: string, prefix: string, year: int, sequence: int, format: string}
     */
    public function allocateCustomerNumber(Restaurant $restaurant, string $documentType = 'commercial_invoice', ?int $year = null): array
    {
        $targetYear = $year ?? (int) now()->format('Y');

        return DB::transaction(function () use ($restaurant, $documentType, $targetYear): array {
            $settings = RestaurantSetting::withoutGlobalScopes()
                ->where('restaurant_id', $restaurant->id)
                ->first();

            $defaultPrefix = match ($documentType) {
                'credit_note' => (string) ($settings?->credit_note_prefix ?: config('restaurant_os.invoicing.default_credit_note_prefix', 'CN')),
                'simplified_receipt' => 'REC',
                default => (string) ($settings?->invoice_prefix ?: config('restaurant_os.invoicing.default_invoice_prefix', 'INV')),
            };

            $prefix = mb_strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', $defaultPrefix) ?: 'INV');
            $format = (string) ($settings?->invoice_number_format ?: config('restaurant_os.invoicing.default_number_format', '{PREFIX}-{YYYY}-{SEQ:6}'));

            $row = $this->lockOrCreateSequenceRow($restaurant->id, $documentType, $targetYear, $prefix, $format);

            $allocatedSeq = (int) $row->next_number;
            $effectivePrefix = $row->prefix ?: $prefix;
            $effectiveFormat = $row->format_pattern ?: $format;

            $row->next_number = $allocatedSeq + 1;
            $row->save();

            return [
                'number' => $this->formatNumber($effectiveFormat, $effectivePrefix, $targetYear, $allocatedSeq),
                'prefix' => $effectivePrefix,
                'year' => $targetYear,
                'sequence' => $allocatedSeq,
                'format' => $effectiveFormat,
            ];
        });
    }

    /**
     * Allocate a platform-wide B2B SaaS invoice number completely separate from restaurant tenant sequences.
     */
    public function allocatePlatformInvoiceNumber(?int $year = null): string
    {
        $targetYear = $year ?? (int) now()->format('Y');

        return DB::transaction(function () use ($targetYear): string {
            $billingSetting = PlatformSetting::query()->where('key', 'platform.billing')->first();
            $prefix = mb_strtoupper(preg_replace(
                '/[^A-Za-z0-9_-]/',
                '',
                (string) ($billingSetting?->value['invoice_prefix'] ?? config('restaurant_os.billing.platform_invoice_prefix', 'PLAT'))
            ) ?: 'PLAT');

            $settingKey = 'platform.invoice_sequence.'.$targetYear;

            $row = PlatformSetting::query()->where('key', $settingKey)->lockForUpdate()->first();
            if (! $row) {
                try {
                    PlatformSetting::query()->create([
                        'key' => $settingKey,
                        'group' => 'billing',
                        'value' => ['next_number' => 1],
                        'is_encrypted' => false,
                    ]);
                } catch (QueryException) {
                    // Concurrent creation race: lock existing row below
                }

                $row = PlatformSetting::query()->where('key', $settingKey)->lockForUpdate()->firstOrFail();
            }

            $value = is_array($row->value) ? $row->value : ['next_number' => 1];
            $allocatedSeq = max(1, (int) ($value['next_number'] ?? 1));

            $row->value = ['next_number' => $allocatedSeq + 1];
            $row->save();

            return $this->formatNumber('{PREFIX}-{YYYY}-{SEQ:6}', $prefix, $targetYear, $allocatedSeq);
        });
    }

    private function lockOrCreateSequenceRow(
        int $restaurantId,
        string $documentType,
        int $year,
        string $prefix,
        string $format
    ): InvoiceSequence {
        $row = InvoiceSequence::withoutGlobalScopes()
            ->where('restaurant_id', $restaurantId)
            ->where('document_type', $documentType)
            ->where('sequence_year', $year)
            ->lockForUpdate()
            ->first();

        if ($row) {
            return $row;
        }

        try {
            InvoiceSequence::withoutGlobalScopes()->create([
                'restaurant_id' => $restaurantId,
                'document_type' => $documentType,
                'sequence_year' => $year,
                'prefix' => $prefix,
                'format_pattern' => $format,
                'next_number' => 1,
            ]);
        } catch (QueryException) {
            // Lost insert race under concurrent requests; acquire locked row inserted by peer
        }

        return InvoiceSequence::withoutGlobalScopes()
            ->where('restaurant_id', $restaurantId)
            ->where('document_type', $documentType)
            ->where('sequence_year', $year)
            ->lockForUpdate()
            ->firstOrFail();
    }

    public function formatNumber(string $pattern, string $prefix, int $year, int $sequence): string
    {
        $cleanPattern = preg_replace('/[^A-Za-z0-9{}:_-]/', '', $pattern) ?: '{PREFIX}-{YYYY}-{SEQ:6}';

        $result = str_replace(
            ['{PREFIX}', '{YYYY}', '{YY}'],
            [$prefix, sprintf('%04d', $year), substr(sprintf('%04d', $year), -2)],
            $cleanPattern
        );

        $result = preg_replace_callback('/\{SEQ(?::(\d+))?\}/', function (array $matches) use ($sequence): string {
            $pad = isset($matches[1]) ? min(12, max(1, (int) $matches[1])) : 6;

            return str_pad((string) $sequence, $pad, '0', STR_PAD_LEFT);
        }, $result) ?? $result;

        if (! str_contains($cleanPattern, '{SEQ')) {
            $result .= '-'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT);
        }

        return mb_substr($result, 0, 40);
    }
}
