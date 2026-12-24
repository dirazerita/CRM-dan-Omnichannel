<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class CallQueue extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['is_active' => 'bool'];

    public const STRATEGIES = ['longest' => 'Yang paling lama tidak menelepon', 'fewest' => 'Yang paling sedikit menerima hari ini', 'all' => 'Semua berdering bersamaan'];

    public function team()
    {
        return $this->belongsTo(Team::class);
    }
}
