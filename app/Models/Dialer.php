<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class Dialer extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    public const TYPES = ['agent' => 'Dipandu petugas', 'blast' => 'Pesan suara otomatis'];

    /** Naskah dengan nama pelanggan dan bisnis sudah terisi. */
    public function scriptFor(?Contact $c): string
    {
        return strtr((string) $this->script, ['{{nama}}' => $c?->name ?? 'Bapak atau Ibu', '{{bisnis}}' => \App\Support\Tenant::get()->name]);
    }

    public function targets()
    {
        return $this->hasMany(DialerTarget::class);
    }

    public function queue()
    {
        return $this->belongsTo(CallQueue::class);
    }
}
