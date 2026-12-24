<?php

namespace App\Services;

use App\Models\Contact;
use App\Support\Tenant;

/** Satu pintu untuk semua kejadian: otomasi, skor lead, dan webhook keluar mendengarkan dari sini. */
class EventBus
{
    public const EVENTS = [
        'conversation.opened' => 'Percakapan baru dibuka',
        'message.received' => 'Pesan masuk dari pelanggan',
        'comment.received' => 'Komentar masuk di postingan',
        'conversation.assigned' => 'Percakapan ditugaskan',
        'conversation.unanswered' => 'Pelanggan menunggu balasan terlalu lama',
        'conversation.resolved' => 'Percakapan selesai',
        'ad.clicked' => 'Chat datang dari iklan',
        'contact.created' => 'Kontak baru',
        'contact.tagged' => 'Label ditambahkan ke kontak',
        'contact.stage_changed' => 'Tahap pelanggan berubah',
        'contact.birthday' => 'Ulang tahun pelanggan',
        'contact.opted_out' => 'Pelanggan berhenti berlangganan',
        'form.submitted' => 'Formulir diisi',
        'deal.created' => 'Deal baru',
        'deal.stage_changed' => 'Tahap deal berubah',
        'deal.won' => 'Deal menang',
        'deal.lost' => 'Deal kalah',
        'quote.accepted' => 'Penawaran diterima pelanggan',
        'order.created' => 'Pesanan baru',
        'order.paid' => 'Pesanan lunas',
        'order.shipped' => 'Pesanan dikirim',
        'order.completed' => 'Pesanan selesai',
        'booking.created' => 'Booking baru',
        'ticket.created' => 'Tiket baru',
        'ticket.resolved' => 'Tiket selesai',
        'sla.breached' => 'Batas waktu layanan terlewat',
        'survey.answered' => 'Survei dijawab',
        'call.completed' => 'Telepon selesai',
        'call.missed' => 'Telepon tidak terjawab',
        'webhook.received' => 'Webhook masuk dari aplikasi lain',
    ];

    private static int $depth = 0;

    /** @param array{contact?:Contact,conversation?:\App\Models\Conversation,message?:\App\Models\Message,deal?:\App\Models\Deal,ticket?:\App\Models\Ticket,order?:\App\Models\Order,booking?:\App\Models\Booking,data?:array} $ctx */
    public static function fire(string $event, array $ctx = []): void
    {
        // Otomasi bisa memicu kejadian lain; batasi agar tidak berputar terus.
        if (self::$depth >= 4 || ! Tenant::id()) {
            return;
        }
        $ctx['contact'] ??= $ctx['conversation']->contact ?? $ctx['deal']->contact ?? $ctx['ticket']->contact ?? $ctx['order']->contact ?? $ctx['booking']->contact ?? null;
        self::$depth++;
        try {
            foreach ([
                fn () => Scoring::apply($event, $ctx),
                fn () => Automation::handle($event, $ctx),
                fn () => WebhookSender::queue($event, $ctx),
                fn () => \App\Integrations\Sender::handle($event, $ctx),
            ] as $listener) {
                try {
                    $listener();
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        } finally {
            self::$depth--;
        }
    }

    /** Bentuk data yang dikirim ke webhook dan API. */
    public static function payload(string $event, array $ctx): array
    {
        $out = ['event' => $event, 'at' => now()->toIso8601String(), 'workspace_id' => Tenant::id()];
        foreach (['contact', 'conversation', 'message', 'deal', 'ticket', 'order', 'booking'] as $k) {
            if (! empty($ctx[$k])) {
                $out[$k] = ApiShape::of($ctx[$k]);
            }
        }
        if (! empty($ctx['data'])) {
            $out['data'] = $ctx['data'];
        }

        return $out;
    }
}
