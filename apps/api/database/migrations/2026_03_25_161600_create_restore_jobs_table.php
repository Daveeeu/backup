<?php

use App\Domain\Restores\Enums\RestoreJobStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restore_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 26)->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('backup_artifact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('restore_target_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $table->foreignId('execution_backup_job_id')->nullable()->constrained('backup_jobs')->nullOnDelete();
            $table->foreignId('requested_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('rejected_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 32)->default(RestoreJobStatus::Requested->value);
            $table->unsignedTinyInteger('progress_percentage')->default(0);
            $table->string('target_mode', 64)->default('create_database');
            $table->boolean('overwrite_existing')->default(false);
            $table->text('request_note')->nullable();
            $table->text('approval_note')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->string('status_message')->nullable();
            $table->text('error_message')->nullable();
            $table->json('result')->nullable();
            $table->text('log_excerpt')->nullable();
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();

            $table->unique('execution_backup_job_id');
            $table->index(['workspace_id', 'status', 'created_at']);
            $table->index(['agent_id', 'status', 'created_at']);
            $table->index(['backup_artifact_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restore_jobs');
    }
};
