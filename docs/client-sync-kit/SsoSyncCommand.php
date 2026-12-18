<?php

namespace App\Console\Commands;

use App\Models\SsoSyncOutbox;
use App\Services\SsoSyncService;
use Illuminate\Console\Command;

/**
 * Salin ke app/Console/Commands/SsoSyncCommand.php di repo client.
 * Jadwalkan di routes/console.php (Laravel 11/12):
 *
 *   Schedule::command('sso:sync')->everyMinute()->withoutOverlapping()->runInBackground();
 */
class SsoSyncCommand extends Command
{
    protected $signature = 'sso:sync
                            {--limit=50 : Jumlah maksimum baris outbox yang diproses per eksekusi}
                            {--status : Tampilkan ringkasan status antrean tanpa mengirim}';

    protected $description = 'Kirim antrean perubahan user lokal (sso_sync_outbox) ke SSO secara bertahap';

    public function handle(SsoSyncService $service): int
    {
        if ($this->option('status')) {
            $this->showStatus();

            return self::SUCCESS;
        }

        if (! $service->enabled()) {
            $this->components->warn('Sinkronisasi nonaktif (SSO_SYNC_ENABLED=false atau SSO_BASE_URL kosong).');

            return self::SUCCESS;
        }

        if (! config('services.sso_sync.client_id') || ! config('services.sso_sync.client_secret')) {
            $this->components->error('Kredensial SSO belum lengkap (SSO_CLIENT_ID / SSO_CLIENT_SECRET).');

            return self::FAILURE;
        }

        $limit = max(1, (int) $this->option('limit'));
        $stats = $service->process($limit);

        if ($stats['processed'] === 0) {
            $this->components->info('Antrean SSO kosong.');

            return self::SUCCESS;
        }

        $this->components->info(sprintf(
            'SSO sync: diproses=%d, selesai=%d, dijadwalkan ulang=%d, konflik=%d, gagal=%d.',
            $stats['processed'],
            $stats['done'],
            $stats['retried'],
            $stats['conflict'],
            $stats['failed'],
        ));

        if ($stats['conflict'] > 0) {
            $this->components->warn('Ada konflik: selesaikan di dashboard SSO (SSO → Sinkronisasi → Konflik), lalu jalankan sso:sync lagi.');
        }

        return self::SUCCESS;
    }

    protected function showStatus(): void
    {
        $counts = SsoSyncOutbox::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        if ($counts === []) {
            $this->components->info('Tabel sso_sync_outbox kosong.');

            return;
        }

        $this->table(['Status', 'Jumlah'], collect($counts)->map(fn ($total, $status) => [$status, $total])->values()->all());

        $rows = SsoSyncOutbox::query()
            ->whereIn('status', [SsoSyncOutbox::STATUS_CONFLICT, SsoSyncOutbox::STATUS_FAILED])
            ->orderByDesc('id')
            ->limit(20)
            ->get(['id', 'user_id', 'operation', 'status', 'attempts', 'last_error']);

        if ($rows->isNotEmpty()) {
            $this->table(
                ['ID', 'User', 'Operasi', 'Status', 'Percobaan', 'Kesalahan terakhir'],
                $rows->map(fn ($r) => [$r->id, $r->user_id, $r->operation, $r->status, $r->attempts, $r->last_error])->all(),
            );
        }
    }
}
