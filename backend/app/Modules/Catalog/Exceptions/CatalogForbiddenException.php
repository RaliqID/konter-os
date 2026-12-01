<?php

namespace App\Modules\Catalog\Exceptions;

use RuntimeException;

/**
 * Aksi katalog/saldo awal ditolak karena role/permission tidak berwenang.
 * Dipetakan ke HTTP 403.
 */
final class CatalogForbiddenException extends RuntimeException {}
