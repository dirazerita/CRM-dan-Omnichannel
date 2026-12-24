<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Order;
use App\Models\Payment;
use App\Support\Tenant;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/** Pembayaran lewat Midtrans, Xendit, transfer manual, atau simulasi. */
class Payments
{
    public static function methods(): array
    {
        $out = [];
        if (Tenant::secret('midtrans.server_key')) {
            $out['midtrans'] = 'Midtrans';
        }
        if (Tenant::secret('xendit.secret_key')) {
            $out['xendit'] = 'Xendit';
        }
        if (Tenant::setting('store.bank_accounts')) {
            $out['manual'] = 'Transfer manual';
        }
        // Simulasi hanya ada di ruang kerja contoh, supaya pesanan asli tidak bisa lunas tanpa uang.
        if (Tenant::get()?->is_demo) {
            $out['demo'] = 'Bayar simulasi (demo)';
        }

        return $out;
    }

    public static function start(Order|Booking $for, string $provider, ?float $amount = null, ?int $saveFor = null): Payment
    {
        abort_unless(isset(self::methods()[$provider]), 422, 'Metode bayar tidak tersedia.');
        $isOrder = $for instanceof Order;
        $amount ??= $isOrder ? $for->total : (float) $for->service->deposit;
        // Pakai lagi tagihan yang masih berlaku supaya pelanggan tidak membayar dua kali.
        $old = Payment::where($isOrder ? 'order_id' : 'booking_id', $for->id)->where('provider', $provider)->where('status', 'pending')->where('amount', $amount)->where('save_for', $saveFor)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()->addMinutes(10)))->latest('id')->first();
        if ($old && ($old->url || $provider === 'manual')) {
            return $old;
        }
        $p = Payment::create(['order_id' => $isOrder ? $for->id : null, 'booking_id' => $isOrder ? null : $for->id, 'provider' => $provider, 'amount' => $amount, 'reference' => ($isOrder ? $for->number : 'BK-'.$for->id).'-'.Str::upper(Str::random(4)), 'expires_at' => now()->addDay(), 'is_simulated' => $provider === 'demo', 'save_for' => $saveFor]);
        try {
            match ($provider) {
                'midtrans' => self::midtrans($p, $for),
                'xendit' => self::xendit($p, $for),
                'demo' => $p->update(['url' => route('public.pay.demo', $p->reference)]),
                default => null,
            };
        } catch (\Throwable $e) {
            $p->update(['status' => 'failed']);
            throw $e;
        }

        return $p;
    }

    private static function midtrans(Payment $p, Order|Booking $for): void
    {
        $prod = (bool) Tenant::setting('payment.midtrans_production', false);
        $r = Http::timeout(25)->withBasicAuth(Tenant::secret('midtrans.server_key'), '')->acceptJson()->post($prod ? 'https://app.midtrans.com/snap/v1/transactions' : 'https://app.sandbox.midtrans.com/snap/v1/transactions', [
            'transaction_details' => ['order_id' => $p->reference, 'gross_amount' => (int) round($p->amount)],
            'customer_details' => array_filter(['first_name' => $for->contact?->name, 'email' => $for->contact?->email, 'phone' => $for->contact?->phone]),
            'expiry' => ['duration' => 1, 'unit' => 'day'],
        ] + ($p->save_for ? ['enabled_payments' => ['credit_card'], 'credit_card' => ['secure' => true, 'save_card' => true], 'user_id' => 'w'.$p->workspace_id.'c'.$for->contact_id] : []));
        if (! $r->json('redirect_url')) {
            throw new RuntimeException('Midtrans menolak: '.Str::limit(implode(', ', (array) $r->json('error_messages')) ?: 'kode '.$r->status(), 200));
        }
        $p->update(['url' => $r->json('redirect_url'), 'external_id' => $r->json('token'), 'is_simulated' => ! $prod]);
    }

    private static function xendit(Payment $p, Order|Booking $for): void
    {
        $back = $for instanceof Order ? $for->url() : route('public.booking.show', $for->token);
        $r = Http::timeout(25)->withBasicAuth(Tenant::secret('xendit.secret_key'), '')->post('https://api.xendit.co/sessions', [
            'reference_id' => $p->reference, 'session_type' => 'PAY', 'mode' => 'PAYMENT_LINK', 'amount' => (int) round($p->amount), 'currency' => 'IDR', 'country' => 'ID',
            'customer' => ['reference_id' => 'c-'.$for->contact_id.'-'.$p->id, 'type' => 'INDIVIDUAL', 'individual_detail' => ['given_names' => $for->contact?->name ?? 'Pelanggan']] + array_filter(['email' => $for->contact?->email, 'mobile_number' => $for->contact?->phone ? '+'.$for->contact->phone : null]),
            'success_return_url' => $back, 'cancel_return_url' => $back,
        ] + ($p->save_for ? ['allow_save_payment_method' => 'FORCED', 'allowed_payment_channels' => ['CARDS']] : []));
        if (! $r->json('payment_link_url')) {
            throw new RuntimeException('Xendit menolak: '.Str::limit((string) ($r->json('message') ?? 'kode '.$r->status()), 200));
        }
        $p->update(['url' => $r->json('payment_link_url'), 'external_id' => $r->json('payment_session_id'), 'is_simulated' => str_contains((string) Tenant::secret('xendit.secret_key'), '_development_')]);
    }

    public static function settle(Payment $p, ?string $method = null, ?int $verifiedBy = null): void
    {
        // Hanya satu kali, walau notifikasi datang berulang.
        if (! Payment::where('id', $p->id)->where('status', '!=', 'paid')->update(['status' => 'paid', 'paid_at' => now(), 'method' => $method ?? $p->method, 'verified_by' => $verifiedBy])) {
            return;
        }
        $p->refresh();
        if ($p->order) {
            Orders::markPaid($p->order, $p);
        }
        if ($p->booking) {
            $p->booking->update(['status' => 'confirmed']);
        }
    }

    public static function midtransNotice(array $n): string
    {
        $p = Payment::withoutGlobalScope('workspace')->where('reference', (string) ($n['order_id'] ?? ''))->where('provider', 'midtrans')->first();
        if (! $p) {
            return 'tidak dikenal';
        }

        return Tenant::run($p->workspace_id, function () use ($p, $n) {
            $sig = hash('sha512', ($n['order_id'] ?? '').($n['status_code'] ?? '').($n['gross_amount'] ?? '').Tenant::secret('midtrans.server_key'));
            abort_unless(hash_equals($sig, (string) ($n['signature_key'] ?? '')), 403);
            $status = $n['transaction_status'] ?? '';
            if (in_array($status, ['settlement', 'capture'], true) && ($n['fraud_status'] ?? 'accept') === 'accept') {
                abort_unless(abs((float) $n['gross_amount'] - $p->amount) < 1, 422);
                AutoCharge::remember($p, isset($n['saved_token_id']) ? (string) $n['saved_token_id'] : null, isset($n['masked_card']) ? 'kartu berakhiran '.substr((string) $n['masked_card'], -4) : null, $n['saved_token_id_expired_at'] ?? null);
                self::settle($p, $n['payment_type'] ?? null);
            } elseif (in_array($status, ['deny', 'cancel', 'expire', 'failure'], true) && $p->status === 'pending') {
                $p->update(['status' => $status === 'expire' ? 'expired' : 'failed']);
            }

            return 'ok';
        });
    }

    public static function xenditNotice(array $n, ?string $token): string
    {
        $d = $n['data'] ?? $n;
        $p = Payment::withoutGlobalScope('workspace')->where('reference', (string) ($d['reference_id'] ?? $d['external_id'] ?? ''))->where('provider', 'xendit')->first();
        if (! $p) {
            return 'tidak dikenal';
        }

        return Tenant::run($p->workspace_id, function () use ($p, $n, $d, $token) {
            $mine = (string) Tenant::secret('xendit.callback_token');
            abort_unless($mine !== '' && hash_equals($mine, (string) $token), 403);
            $event = $n['event'] ?? $d['status'] ?? '';
            if (in_array($event, ['payment_session.completed', 'payment.capture', 'PAID', 'SETTLED'], true)) {
                abort_unless(abs((float) ($d['amount'] ?? $d['request_amount'] ?? $d['paid_amount'] ?? 0) - $p->amount) < 1, 422);
                AutoCharge::remember($p, $d['payment_token_id'] ?? $d['latest_payment_token_id'] ?? null, null, null);
                self::settle($p, $d['payment_method'] ?? null);
            } elseif (in_array($event, ['payment_session.expired', 'EXPIRED', 'payment.failure'], true) && $p->status === 'pending' && ! ($event === 'payment.failure' && $p->url)) {
                // Di halaman bayar, kartu yang ditolak masih bisa dicoba lagi, jadi tagihannya tetap terbuka.
                $p->update(['status' => $event === 'payment.failure' ? 'failed' : 'expired']);
            }

            return 'ok';
        });
    }
}
