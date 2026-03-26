<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backup_artifacts', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 26)->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('backup_job_id')->constrained()->cascadeOnDelete();
            $table->foreignId('backup_policy_id')->nullable()->constrained('backup_policies')->nullOnDelete();
            $table->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $table->foreignId('storage_target_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('storage_provider', 32);
            $table->string('storage_bucket');
            $table->string('storage_region')->nullable();
            $table->string('storage_endpoint')->nullable();
            $table->string('storage_path', 1024);
            $table->unsignedBigInteger('size_bytes');
            $table->string('checksum_sha256', 64);
            $table->string('compression_algorithm', 64)->nullable();
            $table->string('encryption_algorithm', 64)->nullable();
            $table->string('encryption_version', 64)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('uploaded_at')->nullable();
            $table->timestamps();

            $table->unique(['backup_job_id', 'storage_path']);
            $table->index(['workspace_id', 'uploaded_at']);
            $table->index(['backup_job_id', 'uploaded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_artifacts');
    }
};
