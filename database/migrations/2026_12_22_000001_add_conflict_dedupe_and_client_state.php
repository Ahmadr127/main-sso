<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1) Bersihkan konflik terbuka yang duplikat (satu user bisa punya banyak
        //    baris konflik identik karena client mengulang push yang sama).
        //    Simpan baris paling awal, tutup sisanya sebagai 'ignored'.
        $duplicates = DB::table('sync_conflicts')
            ->select('client_id', 'user_id', 'operation', DB::raw('MIN(id) as keep_id'), DB::raw('COUNT(*) as total'))
            ->where('status', 'open')
            ->whereNotNull('user_id')
            ->groupBy('client_id', 'user_id', 'operation')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicates as $dup) {
            DB::table('sync_conflicts')
                ->where('client_id', $dup->client_id)
                ->where('user_id', $dup->user_id)
                ->where('operation', $dup->operation)
                ->where('status', 'open')
                ->where('id', '<>', $dup->keep_id)
                ->update([
                    'status' => 'ignored',
                    'resolution_note' => 'Ditutup otomatis: duplikat dari konflik #'.$dup->keep_id,
                    'resolved_at' => now(),
                    'updated_at' => now(),
                ]);
        }

        // 2) Cegah duplikasi baru: maksimal satu konflik terbuka per
        //    (client, user, operasi). Partial unique index hanya didukung
        //    PostgreSQL & SQLite; MariaDB/MySQL mengandalkan dedupe di
        //    UserSyncService::createConflict().
        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement(
                "CREATE UNIQUE INDEX IF NOT EXISTS sync_conflicts_open_unique
                 ON sync_conflicts (client_id, user_id, operation)
                 WHERE status = 'open' AND user_id IS NOT NULL"
            );
        }

        // 3) State per-client: nilai field tersinkron yang terakhir diberikan ke
        //    client. Dipakai sebagai "base" untuk three-way merge sehingga versi
        //    yang berbeda tidak otomatis dianggap konflik.
        if (! Schema::hasTable('sync_user_states')) {
            Schema::create('sync_user_states', function (Blueprint $table) {
                $table->id();
                $table->string('client_id', 36);
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->unsignedBigInteger('sync_version')->default(0);
                $table->json('values')->nullable();
                $table->timestamp('synced_at')->nullable();
                $table->timestamps();

                $table->unique(['client_id', 'user_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_user_states');

        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement('DROP INDEX IF EXISTS sync_conflicts_open_unique');
        }
    }
};
