<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('event', 100)->index();
            $table->string('category', 50)->index();
            $table->string('actor_type', 20)->default('system');
            $table->string('actor_id', 64)->nullable();
            $table->string('actor_label', 255)->nullable();
            $table->string('client_id', 36)->nullable()->index();
            $table->string('subject_type', 50)->nullable();
            $table->string('subject_id', 64)->nullable();
            $table->string('description', 500);
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->json('changed_fields')->nullable();
            $table->json('metadata')->nullable();
            $table->string('source', 20)->default('web')->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['subject_type', 'subject_id', 'created_at'], 'audit_subject_idx');
            $table->index(['category', 'created_at'], 'audit_category_idx');
            $table->index(['event', 'created_at'], 'audit_event_idx');
            $table->index(['actor_type', 'actor_id', 'created_at'], 'audit_actor_idx');
            $table->index(['source', 'created_at'], 'audit_source_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
