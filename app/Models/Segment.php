<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Support\ContactFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Segment extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['rules' => 'array'];

    public function contactsQuery(): Builder
    {
        return ContactFilter::apply(Contact::query(), $this->rules ?? [], $this->match);
    }
}
