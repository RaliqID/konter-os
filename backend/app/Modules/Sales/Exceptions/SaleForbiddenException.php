<?php

namespace App\Modules\Sales\Exceptions;

use RuntimeException;

/**
 * Aksi void/reversal ditolak karena kebijakan keras atau role tidak berwenang.
 * Dipetakan ke HTTP 403.
 */
final class SaleForbiddenException extends RuntimeException {}
