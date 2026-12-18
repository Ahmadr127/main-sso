<?php

namespace App\Http\Controllers;

use App\Models\SigningKey;
use App\Models\SsoClientSetting;
use App\Models\SyncConflict;
use App\Services\SigningKeys\KeyStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Passport\Client;

class DashboardController extends Controller
{
    public function index(KeyStore $store)
    {
        $user = Auth::user();

        // Deteksi nama kolom (Passport 13 = owner_id, lama = user_id)
        $columns = Client::getModel()->getConnection()
            ->getSchemaBuilder()->getColumnListing('oauth_clients');
        $ownerCol = in_array('owner_id', $columns) ? 'owner_id' : 'user_id';

        // Ambil semua first-party clients yang aktif untuk tombol SSO di dashboard
        $ssoClients = Client::whereNull($ownerCol)
            ->where('revoked', false)
            ->orderBy('name')
            ->get();

        $hasSigningKey = $store->exists();
        $activeKey = $hasSigningKey
            ? SigningKey::where('status', SigningKey::STATUS_ACTIVE)->latest('id')->first()
            : null;
        $openConflicts = $user->hasPermission('manage_sync')
            ? SyncConflict::where('status', SyncConflict::STATUS_OPEN)->count()
            : 0;
        $syncEnabledClients = $user->hasPermission('manage_sync')
            ? SsoClientSetting::where('sync_enabled', true)->count()
            : 0;

        return view('dashboard', compact(
            'user',
            'ssoClients',
            'hasSigningKey',
            'activeKey',
            'openConflicts',
            'syncEnabledClients'
        ));
    }
}
