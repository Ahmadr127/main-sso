<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

/**
 * Ubah password atas permintaan client (Cara 1: client -> SSO -> client lain).
 *
 * Client tidak pernah meng-hash/menulis password sendiri. Client memanggil endpoint
 * ini dengan token client_credentials (sync) + sso_id + password lama sebagai bukti
 * identitas. SSO memverifikasi, menyimpan hash baru (bcrypt), lalu UserObserver
 * menaikkan sync_version sehingga client lain menarik hash baru lewat sso:sync.
 */
class PasswordController extends Controller
{
    public function __construct(protected AuditLogger $audit)
    {
    }

    public function update(Request $request): JsonResponse
    {
        $settings = $request->attributes->get('sync_settings');
        $client = $request->attributes->get('sync_client');

        if (! $settings || ! $settings->can_update_users) {
            return response()->json([
                'code' => 'sync_forbidden',
                'message' => 'Client tidak memiliki izin untuk mengubah password.',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'sso_id' => ['required', 'integer', 'min:1'],
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'code' => 'validation_failed',
                'message' => 'Data yang dikirim tidak valid.',
                'errors' => $validator->errors()->toArray(),
            ], 422);
        }

        $user = User::find((int) $request->input('sso_id'));

        if (! $user) {
            return response()->json([
                'code' => 'user_not_found',
                'message' => 'User SSO tidak ditemukan atau sudah dihapus.',
            ], 404);
        }

        if (! Hash::check((string) $request->input('current_password'), (string) $user->password)) {
            $this->audit->log(
                event: 'user.password_change_failed',
                category: 'user',
                description: "Ubah password gagal (password lama salah) untuk {$user->name}",
                subject: $user,
                metadata: ['client_id' => $client?->id, 'reason' => 'invalid_current_password'],
                actor: $client ? AuditLogger::actorFromClient($client) : null,
                source: 'sync',
            );

            return response()->json([
                'code' => 'invalid_current_password',
                'message' => 'Password saat ini tidak sesuai.',
                'errors' => ['current_password' => ['Password saat ini tidak sesuai.']],
            ], 422);
        }

        $user->forceFill(['password' => (string) $request->input('password')])->save();
        $user->refresh();

        $this->audit->log(
            event: 'user.password_changed',
            category: 'user',
            description: "Password {$user->name} diubah dari client {$client?->name}",
            subject: $user,
            metadata: [
                'client_id' => $client?->id,
                'sync_version' => (int) $user->sync_version,
            ],
            actor: $client ? AuditLogger::actorFromClient($client) : null,
            source: 'sync',
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Password berhasil diubah di SSO.',
            'data' => [
                'sso_id' => $user->id,
                'sync_version' => (int) $user->sync_version,
                // Hash baru dikembalikan agar client langsung memakai kredensial
                // yang sama tanpa menunggu siklus sso:sync (kontrak snapshot SSO).
                'password' => $user->password,
            ],
        ]);
    }

    /**
     * Reset password user oleh admin client (tanpa password lama).
     *
     * Hanya untuk client yang diberi flag khusus `can_reset_passwords` (terpisah
     * dari `can_update_users`), mis. saat admin client membuat akun baru agar user
     * bisa langsung login dengan password yang ditetapkan admin. Tetap SSO yang
     * menyimpan hash; client tidak pernah menulis password sendiri (K2).
     */
    public function reset(Request $request): JsonResponse
    {
        $settings = $request->attributes->get('sync_settings');
        $client = $request->attributes->get('sync_client');

        if (! $settings || ! $settings->can_reset_passwords) {
            return response()->json([
                'code' => 'sync_forbidden',
                'message' => 'Client tidak memiliki izin untuk mereset password user.',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'sso_id' => ['required', 'integer', 'min:1'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'code' => 'validation_failed',
                'message' => 'Data yang dikirim tidak valid.',
                'errors' => $validator->errors()->toArray(),
            ], 422);
        }

        $user = User::find((int) $request->input('sso_id'));

        if (! $user) {
            return response()->json([
                'code' => 'user_not_found',
                'message' => 'User SSO tidak ditemukan atau sudah dihapus.',
            ], 404);
        }

        $user->forceFill(['password' => (string) $request->input('password')])->save();
        $user->refresh();

        $this->audit->log(
            event: 'user.password_reset',
            category: 'user',
            description: "Password {$user->name} direset oleh client {$client?->name}",
            subject: $user,
            metadata: [
                'client_id' => $client?->id,
                'sync_version' => (int) $user->sync_version,
            ],
            actor: $client ? AuditLogger::actorFromClient($client) : null,
            source: 'sync',
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Password berhasil direset di SSO.',
            'data' => [
                'sso_id' => $user->id,
                'sync_version' => (int) $user->sync_version,
                'password' => $user->password,
            ],
        ]);
    }
}
