<?php

namespace App\Integrations;

use App\Models\AppInstall;
use App\Models\Channel;
use App\Models\Contact;
use App\Services\EventBus;
use App\Services\Notifier;
use App\Services\Timelines;
use App\Services\Visitors;
use App\Support\Phone;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/** Menerima lead dan pesanan dari aplikasi lain yang dipasang di Toko aplikasi. */
class Receiver
{
    private static function sign(AppInstall $a): string
    {
        return substr(hash_hmac('sha256', 'webhook-aplikasi:'.$a->app.':'.$a->workspace_id.':'.$a->id, config('app.key')), 0, 40);
    }

    /** Alamatnya rahasia dan berganti bila aplikasi dilepas lalu dipasang lagi. */
    public static function url(AppInstall $a): string
    {
        return url('/webhook-aplikasi/'.$a->app.'/'.$a->id.'-'.self::sign($a));
    }

    public static function verifyToken(AppInstall $a): string
    {
        return substr(hash_hmac('sha256', 'verifikasi:'.$a->id, config('app.key')), 0, 24);
    }

    public static function resolve(string $app, string $token): ?AppInstall
    {
        [$id, $sig] = array_pad(explode('-', $token, 2), 2, '');
        $a = ctype_digit($id) ? AppInstall::withoutGlobalScope('workspace')->where('app', $app)->find((int) $id) : null;

        return $a && (Catalog::get($app)['kind'] ?? '') === 'in' && hash_equals(self::sign($a), $sig) ? $a : null;
    }

    /** Tanda tangan dihitung dari isi mentah, tepat seperti yang dikirim. */
    public static function verify(AppInstall $a, Request $r): bool
    {
        $raw = $r->getContent();
        $key = (string) $a->value('secret');
        $head = fn (string $k) => (string) $r->header($k);

        return match ($a->app) {
            'typeform' => $key !== '' && hash_equals('sha256='.base64_encode(hash_hmac('sha256', $raw, $key, true)), $head('Typeform-Signature')),
            'tally' => $key !== '' && hash_equals(base64_encode(hash_hmac('sha256', $raw, $key, true)), $head('Tally-Signature')),
            'scalev' => $key !== '' && hash_equals(base64_encode(hash_hmac('sha256', $raw, $key, true)), $head('X-Scalev-Hmac-Sha256')),
            'meta_leads' => $key !== '' && hash_equals('sha256='.hash_hmac('sha256', $raw, $key), $head('X-Hub-Signature-256')),
            'calendly' => $key !== '' && self::calendly($head('Calendly-Webhook-Signature'), $raw, $key),
            'lynkid' => $key !== '' && self::lynk($r->all(), $key, $head('X-Lynk-Signature')),
            // Layanan ini tidak menandatangani kirimannya, jadi alamat rahasia yang menjadi kuncinya.
            'mayar', 'jotform', 'google_forms' => true,
            default => false,
        };
    }

    private static function calendly(string $h, string $raw, string $key): bool
    {
        return preg_match('/t=(\d+),v1=([0-9a-f]{64})/', $h, $m) && abs(time() - (int) $m[1]) <= 300 && hash_equals(hash_hmac('sha256', $m[1].'.'.$raw, $key), $m[2]);
    }

    private static function lynk(array $d, string $key, string $sig): bool
    {
        $m = data_get($d, 'data.message_data', []);
        $id = (string) (data_get($d, 'data.message_id') ?? data_get($d, 'message_id') ?? $m['message_id'] ?? '');
        $sum = data_get($m, 'totals.grandTotal');

        return is_scalar($sum) && $id !== '' && hash_equals(hash('sha256', $sum.($m['refId'] ?? '').$id.$key), strtolower($sig));
    }

    /** @return int jumlah lead atau pesanan yang dicatat */
    public static function handle(AppInstall $a, array $d): int
    {
        try {
            $n = match ($a->app) {
                'meta_leads' => self::meta($d, (string) $a->value('token'), $a->id),
                'scalev' => self::order($a, self::scalev($d)), 'lynkid' => self::order($a, self::lynkOrder($d)), 'mayar' => self::order($a, self::mayar($d)),
                default => self::form($a, $d),
            };
            $a->update(['runs' => $a->runs + $n, 'last_run_at' => now(), 'last_error' => null]);

            return $n;
        } catch (\Throwable $e) {
            report($e);
            $a->update(['last_run_at' => now(), 'last_error' => mb_substr(str_replace(array_filter(array_map('strval', array_values($a->secrets ?? [])), fn ($x) => strlen($x) > 5), '***', $e->getMessage()), 0, 480)]);

            return 0;
        }
    }

    // ------------------------------------------------------------------ pesanan

