<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class LegalDocument extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'required_for_feature',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    public function versions(): HasMany
    {
        return $this->hasMany(LegalDocumentVersion::class)->orderByDesc('published_at')->orderByDesc('id');
    }

    public function currentPublishedVersion(): HasOne
    {
        return $this->hasOne(LegalDocumentVersion::class)
            ->ofMany(
                [
                    'published_at' => 'max',
                    'id' => 'max',
                ],
                function ($query): void {
                    $query
                        ->whereNotNull('published_at')
                        ->where('published_at', '<=', now());
                }
            );
    }

    public function acceptances(): HasMany
    {
        return $this->hasMany(WorkspaceLegalAcceptance::class);
    }
}
