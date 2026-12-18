<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use Laravel\Passport\Client;
use Laravel\Passport\Events\AccessTokenCreated;
use Laravel\Passport\Events\AccessTokenRevoked;
use Laravel\Passport\Events\RefreshTokenCreated;

class OAuthAuditListener
{
    public function __construct(protected AuditLogger $audit)
    {
    }

    public function handleAccessTokenCreated(AccessTokenCreated $event): void
    {
        $actor = $this->actorForToken($event->userId, $event->clientId);

        $this->audit->log(
            event: 'oauth.token.issued',
            category: 'auth',
            description: 'Access token OAuth2 diterbitkan',
            subject: null,
            old: null,
            new: null,
            changedFields: [],
            metadata: [
                'token_id' => $event->tokenId,
                'user_id' => $event->userId,
                'client_id' => $event->clientId,
            ],
            actor: $actor,
            source: 'api',
        );
    }

    public function handleRefreshTokenCreated(RefreshTokenCreated $event): void
    {
        $this->audit->log(
            event: 'oauth.token.refreshed',
            category: 'auth',
            description: 'Refresh token OAuth2 diterbitkan',
            subject: null,
            old: null,
            new: null,
            changedFields: [],
            metadata: [
                'refresh_token_id' => $event->refreshTokenId,
                'access_token_id' => $event->accessTokenId,
            ],
            actor: ['actor_type' => 'system', 'actor_label' => 'oauth', 'source' => 'api'],
            source: 'api',
        );
    }

    public function handleAccessTokenRevoked(AccessTokenRevoked $event): void
    {
        $this->audit->log(
            event: 'oauth.token.revoked',
            category: 'auth',
            description: 'Access token OAuth2 dicabut',
            subject: null,
            old: null,
            new: null,
            changedFields: [],
            metadata: ['token_id' => $event->tokenId],
            actor: ['actor_type' => 'system', 'actor_label' => 'oauth', 'source' => 'api'],
            source: 'api',
        );
    }

    protected function actorForToken(?string $userId, ?string $clientId): array
    {
        if ($userId) {
            $user = User::withTrashed()->find($userId);

            if ($user) {
                return AuditLogger::actorFromUser($user, 'api', $clientId);
            }
        }

        if ($clientId) {
            $client = Client::find($clientId);

            if ($client) {
                return [
                    'actor_type' => 'client',
                    'actor_id' => (string) $client->id,
                    'actor_label' => $client->name,
                    'client_id' => $client->id,
                    'source' => 'api',
                ];
            }
        }

        return ['actor_type' => 'system', 'actor_label' => 'oauth', 'source' => 'api'];
    }
}
