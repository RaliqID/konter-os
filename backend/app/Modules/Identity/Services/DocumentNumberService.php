<?php

namespace App\Modules\Identity\Services;

use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Alokasi nomor dokumen tanpa lompatan (N-3 · spec.md §6.10).
 *
 * Wajib dipanggil DI DALAM transaksi bisnis: counter naik bersama transaksi,
 * jadi rollback ikut membatalkan nomornya (tidak ada nomor bolong).
 * Format: {doc_type}/{branch_code}/{YYYYMM}/{seq}.
 */
final class DocumentNumberService
{
    private const RETRY_LIMIT = 3;

    public function next(string $tenantId, string $branchId, string $docType, ?string $businessDate = null): string
    {
        $period = $this->periodOf($businessDate);
        $branchCode = (string) DB::connection('pgsql_migrator')->table('branches')
            ->where('tenant_id', $tenantId)
            ->where('id', $branchId)
            ->value('code');

        if ($branchCode === '') {
            throw new \RuntimeException("Cabang {$branchId} tidak ditemukan untuk tenant {$tenantId}.");
        }

        $connection = DB::getDefaultConnection();

        for ($attempt = 1; $attempt <= self::RETRY_LIMIT; $attempt++) {
            try {
                $row = DB::connection($connection)->selectOne(
                    <<<'SQL'
                        INSERT INTO document_counters (tenant_id, branch_id, doc_type, period, last_no)
                        VALUES (?, ?, ?, ?, 1)
                        ON CONFLICT (tenant_id, branch_id, doc_type, period)
                        DO UPDATE SET last_no = document_counters.last_no + 1
                        RETURNING last_no
                    SQL,
                    [$tenantId, $branchId, $docType, $period],
                );

                $sequence = (int) ($row->last_no ?? 0);

                return sprintf('%s/%s/%s/%06d', $docType, $branchCode, $period, $sequence);
            } catch (UniqueConstraintViolationException|QueryException $exception) {
                // Dua request paralel bisa menabrak pada INSERT pertama; ulangi beberapa kali.
                if ($attempt === self::RETRY_LIMIT) {
                    throw $exception;
                }
            }
        }

        throw new \RuntimeException('Gagal mengalokasikan nomor dokumen setelah beberapa percobaan.');
    }

    /**
     * Tanggal bisnis memakai cut-off tenant (D-010, spec.md §6.1).
     */
    public function businessDate(string $tenantId, ?\DateTimeImmutable $now = null): string
    {
        $row = DB::connection('pgsql_migrator')->table('tenants')->where('id', $tenantId)->first();
        $cutoff = $row?->business_cutoff_time;

        $clock = $now ?? new \DateTimeImmutable;

        if (! is_string($cutoff) || $cutoff === '') {
            return $clock->format('Y-m-d');
        }

        $cutoffAt = new \DateTimeImmutable($clock->format('Y-m-d').' '.substr($cutoff, 0, 8));

        return $clock > $cutoffAt
            ? $clock->modify('+1 day')->format('Y-m-d')
            : $clock->format('Y-m-d');
    }

    private function periodOf(?string $businessDate): string
    {
        $date = $businessDate ?? now()->format('Y-m-d');

        return substr(str_replace('-', '', $date), 0, 6);
    }

    public static function newId(): string
    {
        return (string) Str::uuid7();
    }
}
