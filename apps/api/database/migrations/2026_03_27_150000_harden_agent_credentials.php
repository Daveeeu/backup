<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agent_registrations', function (Blueprint $table) {
            $table->string('token_hash', 255)->change();
        });

        Schema::table('agent_identities', function (Blueprint $table) {
            $table->dropUnique('agent_identities_fingerprint_unique');
            $table->string('credential_hash', 255)->change();
            $table->foreignId('rotated_from_identity_id')
                ->nullable()
                ->after('credential_hash')
                ->constrained('agent_identities')
                ->nullOnDelete();
            $table->string('revocation_reason', 64)->nullable()->after('revoked_at');

            $table->index(['agent_id', 'rotated_from_identity_id'], 'agent_identities_agent_rotation_index');
            $table->index('fingerprint');
        });
    }

    public function down(): void
    {
        Schema::table('agent_identities', function (Blueprint $table) {
            $table->dropIndex('agent_identities_agent_rotation_index');
            $table->dropIndex(['fingerprint']);
            $table->dropConstrainedForeignId('rotated_from_identity_id');
            $table->dropColumn('revocation_reason');
            $table->string('credential_hash', 64)->change();
            $table->unique('fingerprint');
        });

        Schema::table('agent_registrations', function (Blueprint $table) {
            $table->string('token_hash', 64)->change();
        });
    }
};
