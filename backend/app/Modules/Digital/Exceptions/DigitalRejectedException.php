<?php

namespace App\Modules\Digital\Exceptions;

use RuntimeException;

/**
 * Pelanggaran aturan bisnis modul produk digital. Dipetakan ke HTTP 422.
 */
final class DigitalRejectedException extends RuntimeException
{
    public function __construct(string $message, public readonly string $field = 'digital')
    {
        parent::__construct($message);
    }
}
