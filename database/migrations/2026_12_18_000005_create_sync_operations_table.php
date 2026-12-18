<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_operations', function (Blueprint $table) {
            $table->id();
            $table->string('client_id', 36)->index();
            $table->string('idempotency_key', 64);
            $table->string('operation', 20);
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('request_hash', 64);
            $table->string('status', 20);
            $table->unsignedSmallInteger('http_status');
            $table->json('response_body')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->unique(['client_id', 'idempotency_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_operations');
    }
};
