<?php

namespace App\Modules\Finance\Services;

use RuntimeException;

/**
 * Pelanggaran aturan bisnis pengeluaran kas. Dipetakan ke HTTP 422.
 */
final class ExpenseRejectedException extends RuntimeException
{
    public function __construct(string $message, public readonly string $field = 'expense')
    {
        parent::__construct($message);
    }
}
