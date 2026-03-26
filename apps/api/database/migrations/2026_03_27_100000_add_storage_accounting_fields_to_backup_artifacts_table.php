<?php

use App\Domain\StorageAccounting\Enums\StorageMode;
use App\Domain\StorageTargets\Enums\StorageTargetSource;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('backup_artifacts', function (Blueprint $table) {
            $table->string('storage_mode', 32)
                ->default(StorageMode::CustomerManaged->value)
                ->after('storage_source');
            $table->timestamp('purge_scheduled_at')->nullable()->after('retention_expires_at');

            $table->index(['workspace_id', 'storage_mode', 'deleted_at'], 'backup_artifacts_storage_mode_deleted_index');
            $table->index(['workspace_id', 'storage_mode', 'purge_scheduled_at'], 'backup_artifacts_storage_mode_purge_index');
        });

        DB::table('backup_artifacts')
            ->where('storage_source', StorageTargetSource::PlatformManaged->value)
            ->update(['storage_mode' => StorageMode::PlatformManaged->value]);

        DB::table('backup_artifacts')
            ->where('storage_source', '!=', StorageTargetSource::PlatformManaged->value)
            ->orWhereNull('storage_source')
            ->update(['storage_mode' => StorageMode::CustomerManaged->value]);

        DB::table('backup_artifacts')
            ->where('storage_mode', StorageMode::PlatformManaged->value)
            ->whereNull('purge_scheduled_at')
            ->update([
                'purge_scheduled_at' => DB::raw('retention_expires_at'),
            ]);
    }

    public function down(): void
    {
        Schema::table('backup_artifacts', function (Blueprint $table) {
            $table->dropIndex('backup_artifacts_storage_mode_deleted_index');
            $table->dropIndex('backup_artifacts_storage_mode_purge_index');
            $table->dropColumn([
                'storage_mode',
                'purge_scheduled_at',
            ]);
        });
    }
};
