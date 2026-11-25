<?php

namespace App\Modules\Sales\Exceptions;

use RuntimeException;

/**
 * Pelanggaran aturan bisnis penjualan (bukan error sistem). Dipetakan ke HTTP 422.
 */
final class SaleRejectedException extends RuntimeException
{
    public function __construct(string $message, public readonly string $field = 'items')
    {
        parent::__construct($message);
    }
}
