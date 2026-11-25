<?php

namespace App\Modules\Governance\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Audit trail append-only (D-008 butir 3 · 03-security-critique §5).
 *
 * Tabel `audit_logs` dilindungi trigger (UPDATE/DELETE ditolak) dan `konter_app`
 * hanya punya INSERT+SELECT. Fungsi ini satu-satunya jalur tulis yang dipakai
 * aplikasi, sehingga kolom wajib tidak pernah terlewat.
 */
final class AuditLogger
{
    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(
        string $tenantId,
        string $action,
        string $resourceType,
        string $resourceId,
        ?array $before = null,
        ?array $after = null,
        ?string $reason = null,
        ?string $branchId = null,
        ?string $actorUserId = null,
    ): void {
        $connection = DB::getDefaultConnection();

        $actor = $actorUserId !== null
            ? DB::connection('pgsql_migrator')->table('users')->where('id', $actorUserId)->first()
            : null;

        $seq = (int) DB::connection('pgsql_migrator')->selectOne(
            'SELECT COALESCE(MAX(seq), 0) + 1 AS next FROM audit_logs WHERE tenant_id = ?',
            [$tenantId],
        )->next;

        $payload = [
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'seq' => $seq,
            'actor_user_id' => $actorUserId,
            'actor_role' => $actor === null ? 'system' : (string) ($actor->code ?? 'system'),
            'actor_label' => $actor === null ? 'system' : (string) ($actor->name ?? 'system'),
            'action' => $action,
            'resource_type' => $resourceType,
            'resource_id' => $resourceId,
            'before' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'after' => $after === null ? null : json_encode($after, JSON_THROW_ON_ERROR),
            'reason' => $reason,
            'ip' => null,
            'user_agent' => null,
            'device_id' => null,
            'request_id' => (string) Str::uuid7(),
            'result' => 'ok',
            'created_at' => now(),
            'prev_hash' => $this->lastHash($tenantId),
            'hash' => '',
        ];

        $payload['hash'] = hash('sha256', implode('|', [
            (string) $payload['prev_hash'],
            (string) $seq,
            $tenantId,
            $action,
            $resourceType,
            (string) $resourceId,
            (string) $payload['after'],
        ]));

        DB::connection($connection)->table('audit_logs')->insert($payload);
    }

    private function lastHash(string $tenantId): ?string
    {
        $row = DB::connection('pgsql_migrator')->table('audit_logs')
            ->where('tenant_id', $tenantId)
            ->orderByDesc('seq')
            ->first();

        return $row?->hash;
    }
}
