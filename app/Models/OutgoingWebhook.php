<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class OutgoingWebhook extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['events' => 'array', 'is_active' => 'boolean'];

    public function deliveries()
    {
        return $this->hasMany(WebhookDelivery::class);
    }
}
