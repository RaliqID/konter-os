<?php

namespace App\Modules\Sales\Exceptions;

use RuntimeException;

/**
 * Pelanggaran aturan bisnis shift kasir. Dipetakan ke HTTP 422.
 */
final class ShiftRejectedException extends RuntimeException
{
    public function __construct(string $message, public readonly string $field = 'shift')
    {
        parent::__construct($message);
    }
}
