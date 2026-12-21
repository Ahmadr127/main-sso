<?php

namespace App\Services\Sync;

use App\Models\OrganizationUnit;
use App\Models\Role;
use App\Models\SsoClientSetting;
use App\Models\SyncConflict;
use App\Models\User;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\TokenRevoker;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Passport\Client;

class UserSyncService
{
    public const SYNC_FIELDS = ['name', 'nik', 'username', 'email', 'password', 'role', 'organization_unit'];

    public const HISTORY_EVENTS = [
        'user.created',
        'user.updated',
        'user.deleted',
        'user.restored',
        'user.password_changed',
        'user.conflict_resolved',
    ];

    public function __construct(
        protected AuditLogger $audit,
        protected AuditContext $context,
        protected TokenRevoker $tokens,
    ) {
    }

    // ---------------------------------------------------------------------
    // Snapshot & helper nilai
    // ---------------------------------------------------------------------

    public function snapshot(User $user): array
    {
        $user->loadMissing(['role', 'organizationUnit.type']);

        return [
            'sso_id' => $user->id,
            'name' => $user->name,
            'nik' => $user->nik,
            'username' => $user->username,
            'email' => $user->email,
            'password' => $user->password,
            'role' => $user->role ? [
                'name' => $user->role->name,
                'display_name' => $user->role->display_name,
            ] : null,
            'organization_unit' => $user->organizationUnit ? [
                'id' => $user->organizationUnit->id,
                'code' => $user->organizationUnit->code,
                'name' => $user->organizationUnit->name,
                'type' => $user->organizationUnit->type?->name,
            ] : null,
            'sync_version' => (int) $user->sync_version,
            'updated_at' => $user->updated_at?->toIso8601String(),
            'deleted_at' => $user->deleted_at?->toIso8601String(),
        ];
    }

    /**
     * Nilai field tersinkron dalam bentuk kanonik (role slug, kode unit).
     */
    public function canonicalServerValues(User $user): array
    {
        $user->loadMissing(['role', 'organizationUnit']);

        return [
            'name' => $user->name,
            'nik' => $user->nik,
            'username' => $user->username,
            'email' => $user->email,
            'password' => $user->password,
            'role' => $user->role?->name,
            'organization_unit' => $user->organizationUnit?->code,
        ];
    }

    protected function canonicalClientValue(string $field, mixed $value): mixed
    {
        if ($field === 'nik') {
            if ($value === null) {
                return null;
            }
            $value = trim((string) $value);

            return $value === '' ? null : $value;
        }

        if ($field === 'role') {
            if ($value === null) {
                return null;
            }
            $value = trim((string) $value);

            return $value === '' ? null : $value;
        }

        if ($field === 'organization_unit') {
            if ($value === null) {
                return null;
            }
            $value = trim((string) $value);

            return $value === '' ? null : strtoupper($value);
        }

        if ($field === 'password') {
            if ($value === null) {
                return null;
            }
            $value = (string) $value;

            return $value === '' ? null : $value;
        }

        return $value === null ? null : trim((string) $value);
    }

    protected function valuesEqual(mixed $a, mixed $b): bool
    {
        if ($a === null || $b === null) {
            return $a === null && $b === null;
        }

        return (string) $a === (string) $b;
    }

    // ---------------------------------------------------------------------
    // Pull
    // ---------------------------------------------------------------------

