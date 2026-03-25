<?php

use App\Domain\StorageTargets\Enums\StorageTargetProvider;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storage_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('provider')->default(StorageTargetProvider::S3->value);
            $table->string('bucket');
            $table->string('region');
            $table->string('endpoint')->nullable();
            $table->text('access_key');
            $table->text('secret_key');
            $table->string('prefix')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->index(['workspace_id', 'provider']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storage_targets');
    }
};
