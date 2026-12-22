<?php

namespace App\Http\Controllers;

use App\Models\SsoClientSetting;
use App\Models\SyncConflict;
use App\Services\Sync\SsoClientSettingService;
use App\Services\Sync\UserSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Laravel\Passport\Client;

class SsoSyncController extends Controller
{
    public function __construct(
        protected SsoClientSettingService $settings,
        protected UserSyncService $sync,
    ) {
    }

    public function clients()
    {
        $columns = Client::getModel()->getConnection()
            ->getSchemaBuilder()->getColumnListing('oauth_clients');
        $ownerColumn = in_array('owner_id', $columns) ? 'owner_id' : 'user_id';

        $clients = Client::whereNull($ownerColumn)
            ->orderByDesc('created_at')
            ->get();

        $settings = SsoClientSetting::whereIn('client_id', $clients->pluck('id'))->get()->keyBy('client_id');

        $openConflicts = SyncConflict::where('status', SyncConflict::STATUS_OPEN)
            ->selectRaw('client_id, COUNT(*) as total')
            ->groupBy('client_id')
            ->pluck('total', 'client_id');

        return view('sso.sync.clients.index', compact('clients', 'settings', 'openConflicts'));
    }

    public function updateClient(Request $request, string $client)
    {
        $clientModel = Client::findOrFail($client);

        $data = $request->validate([
            'sync_enabled' => ['sometimes', 'boolean'],
            'can_create_users' => ['sometimes', 'boolean'],
            'can_update_users' => ['sometimes', 'boolean'],
            'can_delete_users' => ['sometimes', 'boolean'],
            'can_reset_passwords' => ['sometimes', 'boolean'],
        ]);

        try {
            $this->settings->update($clientModel, $data, $request->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        return redirect()->route('sso.sync.clients.index')
            ->with('success', "Pengaturan sinkronisasi client \"{$clientModel->name}\" berhasil disimpan.");
    }

    public function conflicts(Request $request)
    {
        $query = SyncConflict::with(['client', 'user', 'resolver']);

        $status = $request->filled('status') ? (string) $request->status : SyncConflict::STATUS_OPEN;
        if ($status !== 'all') {
            $query->where('status', $status);
        }

        if ($request->filled('client_id')) {
            $query->where('client_id', $request->client_id);
        }

        $perPage = (int) $request->query('per_page', 20);
        $perPage = in_array($perPage, [10, 20, 25, 50, 100], true) ? $perPage : 20;

        $conflicts = $query->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        $clients = Client::orderBy('name')->get();
        $openQuery = SyncConflict::where('status', SyncConflict::STATUS_OPEN);
        if ($request->filled('client_id')) {
            $openQuery->where('client_id', $request->client_id);
        }
        $openCount = $openQuery->count();
        $selectedStatus = $status;

        return view('sso.sync.conflicts.index', compact('conflicts', 'clients', 'openCount', 'selectedStatus', 'perPage'));
    }

    public function showConflict(SyncConflict $conflict)
    {
        $conflict->load(['client', 'user' => fn ($q) => $q->withTrashed()->with(['role', 'organizationUnit']), 'resolver']);

        $rows = $this->sync->conflictRows($conflict);

        return view('sso.sync.conflicts.show', compact('conflict', 'rows'));
    }

    public function resolveConflict(Request $request, SyncConflict $conflict)
    {
        $data = $request->validate([
            'resolution' => ['required', 'in:use_server,use_client'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->sync->resolveConflict(
                $conflict,
                $data['resolution'],
                $request->user(),
                $data['note'] ?? null,
            );
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        $label = $data['resolution'] === 'use_server' ? 'Gunakan Data SSO' : 'Gunakan Data Client';

        return redirect()->route('sso.sync.conflicts.show', $conflict)
            ->with('success', "Konflik #{$conflict->id} diselesaikan ({$label}).");
    }

    public function batchResolveConflicts(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'min:1'],
            'resolution' => ['required', 'in:use_server,use_client'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $ids = array_values(array_unique(array_map('intval', $data['ids'])));
        $resolution = $data['resolution'];
        $note = $data['note'] ?? null;

        $conflicts = SyncConflict::whereIn('id', $ids)->get()->keyBy('id');

        $resolved = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($ids as $id) {
            $conflict = $conflicts->get($id);

            // Hanya konflik terbuka yang boleh diselesaikan massal.
            if (! $conflict || ! $conflict->isOpen()) {
                $skipped++;
                continue;
            }

            try {
                $this->sync->resolveConflict($conflict, $resolution, $request->user(), $note);
                $resolved++;
            } catch (ValidationException $e) {
                $failed++;
                Log::warning('Batch resolve konflik divalidasi gagal', [
                    'conflict_id' => $id,
                    'errors' => $e->errors(),
                ]);
            } catch (\Throwable $e) {
                $failed++;
                Log::error('Batch resolve konflik gagal', [
                    'conflict_id' => $id,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        $label = $resolution === 'use_server' ? 'Gunakan Data SSO' : 'Gunakan Data Client';
        $message = "{$resolved} konflik diselesaikan ({$label}).";
        if ($skipped > 0) {
            $message .= " {$skipped} dilewati (sudah selesai / tidak ditemukan).";
        }
        if ($failed > 0) {
            $message .= " {$failed} gagal — periksa log aplikasi.";
        }

        return redirect()->route('sso.sync.conflicts.index', [
            'status' => $request->input('status', SyncConflict::STATUS_OPEN),
            'client_id' => $request->input('client_id'),
            'per_page' => $request->input('per_page', 20),
        ])->with('success', $message);
    }

    /**
     * Selesaikan SEMUA konflik terbuka (opsional: per client) dengan satu pilihan.
     * Menghindari admin harus mencentang manual lintas halaman.
     */
    public function resolveAllConflicts(Request $request)
    {
        $data = $request->validate([
            'resolution' => ['required', 'in:use_server,use_client'],
            'note' => ['nullable', 'string', 'max:500'],
            'client_id' => ['nullable', 'string', 'max:36'],
        ]);

        $resolution = $data['resolution'];
        $note = $data['note'] ?? null;

        $query = SyncConflict::where('status', SyncConflict::STATUS_OPEN);
        if (! empty($data['client_id'])) {
            $query->where('client_id', $data['client_id']);
        }

        $resolved = 0;
        $failed = 0;

        // Proses per baris agar tiap resolusi tetap tervalidasi (identitas unik, dsb).
        foreach ($query->orderBy('id')->pluck('id') as $id) {
            $conflict = SyncConflict::find($id);

            if (! $conflict || ! $conflict->isOpen()) {
                continue;
            }

            try {
                $this->sync->resolveConflict($conflict, $resolution, $request->user(), $note);
                $resolved++;
            } catch (ValidationException $e) {
                $failed++;
                Log::warning('Resolve-all konflik divalidasi gagal', [
                    'conflict_id' => $id,
                    'errors' => $e->errors(),
                ]);
            } catch (\Throwable $e) {
                $failed++;
                Log::error('Resolve-all konflik gagal', [
                    'conflict_id' => $id,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        $label = $resolution === 'use_server' ? 'Gunakan Data SSO' : 'Gunakan Data Client';
        $message = "{$resolved} konflik diselesaikan ({$label}).";
        if ($failed > 0) {
            $message .= " {$failed} gagal — periksa log aplikasi.";
        }

        return redirect()->route('sso.sync.conflicts.index', [
            'status' => $request->input('status', SyncConflict::STATUS_OPEN),
            'client_id' => $request->input('client_id'),
        ])->with('success', $message);
    }
}
