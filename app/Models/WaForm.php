<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

/** Formulir yang dibuka langsung di dalam WhatsApp (WhatsApp Flows). */
class WaForm extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['fields' => 'array', 'settings' => 'array'];

    public const STATUSES = ['DRAFT' => 'Draf', 'PUBLISHED' => 'Aktif', 'DEPRECATED' => 'Dihentikan', 'BLOCKED' => 'Diblokir', 'THROTTLED' => 'Dibatasi'];

    public const CATEGORIES = ['LEAD_GENERATION' => 'Data calon pelanggan', 'APPOINTMENT_BOOKING' => 'Janji temu', 'CONTACT_US' => 'Hubungi kami', 'CUSTOMER_SUPPORT' => 'Layanan pelanggan', 'SURVEY' => 'Survei', 'SIGN_UP' => 'Pendaftaran', 'OTHER' => 'Lainnya'];

    public function channel()
    {
        return $this->belongsTo(Channel::class);
    }

    public function answers()
    {
        return $this->hasMany(WaFormAnswer::class);
    }
}
