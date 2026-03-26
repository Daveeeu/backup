<?php

use App\Domain\StorageTargets\Enums\StorageTargetSource;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('backup_artifacts', function (Blueprint $table) {
            $table->string('storage_source', 32)
                ->default(StorageTargetSource::UserProvided->value)
                ->after('name');
            $table->timestamp('retention_expires_at')->nullable()->after('uploaded_at');
            $table->timestamp('deleted_at')->nullable()->after('retention_expires_at');
            $table->string('deletion_reason', 64)->nullable()->after('deleted_at');

            $table->index(['workspace_id', 'storage_source', 'retention_expires_at'], 'backup_artifacts_storage_retention_index');
        });
    }

    public function down(): void
    {
        Schema::table('backup_artifacts', function (Blueprint $table) {
            $table->dropIndex('backup_artifacts_storage_retention_index');
            $table->dropColumn([
                'storage_source',
                'retention_expires_at',
                'deleted_at',
                'deletion_reason',
            ]);
        });
    }
};
