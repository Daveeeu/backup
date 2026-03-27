<?php

use App\Domain\Backups\Enums\BackupArtifactPurgeStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('backup_artifacts', function (Blueprint $table) {
            $table->unsignedInteger('retention_days')->nullable()->after('uploaded_at');
            $table->string('purge_status', 32)
                ->default(BackupArtifactPurgeStatus::Active->value)
                ->after('purge_scheduled_at');
            $table->unsignedSmallInteger('purge_attempts')->default(0)->after('purge_status');
            $table->timestamp('purge_requested_at')->nullable()->after('purge_attempts');
            $table->timestamp('purged_at')->nullable()->after('purge_requested_at');
            $table->text('purge_last_error')->nullable()->after('purged_at');

            $table->index(
                ['workspace_id', 'purge_status', 'purge_scheduled_at'],
                'backup_artifacts_workspace_purge_status_index'
            );
        });

        DB::table('backup_artifacts')
            ->whereNull('purge_scheduled_at')
            ->update([
                'purge_scheduled_at' => DB::raw('retention_expires_at'),
            ]);

        DB::table('backup_artifacts')
            ->select(['id', 'uploaded_at', 'retention_expires_at'])
            ->whereNull('retention_days')
            ->whereNotNull('retention_expires_at')
            ->whereNotNull('uploaded_at')
            ->orderBy('id')
            ->chunkById(200, function ($artifacts): void {
                foreach ($artifacts as $artifact) {
                    $uploadedAt = CarbonImmutable::parse((string) $artifact->uploaded_at);
                    $retentionExpiresAt = CarbonImmutable::parse((string) $artifact->retention_expires_at);

                    DB::table('backup_artifacts')
                        ->where('id', $artifact->id)
                        ->update([
                            'retention_days' => max($uploadedAt->diffInDays($retentionExpiresAt), 1),
                        ]);
                }
            });

        DB::table('backup_artifacts')
            ->whereNull('retention_days')
            ->update([
                'retention_days' => 1,
            ]);

        DB::table('backup_artifacts')
            ->select(['id', 'deleted_at', 'purged_at', 'purge_requested_at'])
            ->whereNotNull('deleted_at')
            ->orderBy('id')
            ->chunkById(200, function ($artifacts): void {
                foreach ($artifacts as $artifact) {
                    DB::table('backup_artifacts')
                        ->where('id', $artifact->id)
                        ->update([
                            'purge_status' => BackupArtifactPurgeStatus::Purged->value,
                            'purged_at' => $artifact->purged_at ?? $artifact->deleted_at,
                            'purge_requested_at' => $artifact->purge_requested_at ?? $artifact->deleted_at,
                        ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('backup_artifacts', function (Blueprint $table) {
            $table->dropIndex('backup_artifacts_workspace_purge_status_index');
            $table->dropColumn([
                'retention_days',
                'purge_status',
                'purge_attempts',
                'purge_requested_at',
                'purged_at',
                'purge_last_error',
            ]);
        });
    }
};