    public function pull(?string $cursor = null, ?int $limit = null): array
    {
        $limit = (int) ($limit ?? config('sso.sync.pull_default_limit', 200));
        $max = (int) config('sso.sync.pull_max_limit', 500);

        if ($limit < 1) {
            $limit = (int) config('sso.sync.pull_default_limit', 200);
        }

        $limit = min($limit, $max);

        $decoded = $this->decodeCursor($cursor);
        $overlap = (int) config('sso.sync.cursor_overlap_seconds', 60);

        $query = User::withTrashed()->with(['role', 'organizationUnit.type']);

        if ($decoded !== null) {
            if ($decoded['more']) {
                // Lanjutan halaman pull yang sama: gunakan cursor ketat tanpa overlap
                // agar tidak terjadi pengulangan halaman tanpa akhir.
                $query->where(function ($q) use ($decoded) {
                    $q->where('updated_at', '>', $decoded['u'])
                        ->orWhere(function ($q2) use ($decoded) {
                            $q2->where('updated_at', '=', $decoded['u'])
                                ->where('id', '>', $decoded['id']);
                        });
                });
            } else {
                // Siklus pull baru: sertakan overlap window untuk menghindari kehilangan update.
                $effective = $decoded['u']->copy()->subSeconds($overlap);
                $query->where('updated_at', '>=', $effective);
            }
        }

        $rows = $query->orderBy('updated_at')->orderBy('id')->limit($limit + 1)->get();
        $hasMore = $rows->count() > $limit;

        if ($hasMore) {
            $rows = $rows->slice(0, $limit)->values();
        }

        $data = $rows->map(fn (User $user) => $this->snapshot($user))->all();
        $serverTime = now();

        if ($rows->isNotEmpty()) {
            $last = $rows->last();
            $nextCursor = $this->encodeCursor(Carbon::parse($last->updated_at), (int) $last->id, $hasMore);
        } elseif ($decoded !== null) {
            $nextCursor = $cursor;
        } else {
            $nextCursor = $this->encodeCursor($serverTime->copy(), 0, false);
        }

        return [
            'data' => $data,
            'meta' => [
                'next_cursor' => $nextCursor,
                'has_more' => $hasMore,
                'server_time' => $serverTime->toIso8601String(),
            ],
        ];
    }

    protected function encodeCursor(Carbon $updatedAt, int $id, bool $hasMore): string
    {
        $json = json_encode([
            'u' => $updatedAt->copy()->utc()->format('Y-m-d H:i:s'),
            'id' => $id,
            'more' => $hasMore ? 1 : 0,
        ]);

        return rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    }

    protected function decodeCursor(?string $cursor): ?array
    {
        if ($cursor === null || $cursor === '') {
            return null;
        }

        $padded = strtr($cursor, '-_', '+/');
        $padded .= str_repeat('=', (4 - strlen($padded) % 4) % 4);
        $json = base64_decode($padded, true);
        $data = $json !== false ? json_decode($json, true) : null;

        if (! is_array($data) || ! isset($data['u'], $data['id'])) {
            throw new SyncException('validation_failed', 'Cursor tidak valid.', 422, [
                'errors' => ['cursor' => ['Cursor tidak valid.']],
            ]);
        }

        try {
            $u = Carbon::parse($data['u']);
        } catch (\Throwable) {
            throw new SyncException('validation_failed', 'Cursor tidak valid.', 422, [
                'errors' => ['cursor' => ['Cursor tidak valid.']],
            ]);
        }

        return [
            'u' => $u->utc(),
            'id' => (int) $data['id'],
            'more' => (bool) ($data['more'] ?? false),
        ];
    }

    // ---------------------------------------------------------------------
    // Reconcile: push perubahan client + pull perubahan SSO dalam satu panggilan
    // ---------------------------------------------------------------------

    public function reconcile(Client $client, SsoClientSetting $settings, array $payload): array
    {
        $validator = Validator::make($payload, [
            'cursor' => ['nullable', 'string'],
            'limit' => ['nullable', 'integer', 'min:1'],
            'push' => ['sometimes', 'array', 'max:200'],
        ]);

        if ($validator->fails()) {
            $this->throwValidation($validator->errors()->toArray());
        }

        $operations = $payload['push'] ?? [];

        $results = $this->context->run(AuditLogger::actorFromClient($client), function () use ($client, $settings, $operations) {
            $results = [];

            foreach (array_values($operations) as $index => $operation) {
                $results[] = $this->applyReconcileOperation($client, $settings, $operation, $index);
            }

            return $results;
        });

        $page = $this->pull(
            isset($payload['cursor']) && $payload['cursor'] !== '' ? (string) $payload['cursor'] : null,
            isset($payload['limit']) ? (int) $payload['limit'] : null,
        );

        return [
            'data' => $page['data'],
            'meta' => $page['meta'],
            'results' => $results,
        ];
    }

