<?php

namespace App\Http\Controllers;

use App\Services\Audit\AuditLogger;
use Illuminate\Http\Request;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;

class SsoClientController extends Controller
{
    protected ClientRepository $clients;

    public function __construct(ClientRepository $clients, protected AuditLogger $audit)
    {
        $this->clients = $clients;
    }

    /**
     * Tampilkan semua SSO clients yang terdaftar.
     * Passport 13: kolom 'user_id' diganti menjadi 'owner_id'.
     */
    public function index()
    {
        $columns = Client::getModel()->getConnection()
            ->getSchemaBuilder()->getColumnListing('oauth_clients');

        // Kompatibel dengan Passport lama (user_id) dan baru (owner_id)
        $ownerColumn = in_array('owner_id', $columns) ? 'owner_id' : 'user_id';

        $clients = Client::whereNull($ownerColumn)
            ->where('revoked', false)
            ->orderByDesc('created_at')
            ->get();

        return view('sso.clients.index', compact('clients'));
    }

    /**
     * Form untuk membuat SSO client baru.
     */
    public function create()
    {
        return view('sso.clients.create');
    }

    /**
     * Simpan SSO client baru ke database.
     * Passport 13: gunakan createAuthorizationCodeGrantClient() bukan create() yang protected.
     */
    public function store(Request $request)
    {
        $request->validate([
            'name'         => 'required|string|max:255',
            'base_url'     => ['required_without:redirect', 'nullable', 'url'],
            'redirect'     => ['sometimes', 'nullable', 'url'],
            'confidential' => 'sometimes|boolean',
        ]);

        // Form dashboard hanya meminta base URL; callback ditambahkan otomatis.
        // Field redirect lama tetap diterima bila dikirim langsung.
        $redirectUri = $request->filled('redirect')
            ? trim((string) $request->redirect)
            : $this->redirectUriFromBaseUrl((string) $request->base_url);

        // createAuthorizationCodeGrantClient adalah public method di Passport 13
        $client = $this->clients->createAuthorizationCodeGrantClient(
            name: $request->name,
            redirectUris: [$redirectUri],
            confidential: $request->boolean('confidential', true),
        );

        $secret = $client->plainSecret ?? '(tidak tersedia — hash sudah disimpan)';

        // Jangan pernah mencatat secret ke audit log.
        $new = $this->snapshot($client);

        $this->audit->log(
            event: 'sso_client.created',
            category: 'sso_client',
            description: "SSO client {$client->name} dibuat",
            subject: $client,
            old: [],
            new: $new,
            changedFields: array_keys($new),
            metadata: ['client_id' => $client->id],
            source: 'web',
        );

        return redirect()->route('sso.clients.index')
            ->with('success', "Client \"{$client->name}\" berhasil dibuat. Client ID: {$client->id} | Secret: {$secret}");
    }

    /**
     * Hapus SSO client (revoke semua token terkait).
     */
    public function destroy(string $clientId)
    {
        $client = Client::findOrFail($clientId);
        $old = $this->snapshot($client) + [
            'revoked' => (bool) $client->revoked,
        ];

        // Revoke semua token terkait, lalu hapus client
        $client->tokens()->each(function ($token) {
            $token->refreshToken?->forceFill(['revoked' => true])->save();
            $token->forceFill(['revoked' => true])->save();
        });

        $client->delete();

        $this->audit->log(
            event: 'sso_client.deleted',
            category: 'sso_client',
            description: "SSO client {$client->name} dihapus",
            subject: $client,
            old: $old,
            new: [],
            changedFields: array_keys($old),
            metadata: ['client_id' => $client->id],
            source: 'web',
        );

        return redirect()->route('sso.clients.index')
            ->with('success', "Client \"{$client->name}\" berhasil dihapus.");
    }

    /**
     * Bentuk redirect URI dari base URL aplikasi client:
     * hanya scheme + host (+ port) yang dipakai, path callback ditambahkan otomatis.
     */
    protected function redirectUriFromBaseUrl(string $baseUrl): string
    {
        $parts = parse_url(trim($baseUrl));

        $scheme = $parts['scheme'] ?? 'https';
        $host = $parts['host'] ?? '';
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        return "{$scheme}://{$host}{$port}/auth/sso-callback";
    }

    protected function snapshot(Client $client): array
    {
        return [
            'name' => $client->name,
            'redirect_uris' => $client->redirect_uris ?? [],
            'grant_types' => $client->grant_types ?? [],
            'confidential' => $client->confidential(),
        ];
    }
}
