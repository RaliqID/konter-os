<?php

namespace App\Modules\Customers\Services;

use RuntimeException;

/**
 * Pelanggaran aturan bisnis piutang. Dipetakan ke HTTP 422.
 */
final class ReceivableRejectedException extends RuntimeException
{
    public function __construct(string $message, public readonly string $field = 'receivable')
    {
        parent::__construct($message);
    }
}