    private static function order(AppInstall $a, ?array $x): int
    {
        if (! $x) {
            return 0;
        }
        Shops::import($a, $x + ['shipping' => 0, 'address' => '', 'city' => null, 'awb' => null, 'courier' => null, 'email' => null, 'phone' => null]);

        return 1;
    }

    private static function scalev(array $d): ?array
    {
        $o = $d['data'] ?? [];
        if (! str_starts_with((string) ($d['event'] ?? ''), 'order.') || ($d['event'] ?? '') === 'order.deleted' || ! empty($o['is_probably_spam']) || empty($o['order_id'])) {
            return null;
        }
        $t = $o['destination_address'] ?? [];
        $ship = max(0, (float) ($o['shipping_cost'] ?? 0) - (float) ($o['shipping_discount'] ?? 0));
        $items = array_map(fn ($i) => ['name' => (string) ($i['product_name'] ?? 'Barang'), 'sku' => ($i['variant_sku'] ?? null) ?: null, 'qty' => (float) ($i['quantity'] ?? 1), 'price' => (float) ($i['quantity'] ?? 1) > 0 ? (float) ($i['product_price'] ?? 0) / (float) ($i['quantity'] ?? 1) : 0], $o['orderlines'] ?? []);
        $sum = array_sum(array_map(fn ($i) => $i['qty'] * $i['price'], $items));

        return ['id' => (string) ($o['id'] ?? $o['order_id']), 'number' => (string) $o['order_id'], 'raw' => (string) ($o['status'] ?? ''), 'paid' => in_array($o['payment_status'] ?? '', ['paid', 'settled'], true),
            'status' => match ($o['status'] ?? '') { 'canceled', 'closed', 'rts' => 'cancelled', 'shipped' => 'shipped', 'completed' => 'completed', default => 'processing' },
            // gross_revenue adalah jumlah yang dibayar pembeli, termasuk ongkir dan kode unik.
            'total' => (float) ($o['gross_revenue'] ?? $sum + $ship), 'shipping' => $ship, 'name' => (string) ($t['name'] ?? ''), 'phone' => $t['phone'] ?? null, 'email' => $t['email'] ?? null, 'address' => trim(($t['address'] ?? '').' '.($t['subdistrict'] ?? '')), 'city' => $t['city'] ?? null,
            'awb' => ($o['shipment_receipt'] ?? null) ?: null, 'courier' => data_get($o, 'courier_service.courier.name'), 'items' => $items];
    }

    private static function lynkOrder(array $d): ?array
    {
        $m = data_get($d, 'data.message_data', []);
        if (($d['event'] ?? '') !== 'payment.received' || empty($m['refId']) || strtoupper((string) (data_get($d, 'data.message_action') ?? 'SUCCESS')) !== 'SUCCESS') {
            return null;
        }

        return ['id' => (string) $m['refId'], 'number' => (string) $m['refId'], 'raw' => 'lunas', 'paid' => true, 'status' => 'processing', 'total' => (float) data_get($m, 'totals.grandTotal'), 'shipping' => (float) data_get($m, 'totals.totalShipping', 0), 'name' => (string) data_get($m, 'customer.name'), 'phone' => data_get($m, 'customer.phone'), 'email' => data_get($m, 'customer.email'),
            'items' => array_map(fn ($i) => ['name' => (string) ($i['title'] ?? 'Produk'), 'sku' => null, 'qty' => (float) ($i['qty'] ?? 1), 'price' => (float) ($i['price'] ?? 0)], $m['items'] ?? [])];
    }

    private static function mayar(array $d): ?array
    {
        $o = $d['data'] ?? [];
        $ok = $o['status'] ?? null;
        $id = $o['transactionId'] ?? $o['id'] ?? null;
        if (($d['event'] ?? '') !== 'payment.received' || ! $id || ! ($ok === true || in_array(strtoupper((string) $ok), ['SUCCESS', 'PAID'], true))) {
            return null;
        }

        return ['id' => (string) $id, 'number' => Str::limit((string) $id, 40, ''), 'raw' => 'lunas', 'paid' => true, 'status' => 'processing', 'total' => (float) ($o['amount'] ?? 0), 'name' => (string) ($o['customerName'] ?? ''), 'phone' => $o['customerMobile'] ?? null, 'email' => $o['customerEmail'] ?? null,
            'items' => [['name' => (string) ($o['productName'] ?? 'Pembayaran Mayar'), 'sku' => null, 'qty' => 1, 'price' => (float) ($o['amount'] ?? 0)]]];
    }

    // ------------------------------------------------------------------ formulir dan janji temu

