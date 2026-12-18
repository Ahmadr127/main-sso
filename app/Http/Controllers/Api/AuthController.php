<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function __construct(protected AuditLogger $audit)
    {
    }

    /**
     * Handle API login for clients (like Mobile Apps).
     */
    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'login' => 'required|string',
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation error',
                'errors' => $validator->errors(),
            ], 422);
        }

        $throttleKey = 'api-login:'.Str::lower((string) $request->login).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            $this->audit->log(
                event: 'auth.api.login.failed',
                category: 'auth',
                description: "Login API diblokir sementara (rate limit) untuk {$request->login}",
                metadata: ['identifier' => $request->login, 'reason' => 'rate_limited', 'retry_after' => $seconds],
                actor: AuditLogger::actorGuest((string) $request->login, 'api'),
                source: 'api',
            );

            return response()->json([
                'status' => 'error',
                'code' => 'rate_limited',
                'message' => 'Terlalu banyak percobaan login. Coba lagi nanti.',
                'retry_after' => $seconds,
            ], 429)->header('Retry-After', (string) $seconds);
        }

        $login_type = filter_var($request->login, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        $credentials = [
            $login_type => $request->login,
            'password' => $request->password,
        ];

        if (Auth::attempt($credentials)) {
            RateLimiter::clear($throttleKey);

            $user = Auth::user();

            // Create a Passport token.
            $tokenResult = $user->createToken('Mobile App Access Token');
            $token = $tokenResult->accessToken;

            $this->audit->log(
                event: 'auth.api.login.succeeded',
                category: 'auth',
                description: "User {$user->name} login via API",
                subject: $user,
                metadata: [
                    'identifier' => $request->login,
                    'method' => 'api',
                    'token_id' => $tokenResult->token?->id,
                ],
                actor: AuditLogger::actorFromUser($user, 'api', $tokenResult->token?->client_id),
                source: 'api',
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Login successful',
                'data' => [
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'username' => $user->username,
                        'email' => $user->email,
                    ],
                    'access_token' => $token,
                    'token_type' => 'Bearer',
                ],
            ], 200);
        }

        RateLimiter::hit($throttleKey, 60);

        $this->audit->log(
            event: 'auth.api.login.failed',
            category: 'auth',
            description: "Login API gagal untuk {$request->login}",
            metadata: ['identifier' => $request->login, 'reason' => 'invalid_credentials'],
            actor: AuditLogger::actorGuest((string) $request->login, 'api'),
            source: 'api',
        );

        return response()->json([
            'status' => 'error',
            'message' => 'Unauthorized. Invalid credentials.',
        ], 401);
    }
}
