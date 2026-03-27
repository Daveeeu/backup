<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table): void {
            $table->string('public_id', 26)->nullable()->after('id');
            $table->foreignId('workspace_id')->nullable()->after('tokenable_id')->constrained()->nullOnDelete();
            $table->unique('public_id');
            $table->index(['tokenable_type', 'tokenable_id', 'workspace_id'], 'personal_access_tokens_workspace_lookup_index');
        });

        DB::table('personal_access_tokens')
            ->orderBy('id')
            ->chunkById(250, function ($tokens): void {
                foreach ($tokens as $token) {
                    DB::table('personal_access_tokens')
                        ->where('id', $token->id)
                        ->update([
                            'public_id' => $token->public_id ?: (string) Str::ulid(),
                        ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table): void {
            $table->dropIndex('personal_access_tokens_workspace_lookup_index');
            $table->dropUnique(['public_id']);
            $table->dropConstrainedForeignId('workspace_id');
            $table->dropColumn('public_id');
        });
    }
};
