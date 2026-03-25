<?php

namespace App\Application\Workspaces\Actions;

use App\Models\Workspace;
use Illuminate\Support\Str;

class GenerateWorkspaceSlugAction
{
    public function __invoke(string $name): string
    {
        $baseSlug = Str::slug($name);
        $baseSlug = $baseSlug !== '' ? $baseSlug : 'workspace';
        $slug = $baseSlug;
        $suffix = 1;

        while (Workspace::query()->where('slug', $slug)->exists()) {
            $suffix++;
            $slug = sprintf('%s-%d', $baseSlug, $suffix);
        }

        return $slug;
    }
}
