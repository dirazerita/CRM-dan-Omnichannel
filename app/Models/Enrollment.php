<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class Enrollment extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['done' => 'array', 'completed_at' => 'datetime'];

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function url(): string
    {
        return route('public.learn', $this->token);
    }

    public function progress(): int
    {
        $all = $this->course->lessons->pluck('id')->all();

        return $all ? (int) round(100 * count(array_intersect($all, $this->done ?? [])) / count($all)) : 0;
    }
}
