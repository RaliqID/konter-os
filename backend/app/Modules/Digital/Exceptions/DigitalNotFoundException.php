<?php

namespace App\Modules\Digital\Exceptions;

use RuntimeException;

/**
 * Produk digital atau transaksi digital tidak ditemukan atau milik tenant lain.
 * Dipetakan ke HTTP 404.
 */
final class DigitalNotFoundException extends RuntimeException {}
