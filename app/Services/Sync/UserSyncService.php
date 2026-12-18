<?php

namespace App\Services\Sync;

use App\Models\OrganizationUnit;
use App\Models\Role;
use App\Models\SyncConflict;
use App\Models\SyncOperation;
use App\Models\User;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\TokenRevoker;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Passport\Client;

class UserSyncService
{
    public const SYNC_FIELDS = ['name', 'nik', 'username', 'email', 'role', 'organization_unit'];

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

    public function pull(Request $request): array
    {
        $limit = (int) $request->query('limit', config('sso.sync.pull_default_limit', 200));
        $max = (int) config('sso.sync.pull_max_limit', 500);

        if ($limit < 1) {
            $limit = (int) config('sso.sync.pull_default_limit', 200);
        }

        $limit = min($limit, $max);

        $decoded = $this->decodeCursor($request->query('cursor'));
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
            $nextCursor = $request->query('cursor');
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
    // Push: create / update / delete (dengan idempotency)
    // ---------------------------------------------------------------------

    public function create(Client $client, array $payload, ?string $key): JsonResponse
    {
        return $this->withIdempotency($client, $key, 'create', null, $payload, fn () => $this->handleCreate($client, $payload, $key));
    }

    public function update(Client $client, int $ssoId, array $payload, ?string $key): JsonResponse
    {
        return $this->withIdempotency($client, $key, 'update', $ssoId, $payload, fn () => $this->handleUpdate($client, $ssoId, $payload, $key));
    }

    public function delete(Client $client, int $ssoId, array $payload, ?string $key): JsonResponse
    {
        return $this->withIdempotency($client, $key, 'delete', $ssoId, $payload, fn () => $this->handleDelete($client, $ssoId, $payload, $key));
    }

    protected function withIdempotency(Client $client, ?string $key, string $operation, ?int $userId, array $payload, \Closure $handler): JsonResponse
    {
        $key = $key !== null ? trim($key) : null;

        if ($key === null || $key === '') {
            throw new SyncException('validation_failed', 'Header Idempotency-Key wajib diisi.', 422, [
                'errors' => ['idempotency_key' => ['Header Idempotency-Key wajib diisi.']],
            ]);
        }

        if (strlen($key) > 64) {
            throw new SyncException('validation_failed', 'Idempotency-Key maksimal 64 karakter.', 422, [
                'errors' => ['idempotency_key' => ['Idempotency-Key maksimal 64 karakter.']],
            ]);
        }

        $hash = hash('sha256', json_encode([
            'operation' => $operation,
            'user_id' => $userId,
            'payload' => $this->canonicalize($payload),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $existing = SyncOperation::where('client_id', $client->id)
            ->where('idempotency_key', $key)
            ->first();

        if ($existing) {
            return $this->replayOperation($existing, $hash);
        }

        return DB::transaction(function () use ($client, $key, $operation, $userId, $hash, $handler) {
            $existing = SyncOperation::where('client_id', $client->id)
                ->where('idempotency_key', $key)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return $this->replayOperation($existing, $hash);
            }

            $result = $this->context->run(AuditLogger::actorFromClient($client), fn () => $handler());

            SyncOperation::create([
                'client_id' => $client->id,
                'idempotency_key' => $key,
                'operation' => $operation,
                'user_id' => $result['user_id'] ?? $userId,
                'request_hash' => $hash,
                'status' => $result['status'],
                'http_status' => $result['http'],
                'response_body' => $result['body'],
                'created_at' => now(),
            ]);

            return response()->json($result['body'], $result['http']);
        });
    }

    protected function replayOperation(SyncOperation $operation, string $hash): JsonResponse
    {
        if (! hash_equals($operation->request_hash, $hash)) {
            throw new SyncException('idempotency_key_reused', 'Idempotency-Key sudah digunakan untuk payload yang berbeda.', 422);
        }

        return response()->json($operation->response_body, $operation->http_status)
            ->header('X-Idempotent-Replay', 'true');
    }

    protected function handleCreate(Client $client, array $payload, ?string $key): array
    {
        $this->assertAllowedKeys($payload, self::SYNC_FIELDS, 'payload');
        $this->rejectPassword($payload);

        $validator = Validator::make($payload, [
            'name' => ['required', 'string', 'max:255'],
            'nik' => ['nullable', 'string', 'max:50'],
            'username' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'role' => ['nullable', 'string', 'max:255'],
            'organization_unit' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            $this->throwValidation($validator->errors()->toArray());
        }

        $name = trim((string) $payload['name']);
        $nik = $this->canonicalClientValue('nik', $payload['nik'] ?? null);
        $username = trim((string) $payload['username']);
        $email = trim((string) $payload['email']);

        foreach ([['nik', $nik], ['username', $username], ['email', $email]] as [$field, $value]) {
            if ($value === null || $value === '') {
                continue;
            }

            $existing = User::withTrashed()->where($field, $value)->first();

            if ($existing) {
                return $this->identityExistsResult($existing, $field);
            }
        }

        $role = null;

        if (array_key_exists('role', $payload) && $payload['role'] !== null && trim((string) $payload['role']) !== '') {
            $role = $this->resolveRole($payload['role']);
        } else {
            $role = Role::where('name', 'user')->first();
        }

        $unit = null;

        if (array_key_exists('organization_unit', $payload) && $payload['organization_unit'] !== null && trim((string) $payload['organization_unit']) !== '') {
            $unit = $this->resolveOrganizationUnit($payload['organization_unit']);
        }

        $user = User::create([
            'name' => $name,
            'nik' => $nik,
            'username' => $username,
            'email' => $email,
            'password' => Str::random(40),
            'role_id' => $role?->id,
            'organization_unit_id' => $unit?->id,
        ]);

        $user->refresh();

        return [
            'http' => 201,
            'body' => ['data' => $this->snapshot($user)],
            'status' => 'succeeded',
            'user_id' => $user->id,
        ];
    }

    protected function handleUpdate(Client $client, int $ssoId, array $payload, ?string $key): array
    {
        $this->assertAllowedKeys($payload, ['base_version', 'base', 'changes'], 'payload');
        $this->rejectPassword($payload);

        if (isset($payload['changes']) && is_array($payload['changes'])) {
            $this->rejectPassword($payload['changes']);
            $this->assertAllowedKeys($payload['changes'], self::SYNC_FIELDS, 'changes');
        }

        if (isset($payload['base']) && is_array($payload['base'])) {
            $this->rejectPassword($payload['base']);
            $this->assertAllowedKeys($payload['base'], self::SYNC_FIELDS, 'base');
        }

        $validator = Validator::make($payload, [
            'base_version' => ['required', 'integer', 'min:1'],
            'base' => ['nullable', 'array'],
            'changes' => ['required', 'array', 'min:1'],
        ]);

        if ($validator->fails()) {
            $this->throwValidation($validator->errors()->toArray());
        }

        $rawChanges = $payload['changes'];
        $rawBase = is_array($payload['base'] ?? null) ? $payload['base'] : [];

        $fieldRules = [
            'name' => ['required', 'string', 'max:255'],
            'nik' => ['nullable', 'string', 'max:50'],
            'username' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'role' => ['nullable', 'string', 'max:255'],
            'organization_unit' => ['nullable', 'string', 'max:255'],
        ];

        $valueRules = [];

        foreach (array_keys($rawChanges) as $field) {
            if (isset($fieldRules[$field])) {
                $valueRules["changes.{$field}"] = $fieldRules[$field];
            }
        }

        $valueValidator = Validator::make($payload, $valueRules);

        if ($valueValidator->fails()) {
            $errors = [];
            foreach ($valueValidator->errors()->toArray() as $key => $messages) {
                $errors[str_replace('changes.', '', $key)] = $messages;
            }
            $this->throwValidation($errors);
        }

        $user = User::withTrashed()->lockForUpdate()->find($ssoId);

        if (! $user) {
            throw new SyncException('not_found', 'User tidak ditemukan.', 404);
        }

        $server = $this->canonicalServerValues($user);
        $baseVersion = (int) $payload['base_version'];
        $serverVersion = (int) $user->sync_version;

        if ($baseVersion > $serverVersion) {
            throw new SyncException('invalid_base_version', 'base_version melebihi versi server.', 422, [
                'base_version' => $baseVersion,
                'server_version' => $serverVersion,
            ]);
        }

        $normalizedChanges = [];
        $baseValues = [];

        foreach ($rawChanges as $field => $value) {
            $normalizedChanges[$field] = $this->canonicalClientValue($field, $value);
            $baseValues[$field] = array_key_exists($field, $rawBase)
                ? $this->canonicalClientValue($field, $rawBase[$field])
                : null;
        }

        // Update vs delete: user sudah dihapus di server.
        if ($user->trashed()) {
            $conflict = $this->createConflict(
                client: $client,
                user: $user,
                operation: 'update',
                idempotencyKey: $key,
                baseVersion: $baseVersion,
                serverVersion: $serverVersion,
                conflictingFields: array_keys($rawChanges),
                baseValues: $baseValues,
                clientValues: $rawChanges,
                serverValues: $server,
            );

            return $this->conflictResult($conflict);
        }

        $toApply = [];
        $conflictingFields = [];

        if ($baseVersion === $serverVersion) {
            $toApply = $rawChanges;
        } else {
            foreach ($normalizedChanges as $field => $newCanonical) {
                if ($this->valuesEqual($newCanonical, $server[$field] ?? null)) {
                    // Nilai client sudah sama dengan server → bukan perubahan.
                    continue;
                }

                if ($this->valuesEqual($server[$field] ?? null, $baseValues[$field] ?? null)) {
                    // Hanya client yang mengubah field ini → aman diterapkan.
                    $toApply[$field] = $rawChanges[$field];
                } else {
                    $conflictingFields[] = $field;
                }
            }
        }

        if (! empty($conflictingFields)) {
            $conflict = $this->createConflict(
                client: $client,
                user: $user,
                operation: 'update',
                idempotencyKey: $key,
                baseVersion: $baseVersion,
                serverVersion: $serverVersion,
                conflictingFields: $conflictingFields,
                baseValues: $baseValues,
                clientValues: $rawChanges,
                serverValues: array_intersect_key($server, array_flip(array_keys($rawChanges))) ?: $server,
            );

            return $this->conflictResult($conflict);
        }

        if (! empty($toApply)) {
            $this->applyFields($user, $toApply);
        }

        return [
            'http' => 200,
            'body' => ['data' => $this->snapshot($user)],
            'status' => 'succeeded',
            'user_id' => $user->id,
        ];
    }

    protected function handleDelete(Client $client, int $ssoId, array $payload, ?string $key): array
    {
        $this->assertAllowedKeys($payload, ['base_version', 'reason'], 'payload');

        $validator = Validator::make($payload, [
            'base_version' => ['required', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            $this->throwValidation($validator->errors()->toArray());
        }

        $user = User::withTrashed()->lockForUpdate()->find($ssoId);

        if (! $user) {
            throw new SyncException('not_found', 'User tidak ditemukan.', 404);
        }

        $baseVersion = (int) $payload['base_version'];
        $serverVersion = (int) $user->sync_version;

        if ($user->trashed()) {
            // Sudah terhapus → 200 idempotent dengan tombstone.
            return [
                'http' => 200,
                'body' => ['data' => [
                    'sso_id' => $user->id,
                    'sync_version' => (int) $user->sync_version,
                    'deleted_at' => $user->deleted_at?->toIso8601String(),
                ]],
                'status' => 'succeeded',
                'user_id' => $user->id,
            ];
        }

        if ($baseVersion > $serverVersion) {
            throw new SyncException('invalid_base_version', 'base_version melebihi versi server.', 422, [
                'base_version' => $baseVersion,
                'server_version' => $serverVersion,
            ]);
        }

        if ($baseVersion < $serverVersion) {
            $conflict = $this->createConflict(
                client: $client,
                user: $user,
                operation: 'delete',
                idempotencyKey: $key,
                baseVersion: $baseVersion,
                serverVersion: $serverVersion,
                conflictingFields: [],
                baseValues: null,
                clientValues: [
                    'deleted_at' => now()->toIso8601String(),
                    'reason' => $payload['reason'] ?? null,
                ],
                serverValues: $this->canonicalServerValues($user),
            );

            return $this->conflictResult($conflict);
        }

        $user->delete();
        $this->tokens->revokeForUser($user->id);

        return [
            'http' => 200,
            'body' => ['data' => [
                'sso_id' => $user->id,
                'sync_version' => (int) $user->sync_version,
                'deleted_at' => $user->deleted_at?->toIso8601String(),
            ]],
            'status' => 'succeeded',
            'user_id' => $user->id,
        ];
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

    protected function identityExistsResult(User $existing, string $field): array
    {
        $message = match ($field) {
            'nik' => 'NIK sudah digunakan user lain.',
            'username' => 'Username sudah digunakan user lain.',
            'email' => 'Email sudah digunakan user lain.',
            default => "Field {$field} sudah digunakan user lain.",
        };

        return [
            'http' => 409,
            'body' => [
                'code' => 'identity_exists',
                'message' => $message,
                'existing_sso_id' => $existing->id,
                'field' => $field,
                'details' => ['existing_sso_id' => $existing->id, 'field' => $field],
            ],
            'status' => 'failed',
            'user_id' => $existing->id,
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

    protected function rejectPassword(array $payload): void
    {
        if (array_key_exists('password', $payload)) {
            $this->throwValidation(['password' => ['Password tidak dapat disinkronkan.']]);
        }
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

    protected function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(fn ($v) => $this->canonicalize($v), $value);
    }
}
