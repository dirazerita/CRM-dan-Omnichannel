<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\Deal;
use App\Models\Timeline;

class Timelines
{
    public static function add(?Contact $contact, string $type, string $title, ?string $body = null, ?string $url = null, ?Deal $deal = null, ?array $meta = null): void
    {
        if (! $contact && ! $deal) {
            return;
        }
        Timeline::create(['contact_id' => $contact?->id, 'deal_id' => $deal?->id, 'user_id' => auth()->id(), 'type' => $type, 'title' => mb_substr($title, 0, 250), 'body' => $body, 'url' => $url, 'meta' => $meta]);
    }
}
