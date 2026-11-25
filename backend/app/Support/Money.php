<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Aritmetika uang eksak (D-006).
 *
 * Alasan file ini ada: PHP `float` merusak uang. `0.1 + 0.2 !== 0.3` dan
 * `number_format` pada float bisa menghasilkan selisih sen yang menumpuk di
 * laporan. Semua operasi di sini memakai bcmath pada representasi string,
 * sehingga hasilnya bisa diprediksi sampai digit terakhir.
 *
 * Skala yang dipakai proyek (mengikuti database-design.md §A):
 *   - uang      : 2 desimal  -> numeric(19,2)
 *   - unit cost : 4 desimal  -> numeric(19,4)
 *   - qty       : 3 desimal  -> numeric(18,3)
 */
final class Money
{
    public const SCALE_MONEY = 2;

    public const SCALE_COST = 4;

    public const SCALE_QTY = 3;

    public static function toScale(string $value, int $scale): string
    {
        if (! preg_match('/^-?\d+(\.\d+)?$/', trim($value))) {
            throw new InvalidArgumentException("Nilai uang tidak sah: \"{$value}\"");
        }

        return bcadd($value, '0', $scale);
    }

    public static function add(string $left, string $right, int $scale = self::SCALE_MONEY): string
    {
        return bcadd($left, $right, $scale);
    }

    public static function sub(string $left, string $right, int $scale = self::SCALE_MONEY): string
    {
        return bcsub($left, $right, $scale);
    }

    public static function mul(string $left, string $right, int $scale = self::SCALE_MONEY): string
    {
        return bcmul($left, $right, $scale);
    }

    public static function div(string $left, string $right, int $scale = self::SCALE_MONEY): string
    {
        if (bccomp($right, '0', 12) === 0) {
            throw new InvalidArgumentException('Pembagian dengan nol pada nilai uang.');
        }

        return bcdiv($left, $right, $scale);
    }

    /** -1 | 0 | 1 */
    public static function compare(string $left, string $right): int
    {
        return bccomp($left, $right, max(self::SCALE_MONEY, self::SCALE_COST, self::SCALE_QTY));
    }

    public static function isNegative(string $value): bool
    {
        return bccomp($value, '0', 12) < 0;
    }

    public static function isZero(string $value): bool
    {
        return bccomp($value, '0', 12) === 0;
    }

    /**
     * Pembulatan half-up ke kelipatan `step` (default Rp100, D-011).
     * Contoh: roundHalfUp('23450.00', '100') => '23500.00'.
     */
    public static function roundHalfUp(string $value, string $step = '100', int $scale = self::SCALE_MONEY): string
    {
        if (bccomp($step, '0', 12) <= 0) {
            throw new InvalidArgumentException('Langkah pembulatan harus lebih besar dari nol.');
        }

        $scaledValue = bcadd($value, '0', $scale);
        $scaledStep = bcmul($step, '1', $scale);

        // bcmod() hanya menerima integer pada bcmath, jadi pembagian dilakukan manual.
        $ratio = bcdiv($scaledValue, $scaledStep, 12);
        $floor = bcmul(bcdiv($ratio, '1', 0), $scaledStep, $scale);
        $remainder = bcsub($scaledValue, $floor, $scale);
        $half = bcdiv($scaledStep, '2', $scale);

        return bccomp($remainder, $half, $scale) >= 0
            ? bcadd($floor, $scaledStep, $scale)
            : $floor;
    }

    /** @param list<string> $values */
    public static function sum(array $values, int $scale = self::SCALE_MONEY): string
    {
        $total = '0';

        foreach ($values as $value) {
            $total = bcadd($total, $value, $scale);
        }

        return bcadd($total, '0', $scale);
    }

    /** Format tampilan Rupiah tanpa desimal: 23500.00 => "Rp23.500". */
    public static function formatRupiah(string $value): string
    {
        $whole = bcdiv($value, '1', 0);
        $negative = str_starts_with($whole, '-');
        $digits = ltrim($whole, '-');

        $grouped = '';
        $length = strlen($digits);

        for ($index = 0; $index < $length; $index++) {
            if ($index > 0 && ($length - $index) % 3 === 0) {
                $grouped .= '.';
            }

            $grouped .= $digits[$index];
        }

        return ($negative ? '-Rp' : 'Rp').$grouped;
    }
}
