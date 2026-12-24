<?php

namespace App\Services;

use App\Models\Survey;
use App\Models\Ticket;
use App\Support\Tenant;
use Illuminate\Support\Str;

class Tickets
{
    public static function categories(): array
    {
        return array_values(array_filter(array_map('trim', explode("\n", (string) Tenant::setting('tickets.categories', "Keluhan\nPertanyaan\nPengembalian\nTeknis\nPembayaran")))));
    }

    public static function create(array $data): Ticket
    {
        $t = new Ticket(array_merge(['priority' => 'normal', 'source' => 'manual', 'status' => 'open'], $data));
        $t->number = self::number();
        $t->token = Str::random(32);
        $t->created_at = now();
        Sla::applyToTicket($t);
        $t->save();
        $t->refresh();
        if ($t->assignee_id && $t->assignee_id !== auth()->id()) {
            Notifier::send($t->assignee_id, 'Tiket baru '.$t->number, $t->subject, route('tickets.show', $t));
        }
        Timelines::add($t->contact, 'ticket', 'Tiket '.$t->number.': '.$t->subject, url: route('tickets.show', $t));
        if ($t->conversation) {
            Router::system($t->conversation, 'Tiket '.$t->number.' dibuat: '.$t->subject);
        }
        EventBus::fire('ticket.created', ['ticket' => $t]);

        return $t;
    }

    private static function number(): string
    {
        $last = Ticket::latest('id')->value('number');

        return 'TKT-'.str_pad((string) (((int) preg_replace('/\D/', '', (string) $last)) + 1), 5, '0', STR_PAD_LEFT);
    }

    public static function setStatus(Ticket $t, string $status): void
    {
        if ($t->status === $status) {
            return;
        }
        $wasOpen = $t->isOpen();
        $t->update(['status' => $status, 'resolved_at' => in_array($status, ['resolved', 'closed'], true) ? ($t->resolved_at ?? now()) : null]);
        if ($wasOpen && $status === 'resolved') {
            if ($s = Survey::where('trigger', 'ticket.resolved')->where('is_active', true)->first()) {
                $t->contact && Surveys::send($s, $t->contact, $t->conversation, $t);
            }
            EventBus::fire('ticket.resolved', ['ticket' => $t]);
            foreach ($t->children()->whereNotIn('status', ['resolved', 'closed'])->get() as $child) {
                self::setStatus($child, 'resolved');
            }
        }
    }
}