    protected function applyReconcileOperation(Client $client, SsoClientSetting $settings, mixed $operation, int $index): array
    {
        if (! is_array($operation)) {
            return $this->reconcileResult($index, 'unknown', 'failed', [
                'code' => 'validation_failed',
                'message' => 'Operasi sinkronisasi tidak valid.',
            ]);
        }

        try {
            $validator = Validator::make($operation, [
                'sso_id' => ['nullable', 'integer', 'min:1'],
                'base_version' => ['nullable', 'integer', 'min:1'],
                'deleted' => ['sometimes', 'boolean'],
                'data' => ['present', 'array'],
            ]);

            if ($validator->fails()) {
                $this->throwValidation($validator->errors()->toArray());
            }

            $data = $operation['data'] ?? [];
            $this->assertAllowedKeys($data, self::SYNC_FIELDS, 'data');

            $deleted = (bool) ($operation['deleted'] ?? false);

            if (! $deleted) {
                $dataValidator = Validator::make($data, [
                    'name' => ['required', 'string', 'max:255'],
                    'nik' => ['nullable', 'string', 'max:50'],
                    'username' => ['required', 'string', 'max:255'],
                    'email' => ['required', 'email', 'max:255'],
                    'password' => ['nullable', 'string'],
                    'role' => ['nullable', 'string', 'max:255'],
                    'organization_unit' => ['nullable', 'string', 'max:255'],
                ]);

                if ($dataValidator->fails()) {
                    $this->throwValidation($dataValidator->errors()->toArray());
                }
            }

            return DB::transaction(function () use ($client, $settings, $operation, $data, $deleted, $index) {
                $user = $this->resolveReconcileUser($operation, $data);

                if ($deleted) {
                    return $this->reconcileDelete($client, $settings, $user, $operation, $index);
                }

                if (! $user) {
                    return $this->reconcileCreate($settings, $data, $index);
                }

                return $this->reconcileUpdate($client, $settings, $user, $operation, $data, $index);
            });
        } catch (SyncException $e) {
            return $this->reconcileResult($index, ($deleted ?? false) ? 'delete' : 'update', 'failed', $e->toArray());
        }
    }

    /**
     * Petakan operasi ke user SSO: sso_id → nik → username → email.
     * Pencocokan identitas di server membuat client tidak perlu mengelola idempotency.
     */
    protected function resolveReconcileUser(array $operation, array $data): ?User
    {
        $user = null;

        if (! empty($operation['sso_id'])) {
            $user = User::withTrashed()->lockForUpdate()->find((int) $operation['sso_id']);
        }

        if ($user) {
            return $user;
        }

        // Fallback identitas: memungkinkan client mengirim tanpa sso_id (upsert/link).
        foreach (['nik', 'username', 'email'] as $field) {
            $value = $this->canonicalClientValue($field, $data[$field] ?? null);

            if ($value === null || $value === '') {
                continue;
            }

            $user = User::withTrashed()->where($field, $value)->lockForUpdate()->first();

            if ($user) {
                return $user;
            }
        }

        return null;
    }

    protected function reconcileCreate(SsoClientSetting $settings, array $data, int $index): array
    {
        if (! $settings->can_create_users) {
            return $this->reconcileForbidden($index, 'create');
        }

        // Bentrok identitas: kembalikan info agar client bisa me-link sso_id, bukan 500.
        foreach ([['nik', $data['nik'] ?? null], ['username', $data['username'] ?? null], ['email', $data['email'] ?? null]] as [$field, $value]) {
            $value = $this->canonicalClientValue($field, $value);

            if ($value === null || $value === '') {
                continue;
            }

            $existing = User::withTrashed()->where($field, $value)->first();

            if ($existing) {
                return $this->reconcileResult($index, 'create', 'failed', [
                    'code' => 'identity_exists',
                    'message' => strtoupper($field).' sudah digunakan user lain.',
                    'existing_sso_id' => $existing->id,
                    'field' => $field,
                ]);
            }
        }

        $role = array_key_exists('role', $data) && $data['role'] !== null && trim((string) $data['role']) !== ''
            ? $this->resolveRole($data['role'])
            : Role::where('name', 'user')->first();

        $unit = array_key_exists('organization_unit', $data) && $data['organization_unit'] !== null && trim((string) $data['organization_unit']) !== ''
            ? $this->resolveOrganizationUnit($data['organization_unit'])
            : null;

        $user = User::create([
            'name' => trim((string) $data['name']),
            'nik' => $this->canonicalClientValue('nik', $data['nik'] ?? null),
            'username' => trim((string) $data['username']),
            'email' => trim((string) $data['email']),
            'password' => $this->canonicalClientValue('password', $data['password'] ?? null) ?? Str::random(40),
            'role_id' => $role?->id,
            'organization_unit_id' => $unit?->id,
        ]);

        $user->refresh();

        return $this->reconcileResult($index, 'create', 'succeeded', [
            'code' => 'created',
            'data' => $this->snapshot($user),
        ]);
    }

