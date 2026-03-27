<?php

namespace App\Models;

use App\Domain\DatabaseConnections\Enums\DatabaseConnectionDriver;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DatabaseConnection extends Model
{
    use BelongsToWorkspace;
    use HasFactory;

    protected $fillable = [
        'workspace_id',
        'name',
        'driver',
        'host',
        'port',
        'database',
        'username',
        'password',
        'ssl_mode',
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'driver' => DatabaseConnectionDriver::class,
            'password' => 'encrypted',
            'port' => 'integer',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
