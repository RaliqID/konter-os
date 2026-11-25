<?php

namespace App\Support;

use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

final class TenantContext
{
    private ?string $tenantId = null;

    public function set(string $tenantId): void
    {
        if (! Str::isUuid($tenantId)) {
            throw new InvalidArgumentException('Tenant ID must be a valid UUID.');
        }

        $this->tenantId = $tenantId;
    }

    public function id(): ?string
    {
        return $this->tenantId;
    }

    public function requireId(): string
    {
        if ($this->tenantId === null) {
            throw new RuntimeException('Tenant context has not been resolved.');
        }

        return $this->tenantId;
    }

    public function clear(): void
    {
        $this->tenantId = null;
    }
}
