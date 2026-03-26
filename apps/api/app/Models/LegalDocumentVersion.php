<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LegalDocumentVersion extends Model
{
    use HasFactory;

    protected $fillable = [
        'legal_document_id',
        'version',
        'title',
        'body_markdown',
        'body_html',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }

    public function acceptances(): HasMany
    {
        return $this->hasMany(WorkspaceLegalAcceptance::class, 'legal_document_version_id');
    }
}
