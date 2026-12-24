<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class Tag extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    public const COLORS = ['#0b6b53', '#b45309', '#1d4ed8', '#be123c', '#6d28d9', '#0e7490', '#4d7c0f', '#9d174d'];

    public static function colorFor(string $name): string
    {
        return self::COLORS[crc32(mb_strtolower($name)) % count(self::COLORS)];
    }

    public function contacts()
    {
        return $this->morphedByMany(Contact::class, 'taggable');
    }
}
