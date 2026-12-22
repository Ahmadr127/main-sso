<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('sso_client_settings', 'can_reset_passwords')) {
            return;
        }

        Schema::table('sso_client_settings', function (Blueprint $table) {
            $table->boolean('can_reset_passwords')->default(false)->after('can_delete_users');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('sso_client_settings', 'can_reset_passwords')) {
            return;
        }

        Schema::table('sso_client_settings', function (Blueprint $table) {
            $table->dropColumn('can_reset_passwords');
        });
    }
};
