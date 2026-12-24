<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class Course extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['price' => 'float', 'is_published' => 'boolean', 'certificate' => 'boolean'];

    public function lessons()
    {
        return $this->hasMany(Lesson::class)->orderBy('position')->orderBy('id');
    }

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class);
    }

    public function coverUrl(): ?string
    {
        return $this->cover_path ? asset('storage/'.$this->cover_path) : null;
    }
}
