<?php

namespace App\Support;

use Illuminate\Database\ConnectionInterface;

/**
 * Pemetaan metode pembayaran → akun (COA + register kas).
 *
 * Kenapa dipusatkan: sebelumnya tiap service punya caranya sendiri, dan penjualan
 * QRIS tercatat masuk ke Kas Laci (1101). Akibatnya saldo laci di buku lebih besar
 * dari uang fisik di laci — persis kesalahan yang membuat rekonsiliasi kas tidak
 * bisa dipercaya. Satu pemetaan = satu kebenaran.
 */
final class PaymentRouting
{
    public const ACCOUNT_CASH = '1101';

    public const ACCOUNT_BANK = '1110';

    public const ACCOUNT_EWALLET = '1111';

    /** Kode COA penerimaan uang untuk metode pembayaran tertentu. */
    public static function coaCodeForMethod(string $method): string
    {
        return match ($method) {
            'qris', 'ewallet' => self::ACCOUNT_EWALLET,
            'transfer' => self::ACCOUNT_BANK,
            default => self::ACCOUNT_CASH,
        };
    }

    /** Jenis register kas yang cocok untuk metode non-tunai. */
    public static function cashAccountKindForMethod(string $method): string
    {
        return $method === 'transfer' ? 'bank' : 'ewallet';
    }

    /**
     * Register kas tujuan untuk metode tertentu.
     *
     * Tunai memakai laci yang sedang dipakai (fallback), non-tunai memakai register
     * dengan jenis yang cocok bila ada.
     */
    public static function resolveCashAccountId(
        ConnectionInterface $db,
        string $tenantId,
        string $branchId,
        string $method,
        string $fallbackCashAccountId,
    ): string {
        if ($method === 'cash') {
            return $fallbackCashAccountId;
        }

        $kind = self::cashAccountKindForMethod($method);

        $id = (string) $db->table('cash_accounts')
            ->where('tenant_id', $tenantId)
            ->where('branch_id', $branchId)
            ->where('kind', $kind)
            ->where('is_active', true)
            ->orderBy('name')
            ->value('id');

        return $id !== '' ? $id : $fallbackCashAccountId;
    }
}
