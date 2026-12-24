<?php

namespace App\Services;

use App\Models;
use Illuminate\Database\Eloquent\Model;

/** Bentuk JSON publik untuk API, webhook keluar, dan server MCP. */
class ApiShape
{
    public static function of(Model $m): array
    {
        $t = fn ($d) => $d?->toIso8601String();

        return match (true) {
            $m instanceof Models\Contact => ['id' => $m->id, 'name' => $m->name, 'phone' => $m->phone, 'email' => $m->email, 'city' => $m->city, 'source' => $m->source, 'score' => $m->score, 'points' => $m->points,
                'stage' => $m->stage?->name, 'owner_id' => $m->owner_id, 'tags' => $m->tags->pluck('name')->all(), 'custom' => $m->custom, 'opted_out' => (bool) $m->opted_out_at, 'created_at' => $t($m->created_at)],
            $m instanceof Models\Conversation => ['id' => $m->id, 'channel' => $m->channel?->type, 'channel_id' => $m->channel_id, 'contact_id' => $m->contact_id, 'kind' => $m->kind, 'status' => $m->status, 'priority' => $m->priority,
                'assignee_id' => $m->assignee_id, 'team_id' => $m->team_id, 'last_message_at' => $t($m->last_message_at), 'created_at' => $t($m->created_at)],
            $m instanceof Models\Message => ['id' => $m->id, 'conversation_id' => $m->conversation_id, 'direction' => $m->direction, 'sender' => $m->sender_type, 'type' => $m->type, 'text' => $m->body,
                'attachments' => collect($m->attachments ?? [])->map(fn ($a) => ['type' => $a['type'] ?? 'file', 'name' => $a['name'] ?? null, 'url' => isset($a['path']) ? asset('storage/'.$a['path']) : ($a['url'] ?? null)])->all(),
                'status' => $m->status, 'created_at' => $t($m->created_at)],
            $m instanceof Models\Deal => ['id' => $m->id, 'title' => $m->title, 'value' => $m->value, 'status' => $m->status, 'pipeline_id' => $m->pipeline_id, 'stage' => $m->stage?->name, 'stage_id' => $m->stage_id,
                'contact_id' => $m->contact_id, 'owner_id' => $m->owner_id, 'expected_close_at' => $m->expected_close_at?->toDateString(), 'created_at' => $t($m->created_at)],
            $m instanceof Models\Ticket => ['id' => $m->id, 'number' => $m->number, 'subject' => $m->subject, 'status' => $m->status, 'priority' => $m->priority, 'category' => $m->category, 'contact_id' => $m->contact_id, 'assignee_id' => $m->assignee_id, 'created_at' => $t($m->created_at)],
            $m instanceof Models\Order => ['id' => $m->id, 'number' => $m->number, 'status' => $m->status, 'payment_status' => $m->payment_status, 'total' => $m->total, 'contact_id' => $m->contact_id,
                'items' => $m->items->map(fn ($i) => ['name' => $i->name, 'qty' => (float) $i->qty, 'price' => (float) $i->price])->all(), 'awb' => $m->awb, 'url' => $m->url(), 'created_at' => $t($m->created_at)],
            $m instanceof Models\Booking => ['id' => $m->id, 'service' => $m->service?->name, 'starts_at' => $t($m->starts_at), 'ends_at' => $t($m->ends_at), 'status' => $m->status, 'contact_id' => $m->contact_id],
            $m instanceof Models\Product => ['id' => $m->id, 'sku' => $m->sku, 'name' => $m->name, 'price' => $m->price, 'stock' => $m->stock, 'category' => $m->category, 'active' => $m->is_active],
            default => ['id' => $m->getKey()],
        };
    }
}
