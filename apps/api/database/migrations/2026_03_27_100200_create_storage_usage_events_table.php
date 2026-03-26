<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storage_usage_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workspace_storage_usage_id')->constrained('workspace_storage_usages')->cascadeOnDelete();
            $table->foreignId('backup_artifact_id')->nullable()->constrained('backup_artifacts')->nullOnDelete();
            $table->string('storage_mode', 32);
            $table->string('event_type', 32);
            $table->bigInteger('delta_used_bytes');
            $table->bigInteger('delta_deleted_bytes')->default(0);
            $table->integer('delta_artifact_count')->default(0);
            $table->integer('delta_deleted_artifact_count')->default(0);
            $table->unsignedBigInteger('resulting_used_bytes');
            $table->unsignedBigInteger('resulting_deleted_bytes');
            $table->unsignedInteger('resulting_artifact_count');
            $table->unsignedInteger('resulting_deleted_artifact_count');
            $table->json('metadata')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->index(['workspace_id', 'storage_mode', 'occurred_at']);
            $table->index(['backup_artifact_id', 'event_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storage_usage_events');
    }
};