    private static function form(AppInstall $a, array $d): int
    {
        [$id, $title, $rows] = match ($a->app) {
            'typeform' => self::typeform($d['form_response'] ?? []), 'tally' => self::tally($d['data'] ?? []), 'jotform' => self::jotform($d),
            'calendly' => self::invitee($d), 'google_forms' => [(string) ($d['id'] ?? ''), (string) ($d['form'] ?? 'Google Forms'), collect((array) ($d['answers'] ?? []))->map(fn ($v, $k) => [(string) $k, self::flat($v), ''])->values()->all()],
        };

        return $rows ? (int) (bool) self::lead(Catalog::get($a->app)['name'], $title, $rows, $id !== '' ? $a->id.':'.$id : '') : 0;
    }

    /** Catat satu isian formulir: kontak, linimasa, pemberitahuan, lalu otomasi. @param list<array{0:string,1:string,2:string}> $rows label, isi, jenis */
    public static function lead(string $from, string $title, array $rows, string $once = '', array $referral = []): ?Contact
    {
        // Kiriman ulang dari layanan yang sama tidak dicatat dua kali.
        if ($once !== '' && ! Cache::add('lead-masuk:'.Tenant::id().':'.sha1($once), 1, now()->addDays(7))) {
            return null;
        }
        $rows = array_values(array_filter($rows, fn ($r) => trim($r[1]) !== ''));
        $pick = function (string $kind, string $label, ?callable $ok = null) use ($rows) {
            $hit = collect($rows)->first(fn ($r) => $r[2] === $kind && (! $ok || $ok($r[1]))) ?? collect($rows)->first(fn ($r) => preg_match($label, $r[0]) && (! $ok || $ok($r[1])));

            return $hit ? trim($hit[1]) : null;
        };
        $mail = $pick('email', '/e-?mail/i', fn ($v) => (bool) filter_var(trim($v), FILTER_VALIDATE_EMAIL));
        $phone = $pick('phone', '/telepon|phone|whats|\bhp\b|\bwa\b|ponsel|nomor/i', fn ($v) => (bool) Phone::normalize($v));
        $name = $pick('name', '/\bnama\b|\bname\b/i');
        $data = collect($rows)->mapWithKeys(fn ($r) => [Str::limit($r[0], 120, '') => Str::limit($r[1], 1500, '')])->all();
        $c = $phone || $mail ? Visitors::contact($name ? Str::limit($name, 140, '') : null, $phone, $mail, Str::limit(mb_strtolower($from), 50, '')) : null;
        if ($c) {
            Timelines::add($c, 'form', 'Mengisi '.$from.': '.$title, collect($data)->map(fn ($v, $k) => $k.': '.$v)->implode("\n"));
            if ($referral && empty($c->referral)) {
                $c->update(['referral' => $referral]);
            }
            $to = route('contacts.show', $c);
            $c->owner_id ? Notifier::send($c->owner_id, $from.': '.$title, $c->name, $to) : Notifier::managers($from.': '.$title, $c->name, $to);
        }
        EventBus::fire('form.submitted', ['contact' => $c, 'data' => $data + ['form' => $title, 'sumber' => $from]]);

        return $c;
    }

    private static function flat(mixed $v): string
    {
        return is_array($v) ? implode(', ', array_filter(array_map([self::class, 'flat'], array_values($v)), fn ($x) => $x !== '')) : (is_bool($v) ? ($v ? 'Ya' : 'Tidak') : trim((string) $v));
    }

    private static function typeform(array $f): array
    {
        $label = collect($f['definition']['fields'] ?? [])->pluck('title', 'id');
        $rows = array_map(function ($x) use ($label) {
            $t = $x['type'] ?? '';
            $v = match ($t) { 'choice' => $x['choice']['label'] ?? $x['choice']['other'] ?? '', 'choices' => ($x['choices']['labels'] ?? []) + (isset($x['choices']['other']) ? [999 => $x['choices']['other']] : []), default => $x[$t] ?? '' };

            return [(string) ($label[$x['field']['id'] ?? ''] ?? $t), self::flat($v), ['email' => 'email', 'phone_number' => 'phone'][$t] ?? ''];
        }, $f['answers'] ?? []);

        return [(string) ($f['token'] ?? ''), (string) ($f['definition']['title'] ?? 'Typeform'), $rows];
    }

    private static function tally(array $f): array
    {
        $rows = array_map(function ($x) {
            // Pilihan dikirim sebagai ID, jadi dicocokkan dengan tulisan pilihannya.
            $o = collect($x['options'] ?? [])->pluck('text', 'id');
            $v = $x['value'] ?? '';

            return [(string) ($x['label'] ?? $x['key'] ?? ''), self::flat($o->isNotEmpty() ? array_map(fn ($i) => is_scalar($i) ? $o[$i] ?? $i : $i, (array) $v) : $v), ['INPUT_EMAIL' => 'email', 'INPUT_PHONE_NUMBER' => 'phone'][$x['type'] ?? ''] ?? ''];
        }, $f['fields'] ?? []);

        return [(string) ($f['responseId'] ?? $f['submissionId'] ?? ''), (string) ($f['formName'] ?? 'Tally'), $rows];
    }

