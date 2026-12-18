<?php

namespace App\Services\SigningKeys;

use App\Models\SigningKey;
use App\Models\User;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\TokenRevoker;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class SigningKeyService
{
    public function __construct(
        protected KeyStore $store,
        protected AuditLogger $audit,
        protected AuditContext $context,
        protected TokenRevoker $tokens,
    ) {
    }

    public function store(): KeyStore
    {
        return $this->store;
    }

    public function activeKey(): ?SigningKey
    {
        return SigningKey::where('status', SigningKey::STATUS_ACTIVE)->latest('id')->first();
    }

    /**
     * Apakah file key tersedia untuk Passport (endpoint OAuth dapat menandatangani token).
     */
    public function isAvailable(): bool
    {
        return $this->store->exists();
    }

    /**
     * Adopsi key hasil CLI (passport:keys) yang belum tercatat di metadata.
     */
    public function syncFromFiles(?string $source = 'cli', ?User $actor = null): ?SigningKey
    {
        return $this->withLock(function () use ($source, $actor) {
            if (! $this->store->exists()) {
                return $this->activeKey();
            }

            $publicPem = $this->store->readPublic();
            $fingerprint = $this->store->fingerprint($publicPem);
            $active = $this->activeKey();

            if ($active && hash_equals($active->public_key_fingerprint, $fingerprint)) {
                return $active;
            }

            return DB::transaction(function () use ($active, $publicPem, $fingerprint, $source, $actor) {
                if ($active) {
                    $active->update([
                        'status' => SigningKey::STATUS_RETIRED,
                        'retired_at' => now(),
                    ]);
                }

                $length = $this->store->keyLength($publicPem);

                $key = SigningKey::create([
                    'kid' => (string) Str::ulid(),
                    'type' => 'oauth_rsa',
                    'status' => SigningKey::STATUS_ACTIVE,
                    'algorithm' => 'RS256',
                    'key_length' => $length,
                    'public_key' => $publicPem,
                    'public_key_fingerprint' => $fingerprint,
                    'source' => $source,
                    'created_by' => $actor?->id,
                    'activated_at' => now(),
                ]);

                $this->audit->log(
                    event: 'signing_key.adoption',
                    category: 'signing_key',
                    description: "Signing key dari file diadopsi (kid {$key->kid})",
                    subject: $key,
                    old: $active ? ['status' => $active->status, 'kid' => $active->kid] : [],
                    new: ['status' => $key->status, 'kid' => $key->kid, 'fingerprint' => $fingerprint, 'key_length' => $length],
                    changedFields: ['status'],
                    metadata: ['source_file' => true],
                    actor: $actor ? AuditLogger::actorFromUser($actor, 'web') : ['actor_type' => 'system', 'actor_label' => 'passport:keys', 'source' => 'cli'],
                    source: $source === 'dashboard' ? 'web' : 'cli',
                );

                return $key;
            });
        });
    }

    /**
     * Generate signing key pertama dari dashboard (hanya bila belum ada key aktif).
     */
    public function generate(int $bits, ?User $actor): SigningKey
    {
        return $this->withLock(function () use ($bits, $actor) {
            if ($this->activeKey() || $this->store->exists()) {
                throw ValidationException::withMessages([
                    'key' => 'Signing key aktif sudah tersedia. Gunakan Rotasi Key untuk membuat key baru.',
                ]);
            }

            [$privatePem, $publicPem] = $this->store->generateKeyPair($bits);
            $this->store->writeAtomically($privatePem, $publicPem);

            try {
                return DB::transaction(function () use ($publicPem, $bits, $actor) {
                    $fingerprint = $this->store->fingerprint($publicPem);

                    $key = SigningKey::create([
                        'kid' => (string) Str::ulid(),
                        'type' => 'oauth_rsa',
                        'status' => SigningKey::STATUS_ACTIVE,
                        'algorithm' => 'RS256',
                        'key_length' => $bits,
                        'public_key' => $publicPem,
                        'public_key_fingerprint' => $fingerprint,
                        'source' => 'dashboard',
                        'created_by' => $actor?->id,
                        'activated_at' => now(),
                    ]);

                    $this->audit->log(
                        event: 'signing_key.generated',
                        category: 'signing_key',
                        description: "Signing key baru dibuat (kid {$key->kid}, {$bits} bit)",
                        subject: $key,
                        old: [],
                        new: [
                            'kid' => $key->kid,
                            'status' => $key->status,
                            'algorithm' => $key->algorithm,
                            'key_length' => $bits,
                            'fingerprint' => $fingerprint,
                        ],
                        changedFields: ['status', 'kid', 'fingerprint'],
                        actor: $actor ? AuditLogger::actorFromUser($actor, 'web') : null,
                        source: 'web',
                    );

                    return $key;
                });
            } catch (\Throwable $e) {
                // Rollback file bila metadata gagal disimpan.
                $this->store->deleteFiles();
                throw $e;
            }
        });
    }

    /**
     * Rotasi key: buat pasangan baru, jadikan aktif, key lama retired,
     * cabut access token & auth code lama (refresh token dipertahankan).
     */
    public function rotate(User $actor, ?string $reason = null): SigningKey
    {
        return $this->withLock(function () use ($actor, $reason) {
            $old = $this->activeKey();

            if (! $old && $this->store->exists()) {
                $old = $this->syncFromFiles('cli', $actor);
            }

            if (! $old) {
                throw ValidationException::withMessages([
                    'key' => 'Belum ada signing key aktif untuk dirotasi. Generate key terlebih dahulu.',
                ]);
            }

            $bits = (int) config('sso.key_bits', 4096);
            [$privatePem, $publicPem] = $this->store->generateKeyPair($bits);
            $this->store->writeAtomically($privatePem, $publicPem);

            return DB::transaction(function () use ($old, $publicPem, $bits, $actor, $reason) {
                $old->update([
                    'status' => SigningKey::STATUS_RETIRED,
                    'retired_at' => now(),
                ]);

                $fingerprint = $this->store->fingerprint($publicPem);

                $new = SigningKey::create([
                    'kid' => (string) Str::ulid(),
                    'type' => 'oauth_rsa',
                    'status' => SigningKey::STATUS_ACTIVE,
                    'algorithm' => 'RS256',
                    'key_length' => $bits,
                    'public_key' => $publicPem,
                    'public_key_fingerprint' => $fingerprint,
                    'source' => 'dashboard',
                    'created_by' => $actor->id,
                    'activated_at' => now(),
                ]);

                $revoked = $this->tokens->revokeAccessTokensAndAuthCodes();

                $this->audit->log(
                    event: 'signing_key.rotated',
                    category: 'signing_key',
                    description: "Signing key dirotasi: {$old->kid} → {$new->kid}",
                    subject: $new,
                    old: ['kid' => $old->kid, 'status' => SigningKey::STATUS_ACTIVE, 'fingerprint' => $old->public_key_fingerprint],
                    new: ['kid' => $new->kid, 'status' => SigningKey::STATUS_ACTIVE, 'fingerprint' => $fingerprint, 'key_length' => $bits],
                    changedFields: ['kid', 'fingerprint', 'status'],
                    metadata: [
                        'old_kid' => $old->kid,
                        'new_kid' => $new->kid,
                        'access_tokens_revoked' => $revoked['access_tokens'],
                        'auth_codes_revoked' => $revoked['auth_codes'],
                        'reason' => $reason,
                    ],
                    actor: AuditLogger::actorFromUser($actor, 'web'),
                    source: 'web',
                );

                return $new;
            });
        });
    }

    /**
     * Cabut key retired (metadata) atau key aktif (emergency: hapus file & semua token).
     */
    public function revoke(SigningKey $key, User $actor, string $reason): SigningKey
    {
        return $this->withLock(function () use ($key, $actor, $reason) {
            $key->refresh();

            if ($key->isRevoked()) {
                throw ValidationException::withMessages(['key' => 'Signing key sudah dicabut.']);
            }

            if ($key->isRetired()) {
                $key->update([
                    'status' => SigningKey::STATUS_REVOKED,
                    'revoked_at' => now(),
                    'revoked_by' => $actor->id,
                    'revoke_reason' => $reason,
                ]);

                $this->audit->log(
                    event: 'signing_key.revoked',
                    category: 'signing_key',
                    description: "Signing key retired dicabut (kid {$key->kid})",
                    subject: $key,
                    old: ['status' => SigningKey::STATUS_RETIRED],
                    new: ['status' => SigningKey::STATUS_REVOKED, 'reason' => $reason],
                    changedFields: ['status'],
                    metadata: ['kid' => $key->kid, 'emergency' => false, 'reason' => $reason],
                    actor: AuditLogger::actorFromUser($actor, 'web'),
                    source: 'web',
                );

                return $key->fresh();
            }

            // Emergency revoke key aktif.
            return DB::transaction(function () use ($key, $actor, $reason) {
                $counts = $this->tokens->revokeAll();

                if (! $this->store->deleteFiles()) {
                    throw new RuntimeException('Gagal menghapus file signing key.');
                }

                $key->update([
                    'status' => SigningKey::STATUS_REVOKED,
                    'revoked_at' => now(),
                    'revoked_by' => $actor->id,
                    'revoke_reason' => $reason,
                ]);

                $this->audit->log(
                    event: 'signing_key.revoked',
                    category: 'signing_key',
                    description: "Signing key aktif dicabut darurat (kid {$key->kid})",
                    subject: $key,
                    old: ['status' => SigningKey::STATUS_ACTIVE],
                    new: ['status' => SigningKey::STATUS_REVOKED, 'reason' => $reason],
                    changedFields: ['status'],
                    metadata: [
                        'kid' => $key->kid,
                        'emergency' => true,
                        'reason' => $reason,
                        'access_tokens_revoked' => $counts['access_tokens'],
                        'refresh_tokens_revoked' => $counts['refresh_tokens'],
                        'auth_codes_revoked' => $counts['auth_codes'],
                    ],
                    actor: AuditLogger::actorFromUser($actor, 'web'),
                    source: 'web',
                );

                return $key->fresh();
            });
        });
    }

    protected function withLock(\Closure $callback): mixed
    {
        $lock = Cache::lock('sso:signing-keys', 60);

        try {
            return $lock->block(10, $callback);
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            throw new RuntimeException('Operasi signing key sedang berjalan. Coba lagi beberapa saat.');
        }
    }
}
