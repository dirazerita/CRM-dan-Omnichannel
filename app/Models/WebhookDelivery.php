<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebhookDelivery extends Model
{
    protected $guarded = [];

    protected $casts = ['payload' => 'array'];

    public function hook()
    {
        return $this->belongsTo(OutgoingWebhook::class, 'outgoing_webhook_id');
    }
}
