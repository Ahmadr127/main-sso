<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sso_client_settings', function (Blueprint $table) {
            $table->foreignUuid('client_id')->primary()->constrained('oauth_clients')->cascadeOnDelete();
            $table->boolean('sync_enabled')->default(false);
            $table->boolean('can_create_users')->default(false);
            $table->boolean('can_update_users')->default(false);
            $table->boolean('can_delete_users')->default(false);
            $table->timestamp('last_seen_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sso_client_settings');
    }
};