    private static function jotform(array $d): array
    {
        $raw = json_decode((string) ($d['rawRequest'] ?? ''), true) ?: [];
        $rows = [];
        foreach ($raw as $k => $v) {
            // Kolom pertanyaan selalu bernama q{nomor}_{nama}; sisanya data teknis Jotform.
            if (preg_match('/^q\d+_(.+)$/', (string) $k, $m)) {
                $n = Str::headline($m[1]);
                $full = is_array($v) && isset($v['area'], $v['phone']) ? $v['area'].$v['phone'] : (is_array($v) && isset($v['full']) ? $v['full'] : null);
                $rows[] = [$n, $full ?? (is_array($v) && isset($v['first']) ? trim($v['first'].' '.($v['last'] ?? '')) : self::flat($v)), is_array($v) && isset($v['first']) ? 'name' : ($full !== null ? 'phone' : '')];
            }
        }

        return [(string) ($d['submissionID'] ?? ''), (string) ($d['formTitle'] ?? 'Jotform'), $rows];
    }

    private static function invitee(array $d): array
    {
        $p = $d['payload'] ?? [];
        if (! in_array($d['event'] ?? '', ['invitee.created', 'invitee.canceled'], true)) {
            return ['', '', []];
        }
        $off = $d['event'] === 'invitee.canceled';
        $at = data_get($p, 'scheduled_event.start_time');
        $rows = [['Nama', (string) ($p['name'] ?? ''), 'name'], ['Email', (string) ($p['email'] ?? ''), 'email'], ['Telepon', (string) ($p['text_reminder_number'] ?? ''), 'phone'], ['Jadwal', $at ? waktu(\Illuminate\Support\Carbon::parse($at), 'j F Y H:i') : '', ''], ['Status', $off ? 'Dibatalkan' : 'Dijadwalkan', '']];
        foreach ($p['questions_and_answers'] ?? [] as $q) {
            $rows[] = [(string) ($q['question'] ?? 'Pertanyaan'), self::flat($q['answer'] ?? ''), ''];
        }

        return [($p['uri'] ?? '').$d['event'], (string) (data_get($p, 'scheduled_event.name') ?: 'Janji temu'), $rows];
    }

    // ------------------------------------------------------------------ iklan formulir Meta

    /** Notifikasi Meta hanya berisi ID, jadi isi lead diambil lewat Graph API. */
    public static function meta(array $d, string $token, int|string $scope): int
    {
        $n = 0;
        foreach ($d['entry'] ?? [] as $e) {
            foreach ($e['changes'] ?? [] as $ch) {
                $id = (string) data_get($ch, 'value.leadgen_id');
                if (($ch['field'] ?? '') !== 'leadgen' || ! ctype_digit($id)) {
                    continue;
                }
                $r = Http::withToken($token)->acceptJson()->timeout(20)->get('https://graph.facebook.com/'.config('omni.graph_version').'/'.$id, ['fields' => 'created_time,ad_id,ad_name,campaign_name,form_id,field_data']);
                if ($r->failed()) {
                    throw new RuntimeException('Meta menolak membaca lead: '.mb_substr((string) ($r->json('error.message') ?? $r->status()), 0, 250));
                }
                $rows = array_map(fn ($f) => [Str::headline((string) $f['name']), self::flat($f['values'] ?? ''), ['email' => 'email', 'phone_number' => 'phone', 'full_name' => 'name'][$f['name']] ?? ''], $r->json('field_data') ?? []);
                $ad = array_filter(['ad_id' => $r->json('ad_id'), 'headline' => $r->json('ad_name'), 'campaign' => $r->json('campaign_name'), 'type' => 'lead_ad']);
                $n += (int) (bool) self::lead('Iklan formulir Meta', (string) ($r->json('campaign_name') ?: $r->json('ad_name') ?: 'Formulir '.$r->json('form_id')), $rows, $scope.':'.$id, $ad);
            }
        }

        return $n;
    }

    /** Aplikasi Meta hanya punya satu alamat webhook halaman, jadi lead bisa ikut masuk lewat kanal Messenger. */
    public static function pageLeads(Channel $ch, array $d): int
    {
        return $ch->type === 'messenger' && collect($d['entry'] ?? [])->flatMap(fn ($e) => $e['changes'] ?? [])->contains('field', 'leadgen') ? self::meta($d, (string) $ch->cred('access_token'), 'kanal-'.$ch->id) : 0;
    }
}
