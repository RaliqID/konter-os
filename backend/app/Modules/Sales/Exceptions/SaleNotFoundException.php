<?php

namespace App\Modules\Sales\Exceptions;

use RuntimeException;

/**
 * Transaksi penjualan tidak ditemukan atau milik tenant lain. Dipetakan ke HTTP 404.
 */
final class SaleNotFoundException extends RuntimeException {}
