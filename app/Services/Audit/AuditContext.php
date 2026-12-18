<?php

namespace App\Services\Audit;

use Closure;

/**
 * Konteks pelaku/sumber aktif untuk audit log (di-set oleh controller/service
 * yang mengubah data, mis. sync client, import, atau aksi admin web).
 */
class AuditContext
{
    protected ?array $context = null;

    public function set(?array $context): void
    {
        $this->context = $context;
    }

    public function get(): ?array
    {
        return $this->context;
    }

    public function reset(): void
    {
        $this->context = null;
    }

    /**
     * Jalankan callback dengan konteks tertentu, lalu kembalikan konteks sebelumnya.
     */
    public function run(array $context, Closure $callback): mixed
    {
        $previous = $this->context;
        $this->context = array_merge($previous ?? [], array_filter($context, fn ($v) => $v !== null));

        try {
            return $callback();
        } finally {
            $this->context = $previous;
        }
    }
}
