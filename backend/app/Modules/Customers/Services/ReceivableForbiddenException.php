<?php

namespace App\Modules\Customers\Services;

use RuntimeException;

/**
 * Aksi piutang ditolak karena role tidak memiliki izin (mis. write-off bukan owner).
 * Dipetakan ke HTTP 403.
 */
final class ReceivableForbiddenException extends RuntimeException {}
