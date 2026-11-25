<?php

namespace App\Modules\Identity\Http\Middleware;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Tenant scope (D-007 · 03-security-critique §7.2 lapis 2).
 *
 * Fail-closed: bila konteks tenant tidak bisa ditentukan, query DITOLAK
 * (bukan dijalankan tanpa filter). Ini yang membedakan "lupa filter" dari
 * "kebocoran lintas tenant" — kebocoran jadi error keras, bukan data salah.
 */
/**
 * @implements Scope<Model>
 */
final class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model)
    {
        $tenantId = $this->resolveTenantId();

        if ($tenantId === null) {
            throw new \RuntimeException(
                'Tenant context tidak tersedia. Query lintas tenant dilarang (D-007).',
            );
        }

        $builder->where($model->getTable().'.tenant_id', $tenantId);
    }

    private function resolveTenantId(): ?string
    {
        $fromContext = request()->attributes->get('tenant_id');

        if (is_string($fromContext) && $fromContext !== '') {
            return $fromContext;
        }

        $user = Auth::user();
        $fromUser = $user instanceof Model ? $user->getAttribute('tenant_id') : null;

        if (is_string($fromUser) && $fromUser !== '') {
            return $fromUser;
        }

        return null;
    }
}
