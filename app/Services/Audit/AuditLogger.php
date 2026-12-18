<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Passport\Client;

class AuditLogger
{
    private const MAX_VALUE_LENGTH = 2000;

    private const SENSITIVE_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'remember_token',
        'secret',
        'client_secret',
        'plain_secret',
        'access_token',
        'refresh_token',
        'id_token',
        'token',
        'private_key',
        'authorization',
    ];

    private const SUBJECT_TYPES = [
        User::class => 'user',
        \App\Models\Role::class => 'role',
        \App\Models\Permission::class => 'permission',
        \App\Models\OrganizationType::class => 'organization_type',
        \App\Models\OrganizationUnit::class => 'organization_unit',
        Client::class => 'sso_client',
        \App\Models\SigningKey::class => 'signing_key',
        \App\Models\SyncConflict::class => 'sync_conflict',
        \App\Models\SsoClientSetting::class => 'sso_client_setting',
    ];

    public function __construct(protected AuditContext $context)
    {
    }

    public function log(
        string $event,
        string $category,
        string $description,
        ?Model $subject = null,
        ?array $old = null,
        ?array $new = null,
        ?array $changedFields = null,
        array $metadata = [],
        ?array $actor = null,
        ?string $source = null,
    ): AuditLog {
        $subjectType = null;
        $subjectId = null;

        if ($subject) {
            $subjectType = self::SUBJECT_TYPES[$subject::class]
                ?? Str::snake(class_basename($subject));
            $subjectId = (string) $subject->getKey();
        }

        $request = app()->runningUnitTests() ? null : request();
        // Request juga tersedia saat feature test HTTP berjalan.
        if (app()->bound('request')) {
            $request = request();
        }

        $resolved = $this->resolveActor($actor, $source);

        // Ip & user agent hanya diambil saat ada request HTTP nyata (bukan CLI murni).
        $ip = null;
        $userAgent = null;

        if ($request && ! app()->runningInConsole() || ($request && $request->headers->count() > 0)) {
            $ip = $request->ip();
            $userAgent = $request->userAgent() ? Str::limit($request->userAgent(), 1000) : null;

            if (! isset($metadata['request_id']) && $request->headers->has('X-Request-Id')) {
                $metadata['request_id'] = Str::limit((string) $request->header('X-Request-Id'), 100);
            }
        }

        $old = $old === null ? null : $this->sanitizeArray($old);
        $new = $new === null ? null : $this->sanitizeArray($new);
        $metadata = $this->sanitizeArray($metadata);

        if ($changedFields === null) {
            $changedFields = $this->computeChangedFields($old ?? [], $new ?? []);
        }

        return AuditLog::create([
            'event' => $event,
            'category' => $category,
            'actor_type' => $resolved['actor_type'],
            'actor_id' => $resolved['actor_id'],
            'actor_label' => $resolved['actor_label'] ? Str::limit($resolved['actor_label'], 255) : null,
            'client_id' => $resolved['client_id'],
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'description' => Str::limit($description, 500),
            'old_values' => $old,
            'new_values' => $new,
            'changed_fields' => array_values(array_unique($changedFields)),
            'metadata' => $metadata ?: null,
            'source' => $resolved['source'],
            'ip_address' => $ip,
            'user_agent' => $userAgent,
            'created_at' => now(),
        ]);
    }

    /**
     * Bangun array aktor untuk user (web/api).
     */
    public static function actorFromUser(User $user, string $source = 'web', ?string $clientId = null): array
    {
        return [
            'actor_type' => 'user',
            'actor_id' => (string) $user->id,
            'actor_label' => $source === 'web' ? "{$user->name} ({$user->email})" : $user->name,
            'client_id' => $clientId,
            'source' => $source,
        ];
    }

    /**
     * Bangun array aktor untuk client (sync API).
     */
    public static function actorFromClient(Client $client): array
    {
        return [
            'actor_type' => 'client',
            'actor_id' => (string) $client->id,
            'actor_label' => $client->name,
            'client_id' => $client->id,
            'source' => 'sync',
        ];
    }

    /**
     * Bangun array aktor guest (mis. login gagal).
     */
    public static function actorGuest(string $identifier, string $source = 'web'): array
    {
        return [
            'actor_type' => 'guest',
            'actor_id' => null,
            'actor_label' => $identifier,
            'client_id' => null,
            'source' => $source,
        ];
    }

    protected function resolveActor(?array $actor, ?string $source): array
    {
        $resolved = array_merge([
            'actor_type' => 'system',
            'actor_id' => null,
            'actor_label' => 'system',
            'client_id' => null,
            'source' => 'system',
        ], array_filter($this->context->get() ?? [], fn ($v) => $v !== null));

        if ($actor !== null) {
            $resolved = array_merge($resolved, array_filter($actor, fn ($v) => $v !== null));
        }

        if ($actor !== null || $this->context->get() !== null) {
            if ($source !== null) {
                $resolved['source'] = $source;
            }

            return $resolved;
        }

        // Fallback: user yang sedang login via session web.
        $guardUser = Auth::guard('web')->user();

        if ($guardUser) {
            $resolved = array_merge($resolved, self::actorFromUser($guardUser, $source ?? 'web'));
        } elseif ($source !== null) {
            $resolved['source'] = $source;
        }

        return $resolved;
    }

    public function sanitizeArray(array $data): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            if (is_string($key) && $this->isSensitiveKey($key)) {
                continue;
            }

            if (is_array($value)) {
                $value = $this->sanitizeArray($value);
            } elseif (is_string($value) && mb_strlen($value) > self::MAX_VALUE_LENGTH) {
                $value = mb_substr($value, 0, self::MAX_VALUE_LENGTH).'…';
            }

            $result[$key] = $value;
        }

        return $result;
    }

    protected function isSensitiveKey(string $key): bool
    {
        $lower = strtolower($key);

        if (in_array($lower, self::SENSITIVE_KEYS, true)) {
            return true;
        }

        // Flag non-rahasia (mis. password_changed) tetap dicatat.
        if (str_ends_with($lower, '_changed') || str_ends_with($lower, '_at') || str_ends_with($lower, '_ids')) {
            return false;
        }

        return str_ends_with($lower, '_secret')
            || str_ends_with($lower, '_password')
            || str_ends_with($lower, '_token')
            || str_starts_with($lower, 'password_');
    }

    /**
     * @return list<string>
     */
    public function computeChangedFields(array $old, array $new): array
    {
        $keys = array_unique(array_merge(array_keys($old), array_keys($new)));
        $changed = [];

        foreach ($keys as $key) {
            $before = $old[$key] ?? null;
            $after = $new[$key] ?? null;

            if ($this->valuesDiffer($before, $after)) {
                $changed[] = $key;
            }
        }

        return $changed;
    }

    protected function valuesDiffer(mixed $a, mixed $b): bool
    {
        if ($a === $b) {
            return false;
        }

        if ((is_array($a) || is_array($b))) {
            return json_encode($a) !== json_encode($b);
        }

        if ($a === null || $b === null) {
            return (string) $a !== (string) $b;
        }

        return (string) $a !== (string) $b;
    }
}
