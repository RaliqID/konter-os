<?php

namespace App\Modules\Digital\Exceptions;

use RuntimeException;

/**
 * Aksi produk digital ditolak karena role tidak berwenang (mis. manual settle bukan owner/manager).
 * Dipetakan ke HTTP 403.
 */
final class DigitalForbiddenException extends RuntimeException {}
