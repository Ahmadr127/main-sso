<?php

namespace App\Console\Commands;

use App\Services\SigningKeys\SigningKeyService;
use Illuminate\Console\Command;

class SyncSigningKeysCommand extends Command
{
    protected $signature = 'sso:keys:sync {--source=cli : Sumber pencatatan key yang diadopsi}';

    protected $description = 'Sinkronkan file OAuth2 signing key di disk dengan metadata signing_keys (adopsi key hasil passport:keys)';

    public function handle(SigningKeyService $keys): int
    {
        if (! $keys->isAvailable()) {
            $this->components->warn('File signing key tidak ditemukan di '.$keys->store()->directory().'. Jalankan passport:keys atau generate dari dashboard.');

            return self::SUCCESS;
        }

        try {
            $key = $keys->syncFromFiles((string) ($this->option('source') ?: 'cli'), null);
        } catch (\Throwable $e) {
            $this->components->error('Gagal sinkronisasi signing key: '.$e->getMessage());

            return self::FAILURE;
        }

        if (! $key) {
            $this->components->error('Tidak ada signing key aktif.');

            return self::FAILURE;
        }

        $this->components->info("Signing key aktif: {$key->kid}");
        $this->line("  Status      : {$key->status}");
        $this->line("  Algoritma   : {$key->algorithm} ({$key->key_length} bit)");
        $this->line("  Fingerprint : {$key->public_key_fingerprint}");
        $this->line("  Sumber      : {$key->source}");

        return self::SUCCESS;
    }
}
