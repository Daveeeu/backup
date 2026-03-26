<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_storage_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('storage_mode', 32);
            $table->unsignedBigInteger('used_bytes')->default(0);
            $table->unsignedBigInteger('deleted_bytes')->default(0);
            $table->unsignedInteger('artifact_count')->default(0);
            $table->unsignedInteger('deleted_artifact_count')->default(0);
            $table->timestamp('last_recalculated_at')->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'storage_mode']);
            $table->index(['storage_mode', 'used_bytes']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_storage_usages');
    }
};
