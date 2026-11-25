<?php

namespace App\Modules\Identity\Models\Concerns;

use App\Modules\Identity\Http\Middleware\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Tempelkan ke setiap model yang punya kolom `tenant_id`.
 *
 * - Global scope `TenantScope` menyaring query (fail-closed).
 * - Hook `creating` menstempel tenant_id otomatis; nilai dari request body ditolak
 *   karena `tenant_id` TIDAK PERNAH masuk `$fillable`.
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);
        static::bootTenantStamp();
    }

    /**
     * Hook `creating` dipisah agar trait tetap bisa dianalisis walau belum dipakai model konkret.
     */
    public static function bootTenantStamp(): void
    {
        static::creating(static function (Model $model): void {
            $current = $model->getAttribute('tenant_id');

            if (is_string($current) && $current !== '') {
                return;
            }

            $fromContext = request()->attributes->get('tenant_id');
            $fromUser = auth()->user()?->getAttribute('tenant_id');

            $tenantId = is_string($fromContext) && $fromContext !== ''
                ? $fromContext
                : $fromUser;

            if (! is_string($tenantId) || ! Str::isUuid($tenantId)) {
                throw new \RuntimeException(
                    'Tidak bisa membuat baris tanpa tenant context (D-007).',
                );
            }

            $model->setAttribute('tenant_id', $tenantId);
        });
    }
}
