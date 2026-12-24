<?php

namespace App\Models\Concerns;

use App\Models\Tag;

trait HasTags
{
    public function tags()
    {
        return $this->morphToMany(Tag::class, 'taggable');
    }

    /** Pasang label berdasarkan nama; label baru dibuat bila belum ada. */
    public function addTag(string $name): bool
    {
        $name = trim($name);
        if ($name === '') {
            return false;
        }
        $tag = Tag::firstOrCreate(['name' => $name], ['color' => Tag::colorFor($name)]);

        return count($this->tags()->syncWithoutDetaching([$tag->id])['attached']) > 0;
    }

    public function removeTag(string $name): void
    {
        $this->tags()->detach(Tag::where('name', trim($name))->pluck('id'));
    }

    public function syncTagNames(array $names): void
    {
        $ids = collect($names)->map(fn ($n) => trim((string) $n))->filter()->unique()
            ->map(fn ($n) => Tag::firstOrCreate(['name' => $n], ['color' => Tag::colorFor($n)])->id);
        $this->tags()->sync($ids);
    }
}
