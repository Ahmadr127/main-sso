<?php

namespace App\Services\Sync;

use App\Models\OrganizationUnit;
use App\Models\Role;
use App\Models\SsoClientSetting;
use App\Models\SyncConflict;
use App\Models\SyncUserState;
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
    /**
     * Field yang boleh dipertukarkan lewat Sync API.
     *
     * `role` SENGAJA TIDAK disinkronkan: role ditentukan lokal oleh masing-masing
     * client (RBAC tiap aplikasi berbeda), bukan oleh SSO.
     *
     * `password` ikut disinkronkan agar kredensial lokal client (yang dipakai
     * untuk login langsung) sama dengan SSO. Hash bcrypt dibandingkan apa adanya,
     * jadi sisi yang tidak berubah tidak menghasilkan konflik.
     */
    public const SYNC_FIELDS = ['name', 'nik', 'username', 'email', 'password', 'organization_unit'];

    /**
     * Field lama yang mungkin masih dikirim client versi sebelumnya.
     * Diabaikan diam-diam (bukan 422) supaya rollout bertahap aman.
     */
    public const IGNORED_FIELDS = ['role'];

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
            // `role` tidak ikut dikirim: role dikelola lokal oleh tiap client.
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
     * Nilai field tersinkron dalam bentuk kanonik (kode unit).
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
            // `role` tidak termasuk nilai tersinkron (dikelola lokal oleh client).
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
            // `u` disimpan sebagai UTC oleh encodeCursor(). Parse eksplisit sebagai
            // UTC, lalu konversi ke timezone aplikasi: kolom `users.updated_at`
            // menyimpan wall-time timezone aplikasi, bukan UTC. Tanpa konversi ini,
            // hub yang timezone-nya bukan UTC (mis. Asia/Jakarta) menggeser bound
            // query ke belakang sehingga paginasi pull berputar di halaman yang sama
            // dan perubahan terbaru (mis. reset password) tidak pernah sampai ke client.
            $u = Carbon::parse((string) $data['u'], 'UTC')->setTimezone(config('app.timezone'));
        } catch (\Throwable) {
            throw new SyncException('validation_failed', 'Cursor tidak valid.', 422, [
                'errors' => ['cursor' => ['Cursor tidak valid.']],
            ]);
        }

        return [
            'u' => $u,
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
        $startedAt = microtime(true);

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

        $this->auditReconcile($client, count($operations), $results, $page, $startedAt);

        return [
            'data' => $page['data'],
            'meta' => $page['meta'],
            'results' => $results,
        ];
    }

    /**
     * Catat ringkasan setiap pemanggilan reconcile ke audit log, termasuk yang
     * tidak mengubah data, agar aktivitas scheduler tiap client terlihat di SSO.
     * Perubahan user tetap tercatat terpisah lewat UserObserver.
     *
     * @param  array<int, array<string, mixed>>  $results
     * @param  array{data?: array<int, mixed>, meta?: array<string, mixed>}  $page
     */
    protected function auditReconcile(Client $client, int $pushCount, array $results, array $page, float $startedAt): void
    {
        $summary = [];

        foreach ($results as $result) {
            $status = (string) ($result['status'] ?? 'unknown');
            $code = $status === 'succeeded'
                ? (string) ($result['code'] ?? 'succeeded')
                : $status;

            $summary[$code] = ($summary[$code] ?? 0) + 1;
        }

        $pullCount = count($page['data'] ?? []);

        $summaryParts = [];

        foreach ($summary as $code => $count) {
            $summaryParts[] = "{$code} {$count}";
        }

        $pushSummary = $summaryParts === [] ? '' : ' ('.implode(', ', $summaryParts).')';

        $this->audit->log(
            event: 'sync.reconciled',
            category: 'sync',
            description: "Sinkronisasi client {$client->name}: push {$pushCount}{$pushSummary}, tarik {$pullCount} user",
            metadata: [
                'client_id' => $client->id,
                'push_count' => $pushCount,
                'pull_count' => $pullCount,
                'results' => $summary,
                'has_more' => (bool) ($page['meta']['has_more'] ?? false),
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ],
            actor: AuditLogger::actorFromClient($client),
            source: 'sync',
        );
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
            $this->assertAllowedKeys($data, [...self::SYNC_FIELDS, ...self::IGNORED_FIELDS], 'data');

            // Field yang tidak lagi disinkronkan (mis. `role`) dibuang sebelum
            // diproses supaya tidak ada jalur penulisan tersisa.
            foreach (self::IGNORED_FIELDS as $ignored) {
                unset($data[$ignored]);
            }

            $deleted = (bool) ($operation['deleted'] ?? false);

            if (! $deleted) {
                $dataValidator = Validator::make($data, [
                    'name' => ['required', 'string', 'max:255'],
                    'nik' => ['nullable', 'string', 'max:50'],
                    'username' => ['required', 'string', 'max:255'],
                    'email' => ['required', 'email', 'max:255'],
                    'password' => ['nullable', 'string'],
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
                    return $this->reconcileCreate($client, $settings, $data, $index);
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

    protected function reconcileCreate(Client $client, SsoClientSetting $settings, array $data, int $index): array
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

        // Role TIDAK diambil dari client: user baru selalu memakai role default SSO.
        // Role tiap aplikasi client dikelola lokal oleh aplikasi tersebut.
        $role = Role::where('name', 'user')->first();

        // Unit organisasi bisa berbeda granularitas antar sistem (PUM 61 unit, SSO 14).
        // Unit yang tidak dikenal SSO TIDAK boleh menggagalkan pembuatan user:
        // user tetap dibuat tanpa unit dan hasilnya membawa `warnings`.
        $unitInput = $data['organization_unit'] ?? null;
        $unit = $this->matchOrganizationUnit($unitInput);
        $warnings = [];

        if (is_string($unitInput) && trim($unitInput) !== '' && ! $unit) {
            $warnings[] = "Unit organisasi '{$unitInput}' tidak dikenal di SSO; user dibuat tanpa unit.";
        }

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

        // Client pembuat sudah memegang nilai ini: jadikan base untuk merge berikutnya.
        $this->recordClientState($client, $user, $this->canonicalServerValues($user));

        return $this->reconcileResult($index, 'create', 'succeeded', array_filter([
            'code' => 'created',
            'data' => $this->snapshot($user),
            'warnings' => $warnings ?: null,
        ]));
    }

    protected function reconcileUpdate(Client $client, SsoClientSetting $settings, User $user, array $operation, array $data, int $index): array
    {
        if (! $settings->can_update_users) {
            return $this->reconcileForbidden($index, 'update');
        }

        $server = $this->canonicalServerValues($user);
        $changes = [];

        // First link: client belum pernah tertaut ke user SSO ini (sso_id & base_version
        // kosong). Data lokal adalah data pra-sinkronisasi yang belum tentu setara.
        // SSO = source of truth: jangan timpa data SSO, jangan buka konflik. Client
        // langsung menautkan diri dan memakai snapshot server.
        if (empty($operation['sso_id']) && ($operation['base_version'] ?? null) === null) {
            $this->recordClientState($client, $user, $server);

            return $this->reconcileResult($index, 'update', 'succeeded', [
                'code' => 'linked',
                'message' => 'User ditautkan ke SSO; data lokal mengikuti SSO.',
                'data' => $this->snapshot($user),
            ]);
        }

        // `organization_unit` sengaja TIDAK diikutkan pada update: granularitas unit
        // berbeda antar sistem (SSO 14 unit, PUM 61 unit). Arah aman adalah
        // SSO -> client (lihat snapshot/pull). Unit dari client hanya dipakai saat
        // create bila kodenya dikenal SSO (lihat reconcileCreate).
        foreach (array_diff(self::SYNC_FIELDS, ['organization_unit']) as $field) {
            // Password hanya diproses bila dikirim eksplisit dan non-kosong.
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
            // Tidak ada perbedaan dengan server: client sudah sinkron.
            // Konflik terbuka (bila ada) sengaja DIBIARKAN terbuka: keputusan
            // "pakai data client / server" tetap milik admin SSO.
            $this->recordClientState($client, $user, $server);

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

        // Base per-field: nilai yang terakhir diketahui client (state per client).
        $base = $this->clientStateValues($client, $user);

        // 1) Konflik masih terbuka untuk (client, user) ini: JANGAN terapkan apa pun.
        //    Perbarui isi konflik agar mencerminkan kondisi terbaru (tanpa menumpuk
        //    baris baru), lalu kembalikan konflik yang sama.
        $openConflict = SyncConflict::where('client_id', $client->id)
            ->where('user_id', $user->id)
            ->where('operation', 'update')
            ->where('status', SyncConflict::STATUS_OPEN)
            ->first();

        if ($openConflict) {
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

        // 2) Loop-breaker: data client yang persis sama sudah pernah diputuskan admin
        //    dengan opsi "Gunakan Data SSO". Jangan buka konflik lagi; kembalikan
        //    snapshot server agar client menariknya dan berhenti mengulang data basi.
        if ($this->alreadyResolvedInFavorOfServer($client, $user, $changes)) {
            return $this->reconcileResult($index, 'update', 'succeeded', [
                'code' => 'unchanged',
                'data' => $this->snapshot($user),
            ]);
        }

        // 3) Three-way merge per field:
        //    - server tidak berubah sejak base  -> perubahan client aman diterapkan
        //    - client tidak berubah sejak base  -> pakai nilai server (tidak perlu konflik)
        //    - keduanya berubah                 -> konflik
        $mergeable = [];
        $conflicting = [];
        $conflictClientValues = [];
        $conflictServerValues = [];
        $conflictBaseValues = [];

        foreach ($changes as $field => $rawValue) {
            $incoming = $this->canonicalClientValue($field, $rawValue);
            $serverValue = $server[$field] ?? null;

            if ($user->trashed()) {
                // Update pada user yang sudah dihapus di SSO selalu butuh keputusan admin.
                $conflicting[] = $field;
                $conflictClientValues[$field] = $rawValue;
                $conflictServerValues[$field] = $serverValue;
                continue;
            }

            if ($base === null || ! array_key_exists($field, $base)) {
                // Tanpa base per-field: kalau versi client sudah sama dengan server,
                // tidak ada perubahan bersamaan -> aman diterapkan.
                if ($baseVersion >= $serverVersion) {
                    $mergeable[$field] = $rawValue;
                } else {
                    $conflicting[] = $field;
                    $conflictClientValues[$field] = $rawValue;
                    $conflictServerValues[$field] = $serverValue;
                }
                continue;
            }

            $baseValue = $this->canonicalClientValue($field, $base[$field] ?? null);

            if ($this->valuesEqual($serverValue, $baseValue)) {
                // Server tidak berubah: perubahan client tidak bertabrakan.
                $mergeable[$field] = $rawValue;
            } elseif ($this->valuesEqual($incoming, $baseValue)) {
                // Client tidak berubah: server yang menang, tidak ada konflik.
                continue;
            } else {
                $conflicting[] = $field;
                $conflictClientValues[$field] = $rawValue;
                $conflictServerValues[$field] = $serverValue;
                $conflictBaseValues[$field] = $baseValue;
            }
        }

        if ($conflicting !== []) {
            $conflict = $this->createConflict(
                client: $client,
                user: $user,
                operation: 'update',
                idempotencyKey: null,
                baseVersion: $baseVersion,
                serverVersion: $serverVersion,
                conflictingFields: $conflicting,
                baseValues: $conflictBaseValues !== [] ? $conflictBaseValues : null,
                clientValues: $conflictClientValues,
                serverValues: $conflictServerValues,
            );

            return $this->reconcileConflictResult($index, 'update', $conflict);
        }

        if ($mergeable !== []) {
            $this->applyFields($user, $mergeable);
            $user->refresh();
        }

        $this->recordClientState($client, $user, $this->canonicalServerValues($user));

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
        sort($conflictingFields);

        // Dedupe: satu konflik terbuka per (client, user, operasi).
        // Push berulang dari client yang sama tidak boleh menumpuk baris baru.
        $existing = SyncConflict::where('client_id', $client->id)
            ->where('user_id', $user->id)
            ->where('operation', $operation)
            ->where('status', SyncConflict::STATUS_OPEN)
            ->first();

        if ($existing) {
            // Perbarui isi konflik agar mencerminkan kondisi terbaru, tanpa
            // menambah baris. Nilai yang belum ada tidak ditimpa dengan null.
            $existing->fill([
                'base_version' => $baseVersion,
                'server_version' => $serverVersion,
                'conflicting_fields' => $conflictingFields,
                'base_values' => $baseValues ?? $existing->base_values,
                'client_values' => $clientValues,
                'server_values' => $serverValues,
            ]);

            if ($existing->isDirty()) {
                $existing->save();
            }

            return $existing;
        }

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
    // State per client (base three-way merge)
    // ---------------------------------------------------------------------

    /**
     * Apakah data client yang sama persis sudah pernah diputuskan admin dengan
     * opsi "Gunakan Data SSO"? Jika ya, konflik tidak perlu dibuka ulang.
     *
     * @param  array<string, mixed>  $clientValues
     */
    protected function alreadyResolvedInFavorOfServer(Client $client, User $user, array $clientValues): bool
    {
        if ($clientValues === []) {
            return false;
        }

        $resolved = SyncConflict::where('client_id', $client->id)
            ->where('user_id', $user->id)
            ->where('operation', 'update')
            ->where('status', SyncConflict::STATUS_RESOLVED_SERVER)
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        foreach ($resolved as $conflict) {
            $previous = $conflict->client_values ?? [];

            if ($previous === []) {
                continue;
            }

            $same = true;
            foreach ($clientValues as $field => $value) {
                if (! array_key_exists($field, $previous)) {
                    $same = false;
                    break;
                }

                if (! $this->valuesEqual(
                    $this->canonicalClientValue($field, $value),
                    $this->canonicalClientValue($field, $previous[$field]),
                )) {
                    $same = false;
                    break;
                }
            }

            if ($same) {
                return true;
            }
        }

        return false;
    }

    /**
     * Nilai field tersinkron yang terakhir diketahui client.
     *
     * @return array<string, mixed>|null
     */
    protected function clientStateValues(Client $client, User $user): ?array
    {
        $state = SyncUserState::where('client_id', $client->id)
            ->where('user_id', $user->id)
            ->first();

        $values = $state?->values;

        return is_array($values) ? $values : null;
    }

    /**
     * Catat nilai yang kini dipegang client setelah sinkronisasi sukses.
     *
     * @param  array<string, mixed>  $values
     */
    protected function recordClientState(Client $client, User $user, array $values): void
    {
        SyncUserState::updateOrCreate(
            ['client_id' => $client->id, 'user_id' => $user->id],
            [
                'sync_version' => (int) $user->sync_version,
                'values' => $values,
                'synced_at' => now(),
            ],
        );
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
                    // Data server tidak berubah. Cukup pastikan versi server naik bila
                    // perlu supaya client menarik snapshot, TAPI jangan naikkan bila
                    // tidak ada perubahan: kenaikan versi memaksa client lain ikut
                    // menarik ulang dan memicu gelombang konflik baru.
                    if ((int) $user->sync_version <= (int) $conflict->server_version) {
                        $user->forceFill(['sync_version' => (int) $user->sync_version + 1])->save();
                    }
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

                // Konflik lain yang masih terbuka untuk (client, user) yang sama
                // adalah duplikat/versi basi dari masalah yang baru saja diputuskan:
                // tutup sekaligus agar tidak muncul lagi di daftar terbuka.
                if ($conflict->user_id) {
                    SyncConflict::where('client_id', $conflict->client_id)
                        ->where('user_id', $conflict->user_id)
                        ->where('status', SyncConflict::STATUS_OPEN)
                        ->where('id', '!=', $conflict->id)
                        ->update([
                            'status' => $newStatus,
                            'resolution_note' => 'Ditutup otomatis mengikuti resolusi konflik #'.$conflict->id,
                            'resolved_by' => $actor->id,
                            'resolved_at' => now(),
                            'updated_at' => now(),
                        ]);
                }

                // Base client sengaja TIDAK diubah di sini: base harus mencerminkan
                // data yang benar-benar dipegang client. Client akan menarik snapshot
                // hasil resolusi, lalu push berikutnya tercatat sebagai base baru.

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
     * Terapkan field tersinkron ke user (organization_unit di-resolve).
     *
     * `role` tidak pernah diterapkan di sini: role dikelola lokal oleh client.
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
                case 'organization_unit':
                    // Toleran: unit yang tidak dikenal SSO tidak boleh menggagalkan
                    // resolusi konflik; kolom unit dibiarkan seperti kondisi sekarang.
                    $unit = $this->matchOrganizationUnit($value);
                    if ($unit) {
                        $attributes['organization_unit_id'] = $unit->id;
                    }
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

    /**
     * Cari unit organisasi SSO berdasarkan kode atau nama. Mengembalikan null
     * bila tidak dikenal (tidak melempar) — dipakai pada jalur create.
     */
    protected function matchOrganizationUnit(mixed $value): ?OrganizationUnit
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        $needle = strtoupper($value);

        return OrganizationUnit::whereRaw('UPPER(code) = ?', [$needle])->first()
            ?? OrganizationUnit::whereRaw('UPPER(name) = ?', [$needle])->first();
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
