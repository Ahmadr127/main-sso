<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function __construct(protected AuditLogger $audit)
    {
    }

    public function showLogin()
    {
        return view('auth.login');
    }

    public function showRegister()
    {
        return view('auth.register');
    }

    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'login' => 'required|string',
            'password' => 'required',
        ], [
            'login.required' => 'The email atau username field is required.',
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        $throttleKey = 'web-login:'.Str::lower((string) $request->login).'|'.$request->ip();
        $maxAttempts = 5;

        if (RateLimiter::tooManyAttempts($throttleKey, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            $this->audit->log(
                event: 'auth.login.failed',
                category: 'auth',
                description: "Login web diblokir sementara (rate limit) untuk {$request->login}",
                metadata: ['identifier' => $request->login, 'reason' => 'rate_limited', 'retry_after' => $seconds],
                actor: AuditLogger::actorGuest((string) $request->login, 'web'),
                source: 'web',
            );

            return back()->withErrors([
                'login' => "Terlalu banyak percobaan login. Silakan coba lagi dalam {$seconds} detik.",
            ])->withInput();
        }

        $loginType = filter_var($request->login, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        // Manual authentication using username or email
        $user = User::where($loginType, $request->login)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            RateLimiter::hit($throttleKey, 60);

            $this->audit->log(
                event: 'auth.login.failed',
                category: 'auth',
                description: "Login web gagal untuk {$request->login}",
                metadata: ['identifier' => $request->login, 'reason' => 'invalid_credentials'],
                actor: AuditLogger::actorGuest((string) $request->login, 'web'),
                source: 'web',
            );

            return back()->withErrors([
                'login' => 'Email/Username atau password salah.',
            ])->withInput();
        }

        RateLimiter::clear($throttleKey);

        // Manual login
        Auth::login($user);
        $request->session()->regenerate();

        $this->audit->log(
            event: 'auth.login.succeeded',
            category: 'auth',
            description: "User {$user->name} login via web",
            subject: $user,
            metadata: ['identifier' => $request->login, 'method' => 'web'],
            actor: AuditLogger::actorFromUser($user, 'web'),
            source: 'web',
        );

        return redirect()->intended('/dashboard');
    }

    public function register(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'username' => 'required|string|max:255|unique:users,username',
            'email' => 'required|string|email|max:255|unique:users,email',
            'password' => 'required|string|min:6|confirmed',
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        // role_id dari request selalu diabaikan: user baru wajib mendapat role default non-privileged.
        $defaultRole = Role::where('name', 'user')->first();

        $nik = $request->filled('nik') ? trim((string) $request->nik) : null;

        if ($nik !== null && User::withTrashed()->where('nik', $nik)->exists()) {
            return redirect()->back()->withErrors(['nik' => 'NIK sudah terdaftar.'])->withInput();
        }

        $user = User::create([
            'name' => $request->name,
            'nik' => $nik,
            'username' => $request->username,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role_id' => $defaultRole?->id,
        ]);

        Auth::login($user);

        $this->audit->log(
            event: 'auth.register',
            category: 'auth',
            description: "User {$user->name} mendaftar",
            subject: $user,
            metadata: ['role' => $defaultRole?->name],
            actor: AuditLogger::actorFromUser($user, 'web'),
            source: 'web',
        );

        return redirect('/dashboard');
    }

    public function logout(Request $request)
    {
        $user = Auth::user();

        if ($user) {
            $this->audit->log(
                event: 'auth.logout',
                category: 'auth',
                description: "User {$user->name} logout",
                subject: $user,
                actor: AuditLogger::actorFromUser($user, 'web'),
                source: 'web',
            );
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}
