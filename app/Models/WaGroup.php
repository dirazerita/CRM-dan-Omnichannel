<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

/** Grup WhatsApp yang dibuat lewat WhatsApp Business Platform. */
class WaGroup extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['members' => 'array', 'approval' => 'boolean'];

    public const STATUSES = ['pending' => 'Sedang dibuat', 'active' => 'Aktif', 'suspended' => 'Ditangguhkan Meta', 'failed' => 'Gagal dibuat', 'deleted' => 'Dihapus'];

    public function channel()
    {
        return $this->belongsTo(Channel::class);
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }
}
