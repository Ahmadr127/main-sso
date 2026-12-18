<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('sync_version')->default(1)->after('organization_unit_id');
            $table->timestamp('deleted_at')->nullable()->index()->after('sync_version');

            $table->unique('nik');
            $table->index(['updated_at', 'id'], 'users_updated_at_id_idx');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['nik']);
            $table->dropIndex('users_updated_at_id_idx');
            $table->dropIndex(['deleted_at']);
            $table->dropColumn(['sync_version', 'deleted_at']);
        });
    }
};
