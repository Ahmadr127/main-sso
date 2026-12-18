<?php

namespace App\Http\Controllers;

use App\Models\SigningKey;
use App\Services\SigningKeys\KeyStore;
use App\Services\SigningKeys\SigningKeyService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

class SsoKeysController extends Controller
{
    public function __construct(
        protected SigningKeyService $keys,
        protected KeyStore $store,
    ) {
    }

    public function index()
    {
        // Adopsi key hasil CLI (passport:keys) bila belum tercatat di metadata.
        $this->keys->syncFromFiles('cli', auth()->user());

        $keys = SigningKey::with(['creator', 'revoker'])
            ->orderByDesc('id')
            ->paginate(15);

        $activeKey = $this->keys->activeKey();
        $available = $this->store->exists();
        $impact = app(\App\Services\Auth\TokenRevoker::class)->impactCounts();
        $keyPath = $this->store->directory();
        $keyBits = (int) config('sso.key_bits', 4096);

        return view('sso.keys.index', compact(
            'keys',
            'activeKey',
            'available',
            'impact',
            'keyPath',
            'keyBits'
        ));
    }

    public function generate(Request $request)
    {
        // Tanpa konfirmasi password: aksi dilindungi permission manage_keys + sesi login.
        try {
            $key = $this->keys->generate((int) config('sso.key_bits', 4096), $request->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        } catch (Throwable $e) {
            return back()->with('error', 'Gagal membuat signing key: '.$e->getMessage());
        }

        return redirect()->route('sso.keys.index')
            ->with('success', "Signing key berhasil dibuat (kid {$key->kid}).");
    }

    public function rotate(Request $request)
    {
        $request->validate([
            'confirm' => ['accepted'],
            'reason' => ['nullable', 'string', 'max:255'],
        ], [
            'confirm.accepted' => 'Centang konfirmasi bahwa Anda memahami dampak rotasi key.',
        ]);

        try {
            $key = $this->keys->rotate($request->user(), $request->input('reason'));
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        } catch (Throwable $e) {
            return back()->with('error', 'Gagal merotasi signing key: '.$e->getMessage());
        }

        return redirect()->route('sso.keys.index')
            ->with('success', "Signing key berhasil dirotasi. Key aktif baru: {$key->kid}.");
    }

    public function revoke(Request $request, SigningKey $signingKey)
    {
        $signingKey->refresh();

        $rules = [
            'reason' => ['required', 'string', 'max:255'],
        ];

        if ($signingKey->isActive()) {
            $rules['confirm_text'] = ['required', 'string', 'in:CABUT'];
        }

        $request->validate($rules, [
            'confirm_text.in' => 'Ketik CABUT untuk mengonfirmasi pencabutan key aktif.',
            'reason.required' => 'Alasan pencabutan wajib diisi.',
        ]);

        try {
            $this->keys->revoke($signingKey, $request->user(), (string) $request->input('reason'));
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        } catch (Throwable $e) {
            return back()->with('error', 'Gagal mencabut signing key: '.$e->getMessage());
        }

        return redirect()->route('sso.keys.index')
            ->with('success', "Signing key {$signingKey->kid} berhasil dicabut.");
    }

    public function publicKey(Request $request, SigningKey $signingKey)
    {
        $pem = $signingKey->public_key;
        $headers = [
            'Content-Type' => 'application/x-pem-file; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($request->boolean('download')) {
            $headers['Content-Disposition'] = 'attachment; filename="oauth-public-'.$signingKey->kid.'.pem"';

            return response($pem, 200, $headers);
        }

        return response($pem, 200, $headers);
    }
}
