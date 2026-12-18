<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signing_keys', function (Blueprint $table) {
            $table->id();
            $table->string('kid', 64)->unique();
            $table->string('type', 30)->default('oauth_rsa');
            $table->string('status', 20)->index();
            $table->string('algorithm', 10)->default('RS256');
            $table->unsignedSmallInteger('key_length');
            $table->text('public_key');
            $table->string('public_key_fingerprint', 64)->index();
            $table->string('source', 20)->default('dashboard');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('retired_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('revoke_reason', 255)->nullable();
            $table->timestamps();
        });

        // Hanya boleh ada satu key aktif (partial unique index didukung PostgreSQL & SQLite)
        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement("CREATE UNIQUE INDEX signing_keys_single_active_idx ON signing_keys (status) WHERE status = 'active'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('signing_keys');
    }
};
