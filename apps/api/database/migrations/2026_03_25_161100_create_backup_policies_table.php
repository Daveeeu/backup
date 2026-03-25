<?php

use App\Domain\Backups\Enums\BackupPolicyBackupType;
use App\Domain\Backups\Enums\BackupPolicyScheduleType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backup_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $table->foreignId('database_connection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('storage_target_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('backup_type')->default(BackupPolicyBackupType::Full->value);
            $table->string('schedule_type')->default(BackupPolicyScheduleType::Manual->value);
            $table->string('cron_expression')->nullable();
            $table->unsignedInteger('retention_days')->default(7);
            $table->boolean('compression_enabled')->default(true);
            $table->boolean('encryption_enabled')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_dispatched_at')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'is_active']);
            $table->index(['agent_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_policies');
    }
};
