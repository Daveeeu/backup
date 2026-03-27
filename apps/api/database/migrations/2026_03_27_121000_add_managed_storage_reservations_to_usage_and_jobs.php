<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspace_storage_usages', function (Blueprint $table) {
            $table->unsignedBigInteger('reserved_bytes')->default(0)->after('used_bytes');
            $table->unsignedInteger('reserved_artifact_count')->default(0)->after('artifact_count');
        });

        Schema::table('storage_usage_events', function (Blueprint $table) {
            $table->bigInteger('delta_reserved_bytes')->default(0)->after('delta_used_bytes');
            $table->integer('delta_reserved_artifact_count')->default(0)->after('delta_artifact_count');
            $table->unsignedBigInteger('resulting_reserved_bytes')->default(0)->after('resulting_used_bytes');
            $table->unsignedInteger('resulting_reserved_artifact_count')->default(0)->after('resulting_artifact_count');
        });

        Schema::table('backup_jobs', function (Blueprint $table) {
            $table->unsignedBigInteger('managed_storage_reserved_bytes')->default(0)->after('progress_percentage');
            $table->string('managed_storage_reservation_source', 64)->nullable()->after('managed_storage_reserved_bytes');
            $table->timestamp('managed_storage_reserved_at')->nullable()->after('managed_storage_reservation_source');
            $table->timestamp('managed_storage_reservation_released_at')->nullable()->after('managed_storage_reserved_at');

            $table->index(
                ['workspace_id', 'managed_storage_reservation_released_at'],
                'backup_jobs_workspace_reservation_release_index'
            );
        });
    }

    public function down(): void
    {
        Schema::table('backup_jobs', function (Blueprint $table) {
            $table->dropIndex('backup_jobs_workspace_reservation_release_index');
            $table->dropColumn([
                'managed_storage_reserved_bytes',
                'managed_storage_reservation_source',
                'managed_storage_reserved_at',
                'managed_storage_reservation_released_at',
            ]);
        });

        Schema::table('storage_usage_events', function (Blueprint $table) {
            $table->dropColumn([
                'delta_reserved_bytes',
                'delta_reserved_artifact_count',
                'resulting_reserved_bytes',
                'resulting_reserved_artifact_count',
            ]);
        });

        Schema::table('workspace_storage_usages', function (Blueprint $table) {
            $table->dropColumn([
                'reserved_bytes',
                'reserved_artifact_count',
            ]);
        });
    }
};
