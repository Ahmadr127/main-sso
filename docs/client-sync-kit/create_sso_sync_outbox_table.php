<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Salin ke database/migrations/ di repo client (urutan setelah migration kolom sso_*).
 * Membuat tabel antrean outbox sinkronisasi user.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sso_sync_outbox', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('operation', 16); // create | update | delete
            $table->unsignedBigInteger('sso_id')->nullable();
            $table->json('payload')->nullable();
            $table->unsignedBigInteger('base_version')->nullable();
            $table->string('idempotency_key', 64)->unique();
            $table->string('status', 16)->default('pending')->index(); // pending | processing | conflict | failed | done
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->json('last_response')->nullable();
            $table->timestamp('available_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'available_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sso_sync_outbox');
    }
};