    protected function reconcileUpdate(Client $client, SsoClientSetting $settings, User $user, array $operation, array $data, int $index): array
    {
        if (! $settings->can_update_users) {
            return $this->reconcileForbidden($index, 'update');
        }

        $server = $this->canonicalServerValues($user);
        $changes = [];

        foreach (array_diff(self::SYNC_FIELDS, ['role', 'organization_unit']) as $field) {
            // Password hanya diproses bila dikirim eksplisit dan non-kosong (SSO = source of truth).
            // Klien yang tidak mengirim password tidak boleh dianggap mengosongkan password.
            if ($field === 'password' && (! array_key_exists('password', $data) || $this->canonicalClientValue('password', $data['password'] ?? null) === null)) {
                continue;
            }

            $incoming = $this->canonicalClientValue($field, $data[$field] ?? null);

            if (! $this->valuesEqual($incoming, $server[$field] ?? null)) {
                $changes[$field] = $data[$field] ?? null;
            }
        }

        if ($changes === []) {
            return $this->reconcileResult($index, 'update', 'succeeded', [
                'code' => 'unchanged',
                'data' => $this->snapshot($user),
            ]);
        }

        $serverVersion = (int) $user->sync_version;
        $baseVersion = (int) ($operation['base_version'] ?? $serverVersion);

        if ($baseVersion > $serverVersion) {
            throw new SyncException('invalid_base_version', 'base_version melebihi versi server.', 422, [
                'base_version' => $baseVersion,
                'server_version' => $serverVersion,
            ]);
        }

        if ($user->trashed() || $baseVersion < $serverVersion) {
            // Tanpa base per-field, versi yang sudah berbeda tidak dapat dibuktikan
            // non-overlap. Konflik adalah pilihan aman; admin menentukan pemenangnya.
            $conflict = $this->createConflict(
                client: $client,
                user: $user,
                operation: 'update',
                idempotencyKey: null,
                baseVersion: $baseVersion,
                serverVersion: $serverVersion,
                conflictingFields: array_keys($changes),
                baseValues: null,
                clientValues: $changes,
                serverValues: $server,
            );

            return $this->reconcileConflictResult($index, 'update', $conflict);
        }

        $this->applyFields($user, $changes);

        return $this->reconcileResult($index, 'update', 'succeeded', [
            'code' => 'updated',
            'data' => $this->snapshot($user),
        ]);
    }

    protected function reconcileDelete(Client $client, SsoClientSetting $settings, ?User $user, array $operation, int $index): array
    {
        if (! $settings->can_delete_users) {
            return $this->reconcileForbidden($index, 'delete');
        }

        if (! $user) {
            return $this->reconcileResult($index, 'delete', 'succeeded', [
                'code' => 'noop',
                'message' => 'User tidak ditemukan di SSO; tidak ada yang perlu dihapus.',
            ]);
        }

        $serverVersion = (int) $user->sync_version;
        $baseVersion = (int) ($operation['base_version'] ?? $serverVersion);

        if ($baseVersion > $serverVersion) {
            throw new SyncException('invalid_base_version', 'base_version melebihi versi server.', 422, [
                'base_version' => $baseVersion,
                'server_version' => $serverVersion,
            ]);
        }

        if ($user->trashed()) {
            return $this->reconcileResult($index, 'delete', 'succeeded', [
                'code' => 'deleted',
                'data' => $this->snapshot($user),
            ]);
        }

        if ($baseVersion < $serverVersion) {
            $conflict = $this->createConflict(
                client: $client,
                user: $user,
                operation: 'delete',
                idempotencyKey: null,
                baseVersion: $baseVersion,
                serverVersion: $serverVersion,
                conflictingFields: [],
                baseValues: null,
                clientValues: ['deleted_at' => now()->toIso8601String()],
                serverValues: $this->canonicalServerValues($user),
            );

            return $this->reconcileConflictResult($index, 'delete', $conflict);
        }

        $user->delete();
        $this->tokens->revokeForUser($user->id);

        return $this->reconcileResult($index, 'delete', 'succeeded', [
            'code' => 'deleted',
            'data' => $this->snapshot($user),
        ]);
    }

