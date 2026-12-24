<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Subscription;
use App\Omni\Outbound;
use App\Support\Tenant;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Debit kartu untuk langganan. Pelanggan menyetujuinya sendiri saat membayar tagihan pertama,
 * dan yang disimpan hanya token dari Midtrans atau Xendit. Nomor kartu tidak pernah lewat aplikasi ini.
 */
class AutoCharge
{
    /** Hari menunggu sebelum mencoba lagi setelah kartu ditolak. */
    private const WAIT = [1, 3];

    public static function on(): bool
    {
        return (bool) Tenant::setting('payment.autocharge', false) || (bool) Tenant::get()?->is_demo;
    }

    /** Penyedia yang bisa menyimpan kartu. */
    public static function providers(): array
    {
        return self::on() ? array_intersect_key(Payments::methods(), ['midtrans' => 1, 'xendit' => 1, 'demo' => 1]) : [];
    }

    /** Kabar bayar membawa token kartu. Disimpan hanya bila pelanggan mencentang persetujuan di tagihan itu. */
    public static function remember(Payment $p, ?string $token, ?string $label, ?string $expires): void
    {
        $s = $p->save_for ? Subscription::find($p->save_for) : null;
        if (! $s || ! $token || $s->status === 'ended') {
            return;
        }
        $exp = null;
        try {
            $exp = $expires ? Carbon::parse($expires)->toDateString() : null;
        } catch (\Throwable) { /* bentuk tanggal tidak dikenali */ }
        $s->update(['auto_charge' => true, 'card_provider' => $p->provider, 'card_token' => $token, 'card_label' => $label ? Str::limit($label, 55, '') : 'kartu tersimpan', 'card_expires_on' => $exp, 'card_limit' => $p->amount, 'card_agreed_at' => now(), 'charge_tries' => 0, 'charge_at' => null, 'charge_error' => null]);
        // Satu tagihan cukup menyimpan kartu sekali, walau kabarnya datang berulang.
        $p->update(['save_for' => null]);
    }

    public static function forget(Subscription $s): void
    {
        $s->update(['auto_charge' => false, 'card_provider' => null, 'card_token' => null, 'card_label' => null, 'card_expires_on' => null, 'card_limit' => null, 'charge_tries' => 0, 'charge_at' => null, 'charge_error' => null]);
    }

    /** Bisa didebit bila disetujui, kartunya masih berlaku, dan jumlahnya tidak melebihi yang disetujui. */
    public static function usable(Subscription $s, float $amount): bool
    {
        return $s->auto_charge && $s->card_token && isset(self::providers()[$s->card_provider]) && $amount > 0 && $amount <= $s->card_limit + 0.5 && (! $s->card_expires_on || ! $s->card_expires_on->isPast());
    }

    /** @return string lunas|menunggu|gagal */
    public static function charge(Order $o, Subscription $s): string
    {
        $o->refresh();
        if ($o->payment_status === 'paid') {
            return 'lunas';
        }
        // Kabar yang belum jelas diperiksa dulu. Mendebit lagi bisa menagih dua kali.
        $open = $o->payments()->where('method', 'debit otomatis')->where('status', 'pending')->latest('id')->first();
        if ($open) {
            return self::settleOpen($open, $s);
        }
        $p = Payment::create(['order_id' => $o->id, 'provider' => $s->card_provider, 'amount' => $o->total, 'method' => 'debit otomatis', 'reference' => $o->number.'-A'.Str::upper(Str::random(5)), 'expires_at' => now()->addDay(), 'is_simulated' => $s->card_provider === 'demo']);
        try {
            [$state, $why] = match ($s->card_provider) {
                'midtrans' => self::midtrans($p, $s), 'xendit' => self::xendit($p, $s), default => $s->card_token === 'demo-tolak' ? ['gagal', 'Kartu ditolak (simulasi)'] : ['lunas', null],
            };
        } catch (ConnectionException $e) {
            report($e);
            [$state, $why] = ['menunggu', 'Penyedia pembayaran belum menjawab'];
        }

        return self::apply($p, $s, $state, $why);
    }

    private static function apply(Payment $p, Subscription $s, string $state, ?string $why): string
    {
        if ($state === 'lunas') {
            Payments::settle($p, 'debit otomatis');
            $s->update(['charge_tries' => 0, 'charge_at' => null, 'charge_error' => null]);
        } elseif ($state === 'gagal') {
            $p->update(['status' => 'failed']);
            $s->update(['charge_error' => Str::limit((string) $why, 190, '')]);
        } else {
            $s->update(['charge_at' => now()->addMinutes(30), 'charge_error' => $why]);
        }

        return $state;
    }

