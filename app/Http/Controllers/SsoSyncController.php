<?php

namespace App\Http\Controllers;

use App\Models\SsoClientSetting;
use App\Models\SyncConflict;
use App\Models\SyncOperation;
use App\Models\User;
use App\Services\Sync\SsoClientSettingService;
use App\Services\Sync\UserSyncService;
use Illuminate\Http\Request;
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

        $conflicts = $query->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $clients = Client::orderBy('name')->get();
        $openCount = SyncConflict::where('status', SyncConflict::STATUS_OPEN)->count();
        $selectedStatus = $status;

        return view('sso.sync.conflicts.index', compact('conflicts', 'clients', 'openCount', 'selectedStatus'));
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

    public function operations(Request $request)
    {
        $query = SyncOperation::query();

        if ($request->filled('client_id')) {
            $query->where('client_id', $request->client_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('operation')) {
            $query->where('operation', $request->operation);
        }

        $operations = $query->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $clients = Client::orderBy('name')->get();
        $userIdMap = User::withTrashed()
            ->whereIn('id', $operations->pluck('user_id')->filter()->unique()->values())
            ->get()
            ->keyBy('id');

        return view('sso.sync.operations.index', compact('operations', 'clients', 'userIdMap'));
    }
}
