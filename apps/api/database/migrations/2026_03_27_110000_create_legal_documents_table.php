<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_documents', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('required_for_feature', 64)->nullable();
            $table->unsignedInteger('sort_order')->default(10);
            $table->timestamps();

            $table->index(['required_for_feature', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_documents');
    }
};
