<?php

namespace App\Modules\Catalog\Exceptions;

use RuntimeException;

/**
 * Pelanggaran aturan bisnis modul katalog & saldo awal. Dipetakan ke HTTP 422.
 */
final class CatalogRejectedException extends RuntimeException
{
    public function __construct(string $message, public readonly string $field = 'catalog')
    {
        parent::__construct($message);
    }
}
