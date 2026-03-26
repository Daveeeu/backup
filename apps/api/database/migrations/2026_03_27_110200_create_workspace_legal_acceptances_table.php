<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_legal_acceptances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('legal_document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('legal_document_version_id')->constrained()->cascadeOnDelete();
            $table->timestamp('accepted_at');
            $table->string('ip_address', 64)->nullable();
            $table->text('user_agent')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'legal_document_id', 'accepted_at'], 'workspace_legal_acceptances_doc_index');
            $table->index(['workspace_id', 'legal_document_version_id', 'accepted_at'], 'workspace_legal_acceptances_version_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_legal_acceptances');
    }
};
