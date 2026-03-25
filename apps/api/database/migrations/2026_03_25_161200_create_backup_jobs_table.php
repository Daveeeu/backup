<?php

use App\Domain\Backups\Enums\BackupJobStatus;
use App\Domain\Backups\Enums\BackupJobType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backup_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 26)->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('backup_policy_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $table->string('job_type')->default(BackupJobType::BackupDatabase->value);
            $table->string('status')->default(BackupJobStatus::Pending->value);
            $table->unsignedTinyInteger('progress_percentage')->default(0);
            $table->json('payload');
            $table->json('result')->nullable();
            $table->string('status_message')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('last_heartbeat_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['agent_id', 'status', 'created_at']);
            $table->index(['workspace_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_jobs');
    }
};
