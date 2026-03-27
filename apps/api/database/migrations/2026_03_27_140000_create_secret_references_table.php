<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('secret_references', function (Blueprint $table): void {
            $table->id();
            $table->string('public_id', 26)->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $table->foreignId('backup_job_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('purpose', 64);
            $table->unsignedSmallInteger('schema_version')->default(1);
            $table->longText('secret_payload');
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('last_accessed_at')->nullable();
            $table->unsignedInteger('access_count')->default(0);
            $table->timestamp('released_at')->nullable()->index();
            $table->timestamps();
        });

        $ttlMinutes = max(5, (int) config('backups.job_secret_ttl_minutes', 60));
        $terminalStatuses = ['succeeded', 'failed', 'cancelled'];

        DB::table('backup_jobs')
            ->orderBy('id')
            ->chunkById(100, function ($jobs) use ($ttlMinutes, $terminalStatuses): void {
                foreach ($jobs as $job) {
                    $payload = $this->decodePayload($job->payload);
                    if ($payload === null) {
                        continue;
                    }

                    $secretPayload = $this->extractSecretPayload($payload);
                    if ($secretPayload === []) {
                        continue;
                    }

                    $scrubbedPayload = $this->scrubPayload($payload);

                    if (! in_array((string) $job->status, $terminalStatuses, true)) {
                        $referenceId = (string) Str::ulid();

                        DB::table('secret_references')->insert([
                            'public_id' => $referenceId,
                            'workspace_id' => $job->workspace_id,
                            'agent_id' => $job->agent_id,
                            'backup_job_id' => $job->id,
                            'purpose' => 'job_execution_credentials',
                            'schema_version' => 1,
                            'secret_payload' => Crypt::encryptString(json_encode($secretPayload, JSON_THROW_ON_ERROR)),
                            'expires_at' => now()->addMinutes($ttlMinutes),
                            'last_accessed_at' => null,
                            'access_count' => 0,
                            'released_at' => null,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);

                        $scrubbedPayload['secret_reference'] = [
                            'id' => $referenceId,
                            'schema_version' => 1,
                            'expires_at' => now()->addMinutes($ttlMinutes)->toIso8601String(),
                        ];
                    }

                    DB::table('backup_jobs')
                        ->where('id', $job->id)
                        ->update([
                            'payload' => json_encode($scrubbedPayload, JSON_THROW_ON_ERROR),
                            'updated_at' => now(),
                        ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('secret_references');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodePayload(mixed $payload): ?array
    {
        if (is_array($payload)) {
            return $payload;
        }

        if (! is_string($payload) || trim($payload) === '') {
            return null;
        }

        $decoded = json_decode($payload, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function extractSecretPayload(array $payload): array
    {
        $secretPayload = [];

        $databasePassword = data_get($payload, 'database_connection.password');
        if (is_string($databasePassword) && trim($databasePassword) !== '') {
            $secretPayload['database_connection'] = [
                'password' => $databasePassword,
            ];
        }

        $storageAccessKey = data_get($payload, 'storage_target.access_key');
        $storageSecretKey = data_get($payload, 'storage_target.secret_key');
        if ((is_string($storageAccessKey) && trim($storageAccessKey) !== '') || (is_string($storageSecretKey) && trim($storageSecretKey) !== '')) {
            $secretPayload['storage_target'] = array_filter([
                'access_key' => is_string($storageAccessKey) ? $storageAccessKey : null,
                'secret_key' => is_string($storageSecretKey) ? $storageSecretKey : null,
            ], static fn (mixed $value): bool => is_string($value) && trim($value) !== '');
        }

        $restorePassword = data_get($payload, 'restore_target.password');
        if (is_string($restorePassword) && trim($restorePassword) !== '') {
            $secretPayload['restore_target'] = [
                'password' => $restorePassword,
            ];
        }

        return $secretPayload;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function scrubPayload(array $payload): array
    {
        unset($payload['database_connection']['password']);
        unset($payload['storage_target']['access_key']);
        unset($payload['storage_target']['secret_key']);
        unset($payload['restore_target']['password']);

        return $payload;
    }
};
