<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restore_targets', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 26)->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('driver', 32);
            $table->string('host');
            $table->unsignedInteger('port');
            $table->string('maintenance_database')->nullable();
            $table->string('database');
            $table->string('username');
            $table->text('password');
            $table->string('ssl_mode', 64)->nullable();
            $table->boolean('overwrite_existing')->default(false);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'created_at']);
            $table->index(['agent_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restore_targets');
    }
};
