<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class UserController extends Controller
{
    /**
     * GET /api/user
     *
     * Returns the authenticated user's profile for mobile & SSO clients.
     * Protected by `auth:api` (Laravel Passport Bearer token).
     */
    public function show(Request $request)
    {
        $user = $request->user()->load(['role', 'organizationUnit.type']);

        return response()->json([
            'status' => 'success',
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'nik' => $user->nik,
                'username' => $user->username,
                'email' => $user->email,
                'password' => $user->password,
                'role' => $user->role?->only(['id', 'name', 'display_name']),
                'organization_unit' => $user->organizationUnit
                    ? [
                        'id' => $user->organizationUnit->id,
                        'name' => $user->organizationUnit->name,
                        'type' => $user->organizationUnit->type?->name ?? null,
                    ]
                    : null,
                // Field aditif untuk sinkronisasi (field lama tidak berubah)
                'sync_version' => (int) $user->sync_version,
                'updated_at' => $user->updated_at?->toIso8601String(),
            ],
        ]);
    }
}
