<?php

namespace App\Modules\Customers\Services;

use RuntimeException;

/**
 * Piutang tidak ditemukan atau milik tenant lain. Dipetakan ke HTTP 404.
 */
final class ReceivableNotFoundException extends RuntimeException {}
