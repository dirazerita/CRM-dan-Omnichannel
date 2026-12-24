<?php

namespace App\Integrations;

use App\Models\AppInstall;
use App\Support\SafeHttp;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Mengirim pesanan lunas sebagai faktur penjualan ke Accurate Online dan Mekari Jurnal. */
class Accounting
{
    /**
     * Satu faktur berisi satu baris dengan jumlah yang benar-benar dibayar, supaya totalnya pasti sama.
     * Rincian barangnya ditulis di keterangan.
     */
    public static function accurate(AppInstall $a, array $o): Response
    {
        $call = function (string $url, array $d) use ($a) {
            $at = now('Asia/Jakarta')->format('d/m/Y H:i:s');

            return SafeHttp::to($url)->withToken((string) $a->value('token'))->withHeaders(['X-Api-Timestamp' => $at, 'X-Api-Signature' => base64_encode(hash_hmac('sha256', $at, (string) $a->value('secret'), true))])->acceptJson()->asForm()->post($url, $d);
        };
        $key = 'accurate-host:'.$a->id.':'.sha1((string) $a->value('token'));
        $host = Cache::get($key);
        if (! $host) {
            $r = $call('https://account.accurate.id/api/api-token.do', []);
            $host = $r->json('d.database.host');
            if (! is_string($host) || ! preg_match('~^https://[a-z0-9.-]+\.accurate\.id$~', rtrim($host, '/'))) {
                throw new RuntimeException('Accurate tidak memberi alamat database. '.self::why($r));
            }
            Cache::put($key, $host = rtrim($host, '/'), now()->addDay());
        }
        $r = $call($host.'/accurate/api/sales-invoice/save.do', ['customerNo' => (string) $a->value('customer'), 'transDate' => now('Asia/Jakarta')->format('d/m/Y'), 'description' => self::memo($o), 'detailItem[0].itemNo' => (string) $a->value('item'), 'detailItem[0].quantity' => 1, 'detailItem[0].unitPrice' => $o['total'], 'detailItem[0].detailName' => 'Pesanan '.$o['number']]);
        // Accurate menjawab kode 200 juga saat menolak; hasilnya ada di kolom s.
        if ($r->status() === 308) {
            Cache::forget($key);
            throw new RuntimeException('Alamat database Accurate berpindah. Kiriman berikutnya memakai alamat baru.');
        }
        if ($r->successful() && $r->json('s') !== true) {
            throw new RuntimeException('Accurate menolak faktur. '.self::why($r));
        }

        return $r;
    }

    public static function jurnal(AppInstall $a, array $o): Response
    {
        $path = '/public/jurnal/api/v1/sales_invoices';
        $date = gmdate('D, d M Y H:i:s').' GMT';
        $sign = base64_encode(hash_hmac('sha256', "date: {$date}\nPOST {$path} HTTP/1.1", (string) $a->value('secret'), true));
        $r = Http::timeout(20)->connectTimeout(8)->acceptJson()->withHeaders(['Date' => $date, 'Authorization' => 'hmac username="'.$a->value('client').'", algorithm="hmac-sha256", headers="date request-line", signature="'.$sign.'"'])
            ->post('https://api.mekari.com'.$path, ['sales_invoice' => ['transaction_date' => now('Asia/Jakarta')->toDateString(), 'due_date' => now('Asia/Jakarta')->toDateString(), 'person_name' => (string) $a->value('customer'), 'reference_no' => $o['number'], 'memo' => self::memo($o), 'transaction_lines_attributes' => [['product_name' => (string) $a->value('item'), 'description' => 'Pesanan '.$o['number'], 'quantity' => 1, 'rate' => $o['total']]]]]);
        if ($r->failed()) {
            throw new RuntimeException('Jurnal menolak faktur. '.self::why($r));
        }

        return $r;
    }

    private static function memo(array $o): string
    {
        return mb_substr($o['number'].': '.collect($o['items'])->map(fn ($i) => $i['qty'].' x '.$i['name'])->join(', '), 0, 480);
    }

    private static function why(Response $r): string
    {
        $m = $r->json('d') ?? $r->json('error_full_messages') ?? $r->json('errors') ?? $r->json('message') ?? 'Kode '.$r->status();

        return mb_substr(is_array($m) ? collect($m)->flatten()->filter(fn ($x) => is_scalar($x))->join(' ') : (string) $m, 0, 300);
    }
}
