<?php

namespace App\Application\Secrets\Services;

class LegacyJobSecretPayloadInspector
{
    /**
     * @return array<string, mixed>
     */
    public function extractSecrets(array $payload): array
    {
        $secrets = [];

        $databasePassword = data_get($payload, 'database_connection.password');
        if (is_string($databasePassword) && trim($databasePassword) !== '') {
            $secrets['database_connection'] = [
                'password' => $databasePassword,
            ];
        }

        $storageAccessKey = data_get($payload, 'storage_target.access_key');
        $storageSecretKey = data_get($payload, 'storage_target.secret_key');
        if ((is_string($storageAccessKey) && trim($storageAccessKey) !== '') || (is_string($storageSecretKey) && trim($storageSecretKey) !== '')) {
            $secrets['storage_target'] = array_filter([
                'access_key' => is_string($storageAccessKey) ? $storageAccessKey : null,
                'secret_key' => is_string($storageSecretKey) ? $storageSecretKey : null,
            ], static fn (mixed $value): bool => is_string($value) && trim($value) !== '');
        }

        $restorePassword = data_get($payload, 'restore_target.password');
        if (is_string($restorePassword) && trim($restorePassword) !== '') {
            $secrets['restore_target'] = [
                'password' => $restorePassword,
            ];
        }

        return $secrets;
    }

    public function hasSecrets(array $payload): bool
    {
        return $this->extractSecrets($payload) !== [];
    }

    /**
     * @return list<string>
     */
    public function presentFieldPaths(array $payload): array
    {
        $paths = [];

        foreach ($this->fieldPaths() as $path) {
            $value = data_get($payload, $path);

            if (is_string($value) && trim($value) !== '') {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    /**
     * @return array<string, mixed>
     */
    public function sanitizePayload(array $payload): array
    {
        foreach ($this->fieldPaths() as $path) {
            data_forget($payload, $path);
        }

        return $payload;
    }

    /**
     * @return list<string>
     */
    public function fieldPaths(): array
    {
        return [
            'database_connection.password',
            'storage_target.access_key',
            'storage_target.secret_key',
            'restore_target.password',
        ];
    }
}
