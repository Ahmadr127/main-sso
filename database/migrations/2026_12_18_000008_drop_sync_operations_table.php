<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('sync_operations');
    }

    public function down(): void
    {
        // Tabel idempotency API push lama sengaja tidak dipulihkan.
    }
};