    protected function reconcileForbidden(int $index, string $operation): array
    {
        return $this->reconcileResult($index, $operation, 'failed', [
            'code' => 'sync_forbidden',
            'message' => 'Client tidak memiliki izin untuk operasi ini.',
        ]);
    }

    protected function reconcileConflictResult(int $index, string $operation, SyncConflict $conflict): array
    {
        $result = $this->conflictResult($conflict);

        return $this->reconcileResult($index, $operation, 'conflict', [
            'code' => 'conflict',
            'details' => $result['body'],
        ]);
    }

    protected function reconcileResult(int $index, string $operation, string $status, array $extra = []): array
    {
        return array_merge([
            'index' => $index,
            'operation' => $operation,
            'status' => $status,
        ], $extra);
    }


    protected function conflictResult(SyncConflict $conflict): array
    {
        $body = [
            'code' => 'conflict',
            'message' => 'Data user telah berubah di server SSO.',
            'conflict_id' => $conflict->id,
            'server_version' => $conflict->server_version,
            'conflicting_fields' => $conflict->conflicting_fields,
            'server_values' => $conflict->server_values,
            'details' => [
                'conflict_id' => $conflict->id,
                'server_version' => $conflict->server_version,
                'conflicting_fields' => $conflict->conflicting_fields,
                'server_values' => $conflict->server_values,
            ],
        ];

        return [
            'http' => 409,
            'body' => $body,
            'status' => 'conflict',
            'user_id' => $conflict->user_id,
        ];
    }

    protected function createConflict(
        Client $client,
        User $user,
        string $operation,
        ?string $idempotencyKey,
        ?int $baseVersion,
        int $serverVersion,
        array $conflictingFields,
        ?array $baseValues,
        array $clientValues,
        array $serverValues,
    ): SyncConflict {
        $conflict = SyncConflict::create([
            'client_id' => $client->id,
            'user_id' => $user->id,
            'operation' => $operation,
            'idempotency_key' => $idempotencyKey,
            'base_version' => $baseVersion,
            'server_version' => $serverVersion,
            'conflicting_fields' => $conflictingFields,
            'base_values' => $baseValues,
            'client_values' => $clientValues,
            'server_values' => $serverValues,
            'status' => SyncConflict::STATUS_OPEN,
        ]);

        $this->audit->log(
            event: 'sync.conflict.created',
            category: 'sync',
            description: "Konflik sinkronisasi ({$operation}) dibuat untuk user #{$user->id} dari client {$client->name}",
            subject: $conflict,
            old: ['status' => null],
            new: [
                'status' => SyncConflict::STATUS_OPEN,
                'operation' => $operation,
                'conflicting_fields' => $conflictingFields,
                'base_version' => $baseVersion,
                'server_version' => $serverVersion,
            ],
            changedFields: ['status'],
            metadata: [
                'client_id' => $client->id,
                'user_id' => $user->id,
                'operation' => $operation,
                'conflicting_fields' => $conflictingFields,
            ],
            actor: AuditLogger::actorFromClient($client),
            source: 'sync',
        );

        return $conflict;
    }

    // ---------------------------------------------------------------------
    // Resolusi konflik (dashboard)
    // ---------------------------------------------------------------------

    public function conflictRows(SyncConflict $conflict): array
    {
        $currentServer = null;

        if ($conflict->user_id) {
            $user = User::withTrashed()->with(['role', 'organizationUnit'])->find($conflict->user_id);

            if ($user) {
                $currentServer = $this->canonicalServerValues($user);
            }
        }

        $storedServer = $conflict->server_values ?? [];
        $server = $currentServer ?? $storedServer;
        $base = $conflict->base_values ?? [];
        $client = $conflict->client_values ?? [];

        $fields = array_values(array_unique(array_merge(
            array_keys($base),
            array_keys($client),
            array_keys($storedServer),
            $conflict->conflicting_fields ?? [],
        )));

        $rows = [];

        foreach ($fields as $field) {
            $clientValue = $client[$field] ?? null;
            $serverValue = $server[$field] ?? null;

            $rows[] = [
                'field' => $field,
                'base' => array_key_exists($field, $base) ? $base[$field] : null,
                'server' => $serverValue,
                'client' => $clientValue,
                'conflicting' => in_array($field, $conflict->conflicting_fields ?? [], true),
                'same' => $this->valuesEqual($clientValue, $serverValue),
            ];
        }

        return $rows;
    }