    private static function midtransHost(): string
    {
        return Tenant::setting('payment.midtrans_production', false) ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';
    }

    private static function midtransState(array $x): array
    {
        $t = $x['transaction_status'] ?? '';
        if (in_array($t, ['capture', 'settlement'], true) && ($x['fraud_status'] ?? 'accept') === 'accept') {
            return ['lunas', null];
        }
        if ($t === 'pending' || $t === 'authorize' || ($t === 'capture' && ($x['fraud_status'] ?? '') === 'challenge')) {
            return ['menunggu', 'Midtrans masih memeriksa transaksi ini'];
        }

        return ['gagal', $x['channel_response_message'] ?? $x['status_message'] ?? 'Ditolak Midtrans'];
    }

    private static function midtrans(Payment $p, Subscription $s): array
    {
        $r = Http::timeout(40)->withBasicAuth((string) Tenant::secret('midtrans.server_key'), '')->acceptJson()->post(self::midtransHost().'/v2/charge', [
            'payment_type' => 'credit_card', 'credit_card' => ['token_id' => $s->card_token, 'initiated_by' => 'merchant'],
            'transaction_details' => ['order_id' => $p->reference, 'gross_amount' => (int) round($p->amount)],
        ]);
        $p->update(['external_id' => $r->json('transaction_id'), 'is_simulated' => ! Tenant::setting('payment.midtrans_production', false)]);

        return $r->serverError() ? ['menunggu', 'Midtrans sedang bermasalah'] : self::midtransState((array) $r->json());
    }

    private static function xenditState(array $x): array
    {
        return match ($x['status'] ?? '') {
            'SUCCEEDED' => ['lunas', null], 'FAILED', 'CANCELED', 'EXPIRED', '' => ['gagal', $x['failure_code'] ?? $x['message'] ?? 'Ditolak Xendit'], 'REQUIRES_ACTION' => ['gagal', 'Bank meminta pemilik kartu menyetujui sendiri'], default => ['menunggu', 'Xendit masih memproses'],
        };
    }

    private static function xendit(Payment $p, Subscription $s): array
    {
        $r = Http::timeout(40)->withBasicAuth((string) Tenant::secret('xendit.secret_key'), '')->withHeaders(['api-version' => '2024-11-11'])->post('https://api.xendit.co/v3/payment_requests', [
            'reference_id' => $p->reference, 'payment_token_id' => $s->card_token, 'type' => 'PAY', 'country' => 'ID', 'currency' => 'IDR', 'request_amount' => (int) round($p->amount), 'capture_method' => 'AUTOMATIC', 'description' => Str::limit($s->name, 200, ''),
            'channel_properties' => ['card_on_file_type' => 'RECURRING', 'transaction_sequence' => 'SUBSEQUENT', 'success_return_url' => $p->order->url(), 'failure_return_url' => $p->order->url()],
        ]);
        $p->update(['external_id' => $r->json('payment_request_id'), 'is_simulated' => str_contains((string) Tenant::secret('xendit.secret_key'), '_development_')]);

        return $r->serverError() ? ['menunggu', 'Xendit sedang bermasalah'] : self::xenditState($r->failed() ? ['status' => '', 'message' => $r->json('message')] : (array) $r->json());
    }

    private static function settleOpen(Payment $p, Subscription $s): string
    {
        try {
            if ($p->provider === 'midtrans') {
                $r = Http::timeout(30)->withBasicAuth((string) Tenant::secret('midtrans.server_key'), '')->acceptJson()->get(self::midtransHost().'/v2/'.$p->reference.'/status');
                // 404 berarti permintaan dulu tidak pernah sampai.
                [$state, $why] = $r->json('status_code') === '404' || $r->status() === 404 ? ['gagal', 'Permintaan tidak sampai ke Midtrans'] : ($r->successful() ? self::midtransState((array) $r->json()) : ['menunggu', null]);
            } elseif ($p->provider === 'xendit' && $p->external_id) {
                $r = Http::timeout(30)->withBasicAuth((string) Tenant::secret('xendit.secret_key'), '')->withHeaders(['api-version' => '2024-11-11'])->get('https://api.xendit.co/v3/payment_requests/'.$p->external_id);
                [$state, $why] = $r->successful() ? self::xenditState((array) $r->json()) : ['menunggu', null];
            } else {
                // Tanpa nomor transaksi, hasilnya hanya bisa dipastikan orang di dasbor penyedia.
                [$state, $why] = $p->created_at->lt(now()->subDay()) ? ['gagal', 'Hasil debit tidak jelas, periksa di dasbor penyedia'] : ['menunggu', null];
            }
        } catch (ConnectionException) {
            [$state, $why] = ['menunggu', null];
        }

        return self::apply($p, $s, $state, $why);
    }

