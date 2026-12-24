<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class Campaign extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = [
        'audience_ids' => 'array', 'variables' => 'array', 'scheduled_at' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime',
    ];

    public const STATUSES = ['draft' => 'Draf', 'scheduled' => 'Terjadwal', 'sending' => 'Mengirim', 'paused' => 'Dijeda', 'done' => 'Selesai', 'cancelled' => 'Dibatalkan'];

    public function recipients()
    {
        return $this->hasMany(CampaignRecipient::class);
    }

    public function channel()
    {
        return $this->belongsTo(Channel::class);
    }

    public function fallbackChannel()
    {
        return $this->belongsTo(Channel::class, 'fallback_channel_id');
    }

    public function template()
    {
        return $this->belongsTo(MessageTemplate::class, 'message_template_id');
    }

    public function segment()
    {
        return $this->belongsTo(Segment::class);
    }

    public function tag()
    {
        return $this->belongsTo(Tag::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
