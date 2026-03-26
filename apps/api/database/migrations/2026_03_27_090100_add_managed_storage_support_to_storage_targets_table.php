<?php

use App\Domain\StorageTargets\Enums\StorageTargetSource;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('storage_targets', function (Blueprint $table) {
            $table->string('source', 32)
                ->default(StorageTargetSource::UserProvided->value)
                ->after('name');
        });

        Schema::table('storage_targets', function (Blueprint $table) {
            $table->index(['workspace_id', 'source']);
        });
    }

    public function down(): void
    {
        Schema::table('storage_targets', function (Blueprint $table) {
            $table->dropIndex(['workspace_id', 'source']);
            $table->dropColumn('source');
        });
    }
};
