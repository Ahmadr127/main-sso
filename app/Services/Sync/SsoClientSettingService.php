<?php

namespace App\Services\Sync;

use App\Models\SsoClientSetting;
use App\Models\User;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\TokenRevoker;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Passport\Client;

class SsoClientSettingService
{
    public function __construct(
        protected AuditLogger $audit,
        protected AuditContext $context,
        protected TokenRevoker $tokens,
    ) {
    }

    public function find(string $clientId): ?SsoClientSetting
    {
        return SsoClientSetting::find($clientId);
    }

    /**
     * @return array{sync_enabled: bool, can_create_users: bool, can_update_users: bool, can_delete_users: bool, can_reset_passwords: bool}
     */
    public function flagsFor(?SsoClientSetting $settings): array
    {
        return [
            'sync_enabled' => (bool) ($settings?->sync_enabled ?? false),
            'can_create_users' => (bool) ($settings?->can_create_users ?? false),
            'can_update_users' => (bool) ($settings?->can_update_users ?? false),
            'can_delete_users' => (bool) ($settings?->can_delete_users ?? false),
            'can_reset_passwords' => (bool) ($settings?->can_reset_passwords ?? false),
        ];
    }

    public function update(Client $client, array $data, User $actor): SsoClientSetting
    {
        $newFlags = [
            'sync_enabled' => (bool) ($data['sync_enabled'] ?? false),
            'can_create_users' => (bool) ($data['can_create_users'] ?? false),
            'can_update_users' => (bool) ($data['can_update_users'] ?? false),
            'can_delete_users' => (bool) ($data['can_delete_users'] ?? false),
            'can_reset_passwords' => (bool) ($data['can_reset_passwords'] ?? false),
        ];

        if ($newFlags['sync_enabled']) {
            if ($client->revoked) {
                throw ValidationException::withMessages([
                    'sync_enabled' => 'Client yang sudah dicabut tidak dapat mengaktifkan sinkronisasi.',
                ]);
            }

            if (! $client->confidential()) {
                throw ValidationException::withMessages([
                    'sync_enabled' => 'Sinkronisasi membutuhkan client confidential (memiliki client secret).',
                ]);
            }
        }

        return DB::transaction(function () use ($client, $newFlags, $actor) {
            $old = SsoClientSetting::find($client->id);
            $oldFlags = $this->flagsFor($old);
            $oldGrants = $client->grant_types ?? [];

            $grants = $oldGrants;

            if ($newFlags['sync_enabled'] && ! in_array('client_credentials', $grants, true)) {
                $grants[] = 'client_credentials';
            }

            if (! $newFlags['sync_enabled']) {
                $grants = array_values(array_filter($grants, fn ($g) => $g !== 'client_credentials'));
            }

            if ($grants !== $oldGrants) {
                $client->grant_types = array_values(array_unique($grants));
                $client->save();
            }

            if (! $newFlags['sync_enabled']) {
                // Token client_credentials yang masih beredar langsung dicabut.
                $this->tokens->revokeClientTokens($client->id);
            }

            $settings = SsoClientSetting::updateOrCreate(
                ['client_id' => $client->id],
                array_merge($newFlags, ['updated_by' => $actor->id]),
            );

            $this->audit->log(
                event: 'sync.settings.updated',
                category: 'sync',
                description: "Pengaturan sinkronisasi client {$client->name} diperbarui",
                subject: $settings,
                old: array_merge($oldFlags, ['grant_types' => $oldGrants]),
                new: array_merge($newFlags, ['grant_types' => $client->grant_types ?? []]),
                changedFields: array_keys(array_filter(array_merge($oldFlags, ['grant_types' => $oldGrants]), function ($value, $key) use ($newFlags, $client) {
                    $current = $key === 'grant_types' ? ($client->grant_types ?? []) : $newFlags[$key];

                    return json_encode($value) !== json_encode($current);
                }, ARRAY_FILTER_USE_BOTH)),
                metadata: ['client_id' => $client->id, 'client_name' => $client->name],
                actor: AuditLogger::actorFromUser($actor, 'web'),
                source: 'web',
            );

            return $settings->fresh();
        });
    }
}