    /** Tagihan baru, atau percobaan ulang yang sudah waktunya. */
    public static function collect(Order $o, Subscription $s): void
    {
        $state = self::charge($o, $s);
        $s->refresh();
        if ($state === 'lunas') {
            self::say($o, 'Tagihan '.$s->name.' '.$o->number.' sebesar '.rupiah($o->total).' sudah dibayar otomatis dengan '.$s->card_label.".\n\nRincian dan cara menghentikan debit otomatis:\n".$o->url());

            return;
        }
        if ($state === 'menunggu') {
            return;
        }
        $n = $s->charge_tries;
        if (isset(self::WAIT[$n])) {
            $s->update(['charge_tries' => $n + 1, 'charge_at' => now()->addDays(self::WAIT[$n])]);
            $n === 0 && self::say($o, 'Pembayaran otomatis '.$s->name.' '.$o->number.' sebesar '.rupiah($o->total).' belum berhasil dengan '.$s->card_label.'. Kami coba lagi '.now(tz())->addDays(self::WAIT[$n])->locale('id')->translatedFormat('j F').". Anda juga bisa membayar sendiri di sini:\n".$o->url());

            return;
        }
        $why = $s->charge_error;
        self::forget($s);
        self::say($o, 'Kartu Anda tidak bisa dipakai untuk '.$s->name.'. Debit otomatis kami matikan. Silakan bayar tagihan '.$o->number.' sebesar '.rupiah($o->total)." di sini:\n".$o->url());
        Notifier::managers('Debit otomatis '.$s->name.' gagal', $o->contact?->name.': '.$why.'. Tagihan '.$o->number.' perlu dibayar sendiri oleh pelanggan.', route('orders.show', $o));
    }

    public static function retry(): int
    {
        $n = 0;
        foreach (Subscription::where('auto_charge', true)->whereNotNull('charge_at')->where('charge_at', '<=', now())->limit(30)->get() as $s) {
            // Hanya satu cron yang boleh mendebit.
            if (! Subscription::whereKey($s->id)->where('charge_at', $s->charge_at)->update(['charge_at' => null])) {
                continue;
            }
            // Hanya tagihan terakhir. Tagihan lama yang terbit sebelum kartu disimpan tidak ikut didebit.
            $o = $s->orders()->latest('id')->first();
            if (! $o || $o->payment_status !== 'unpaid' || $o->status === 'cancelled' || ! self::usable($s, $o->total)) {
                $s->update(['charge_tries' => 0]);

                continue;
            }
            self::collect($o, $s->refresh());
            $n++;
        }

        return $n;
    }

    /** Beri tahu sehari sebelum kartu didebit. */
    public static function remind(): int
    {
        $day = now(tz())->addDay()->toDateString();
        $n = 0;
        foreach (Subscription::where('auto_charge', true)->where('status', 'active')->whereDate('next_on', $day)->where(fn ($q) => $q->whereNull('reminded_for')->orWhereDate('reminded_for', '!=', $day))->with('contact')->limit(50)->get() as $s) {
            $s->update(['reminded_for' => $day]);
            $last = $s->orders()->latest('id')->first();
            self::usable($s, $s->amount) && $s->contact && self::tell($s->contact, 'Besok '.$s->card_label.' Anda akan didebit '.rupiah($s->amount).' untuk '.$s->name.'.'.($last ? "\n\nUntuk menghentikannya, buka:\n".$last->url() : ''));
            $n++;
        }

        return $n;
    }

    private static function say(Order $o, string $text): void
    {
        $c = $o->contact ? self::tell($o->contact, $text) : null;
        $c && ! $o->conversation_id && $o->update(['conversation_id' => $c->id]);
        if (! $c) {
            Notifier::managers('Kabar tagihan '.$o->number.' belum terkirim', ($o->contact?->name ?? 'Pelanggan').' belum punya kanal chat.', route('orders.show', $o));
        }
    }

    private static function tell(\App\Models\Contact $k, string $text): ?\App\Models\Conversation
    {
        if (! $ch = Actions::defaultChannel($k)) {
            return null;
        }
        $c = Outbound::conversationFor($k, $ch);
        Outbound::send($c, ['body' => $text], ['sender_type' => 'bot']);

        return $c;
    }
}
