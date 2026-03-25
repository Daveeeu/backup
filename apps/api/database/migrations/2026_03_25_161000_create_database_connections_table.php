<?php

use App\Domain\DatabaseConnections\Enums\DatabaseConnectionDriver;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('database_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('driver')->default(DatabaseConnectionDriver::Postgres->value);
            $table->string('host');
            $table->unsignedInteger('port');
            $table->string('database');
            $table->string('username');
            $table->text('password');
            $table->string('ssl_mode')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'driver']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('database_connections');
    }
};