    public function resolveConflict(SyncConflict $conflict, string $resolution, User $actor, ?string $note = null): SyncConflict
    {
        if (! in_array($resolution, ['use_server', 'use_client'], true)) {
            throw ValidationException::withMessages(['resolution' => 'Pilihan resolusi tidak valid.']);
        }

        return $this->context->run(AuditLogger::actorFromUser($actor, 'web'), function () use ($conflict, $resolution, $actor, $note) {
            return DB::transaction(function () use ($conflict, $resolution, $actor, $note) {
                $conflict = SyncConflict::lockForUpdate()->findOrFail($conflict->id);

                if (! $conflict->isOpen()) {
                    throw ValidationException::withMessages(['resolution' => 'Konflik ini sudah diselesaikan.']);
                }

                $user = $conflict->user_id
                    ? User::withTrashed()->lockForUpdate()->find($conflict->user_id)
                    : null;

                if ($resolution === 'use_server' && ! $user) {
                    throw ValidationException::withMessages(['resolution' => 'User terkait konflik sudah tidak tersedia.']);
                }

                $oldSnapshot = $user ? $this->snapshot($user) : [];
                $newVersion = $conflict->server_version;

                if ($resolution === 'use_server') {
                    // Re-assert kondisi server: naikkan sync_version & updated_at agar client menarik snapshot.
                    $user->forceFill(['sync_version' => ((int) $user->sync_version) + 1])->save();
                    $newVersion = (int) $user->sync_version;
                    $user->load(['role', 'organizationUnit.type']);
                } elseif ($conflict->operation === 'delete') {
                    if ($user && ! $user->trashed()) {
                        $user->delete();
                        $this->tokens->revokeForUser($user->id);
                        $newVersion = (int) $user->sync_version;
                    } elseif ($user) {
                        if ((int) $user->sync_version <= $conflict->server_version) {
                            $user->forceFill(['sync_version' => (int) $user->sync_version + 1])->save();
                        }
                        $newVersion = (int) $user->sync_version;
                    }
                } else {
                    if (! $user) {
                        throw ValidationException::withMessages(['resolution' => 'User terkait konflik sudah tidak tersedia.']);
                    }

                    if ($user->trashed()) {
                        $user->restore();
                    }

                    $fields = [];

                    foreach (self::SYNC_FIELDS as $field) {
                        if (array_key_exists($field, $conflict->client_values ?? [])) {
                            $fields[$field] = $conflict->client_values[$field];
                        }
                    }

                    try {
                        if (! empty($fields)) {
                            $this->applyFields($user, $fields);
                        }
                    } catch (SyncException $e) {
                        throw ValidationException::withMessages(['resolution' => $e->getMessage()]);
                    }

                    if ((int) $user->sync_version <= $conflict->server_version) {
                        $user->forceFill(['sync_version' => max($conflict->server_version + 1, (int) $user->sync_version + 1)])->save();
                    }

                    $user->load(['role', 'organizationUnit.type']);
                    $newVersion = (int) $user->sync_version;
                }

                $newStatus = $resolution === 'use_server'
                    ? SyncConflict::STATUS_RESOLVED_SERVER
                    : SyncConflict::STATUS_RESOLVED_CLIENT;

                $conflict->update([
                    'status' => $newStatus,
                    'resolution_note' => $note,
                    'resolved_by' => $actor->id,
                    'resolved_at' => now(),
                ]);

                $this->audit->log(
                    event: 'sync.conflict.resolved',
                    category: 'sync',
                    description: "Konflik #{$conflict->id} diselesaikan dengan opsi {$resolution}",
                    subject: $conflict,
                    old: ['status' => SyncConflict::STATUS_OPEN],
                    new: ['status' => $newStatus, 'resolution' => $resolution, 'server_version' => $newVersion],
                    changedFields: ['status'],
                    metadata: [
                        'conflict_id' => $conflict->id,
                        'client_id' => $conflict->client_id,
                        'user_id' => $conflict->user_id,
                        'operation' => $conflict->operation,
                        'resolution' => $resolution,
                        'note' => $note,
                        'new_server_version' => $newVersion,
                    ],
                    actor: AuditLogger::actorFromUser($actor, 'web'),
                    source: 'web',
                );

                if ($user) {
                    $newSnapshot = $this->snapshot($user);

                    $this->audit->log(
                        event: 'user.conflict_resolved',
                        category: 'user',
                        description: 'Konflik sinkronisasi user diselesaikan: '.($resolution === 'use_server' ? 'Gunakan Data SSO' : 'Gunakan Data Client'),
                        subject: $user,
                        old: $oldSnapshot,
                        new: $newSnapshot,
                        changedFields: null,
                        metadata: [
                            'conflict_id' => $conflict->id,
                            'resolution' => $resolution,
                            'note' => $note,
                            'client_id' => $conflict->client_id,
                            'new_server_version' => $newVersion,
                        ],
                        actor: AuditLogger::actorFromUser($actor, 'web'),
                        source: 'web',
                    );
                }

                return $conflict->fresh();
            });
        });
    }

