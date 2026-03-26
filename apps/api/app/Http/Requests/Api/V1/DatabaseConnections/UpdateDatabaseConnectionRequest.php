<?php

namespace App\Http\Requests\Api\V1\DatabaseConnections;

use App\Domain\DatabaseConnections\Enums\DatabaseConnectionDriver;
use App\Http\Requests\Concerns\HasInfrastructureInputRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDatabaseConnectionRequest extends FormRequest
{
    use HasInfrastructureInputRules;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'driver' => ['required', 'string', Rule::in(array_column(DatabaseConnectionDriver::cases(), 'value'))],
            'host' => $this->hostRules(),
            'port' => ['required', 'integer', 'between:1,65535'],
            'database' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:255'],
            'ssl_mode' => ['nullable', 'string', 'max:120'],
        ];
    }
}