    // ---------------------------------------------------------------------
    // Helper penerapan field & validasi
    // ---------------------------------------------------------------------

    /**
     * Terapkan field tersinkron ke user (role & organization_unit di-resolve).
     */
    public function applyFields(User $user, array $fields): bool
    {
        $attributes = [];

        foreach ($fields as $field => $value) {
            switch ($field) {
                case 'name':
                    $attributes['name'] = trim((string) $value);
                    break;
                case 'nik':
                    $nik = $this->canonicalClientValue('nik', $value);
                    $attributes['nik'] = $nik;
                    break;
                case 'username':
                    $attributes['username'] = trim((string) $value);
                    break;
                case 'email':
                    $attributes['email'] = trim((string) $value);
                    break;
                case 'password':
                    $password = $this->canonicalClientValue('password', $value);
                    if ($password !== null) {
                        $attributes['password'] = $password;
                    }
                    break;
                case 'role':
                    $role = $this->resolveRole($value);
                    $attributes['role_id'] = $role?->id;
                    break;
                case 'organization_unit':
                    $unit = $this->resolveOrganizationUnit($value);
                    $attributes['organization_unit_id'] = $unit?->id;
                    break;
            }
        }

        $this->assertUniqueForUser($user, $attributes);
        $user->fill($attributes);

        if (! $user->isDirty()) {
            return false;
        }

        $user->save();
        $user->load(['role', 'organizationUnit.type']);

        return true;
    }

    protected function assertUniqueForUser(User $user, array $attributes): void
    {
        foreach (['nik', 'username', 'email'] as $field) {
            if (! array_key_exists($field, $attributes)) {
                continue;
            }

            $value = $attributes[$field];

            if ($value === null || $value === '') {
                continue;
            }

            $existing = User::withTrashed()
                ->where($field, $value)
                ->where('id', '!=', $user->id)
                ->first();

            if ($existing) {
                throw new SyncException('identity_exists', strtoupper($field).' sudah digunakan user lain.', 409, [
                    'existing_sso_id' => $existing->id,
                    'field' => $field,
                ]);
            }
        }
    }

    protected function resolveRole(mixed $value): ?Role
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        $role = Role::where('name', $value)->orWhere('display_name', $value)->first();

        if (! $role) {
            throw new SyncException('validation_failed', 'Role tidak ditemukan.', 422, [
                'errors' => ['role' => ["Role '{$value}' tidak ditemukan."]],
            ]);
        }

        return $role;
    }

    protected function resolveOrganizationUnit(mixed $value): ?OrganizationUnit
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        $needle = strtoupper($value);

        $unit = OrganizationUnit::whereRaw('UPPER(code) = ?', [$needle])->first()
            ?? OrganizationUnit::whereRaw('UPPER(name) = ?', [$needle])->first();

        if (! $unit) {
            throw new SyncException('validation_failed', 'Unit organisasi tidak ditemukan.', 422, [
                'errors' => ['organization_unit' => ["Unit organisasi '{$value}' tidak ditemukan."]],
            ]);
        }

        return $unit;
    }


    protected function assertAllowedKeys(array $payload, array $allowed, string $label): void
    {
        $unknown = array_values(array_diff(array_map('strval', array_keys($payload)), $allowed));

        if (! empty($unknown)) {
            $errors = [];
            foreach ($unknown as $key) {
                $errors[$key] = ["Field '{$key}' tidak didukung pada {$label}."];
            }
            $this->throwValidation($errors);
        }
    }

    protected function throwValidation(array $errors): never
    {
        throw new SyncException('validation_failed', 'Data yang dikirim tidak valid.', 422, ['errors' => $errors]);
    }
}
