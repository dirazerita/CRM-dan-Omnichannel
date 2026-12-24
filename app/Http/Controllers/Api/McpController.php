<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Server MCP (JSON-RPC lewat HTTP) supaya asisten AI bisa membaca dan mengisi CRM dengan token API. */
class McpController extends Controller
{
    /** nama => [keterangan, properti, wajib, menulis, metode ApiController] */
    private function tools(): array
    {
        $s = fn ($d) => ['type' => 'string', 'description' => $d];
        $n = fn ($d) => ['type' => 'number', 'description' => $d];

        return [
            'cari_kontak' => ['Cari kontak berdasarkan nama, nomor HP, atau email.', ['q' => $s('Kata kunci')], ['q'], false, 'contacts'],
            'simpan_kontak' => ['Tambah kontak, atau perbarui bila nomor atau emailnya sudah ada.', ['name' => $s('Nama'), 'phone' => $s('Nomor HP'), 'email' => $s('Email'), 'city' => $s('Kota')], ['name'], true, 'storeContact'],
            'daftar_percakapan' => ['Daftar percakapan terbaru.', ['status' => ['type' => 'string', 'enum' => ['open', 'snoozed', 'resolved'], 'description' => 'Status']], [], false, 'conversations'],
            'baca_percakapan' => ['Baca isi pesan satu percakapan.', ['conversation' => $n('ID percakapan')], ['conversation'], false, 'messages'],
            'balas_percakapan' => ['Kirim balasan ke pelanggan di percakapan ini.', ['conversation' => $n('ID percakapan'), 'body' => $s('Isi balasan')], ['conversation', 'body'], true, 'reply'],
            'daftar_deal' => ['Daftar deal penjualan.', ['status' => ['type' => 'string', 'enum' => ['open', 'won', 'lost'], 'description' => 'Status']], [], false, 'deals'],
            'buat_deal' => ['Buat deal baru.', ['title' => $s('Judul'), 'value' => $n('Nilai rupiah'), 'contact_id' => $n('ID kontak')], ['title'], true, 'storeDeal'],
            'daftar_tiket' => ['Daftar tiket layanan.', ['status' => $s('open, progress, waiting, resolved, atau closed')], [], false, 'tickets'],
            'buat_tiket' => ['Buat tiket layanan.', ['subject' => $s('Judul'), 'description' => $s('Keterangan'), 'priority' => ['type' => 'string', 'enum' => ['low', 'normal', 'high', 'urgent'], 'description' => 'Prioritas'], 'contact_id' => $n('ID kontak')], ['subject'], true, 'storeTicket'],
            'cari_produk' => ['Cari produk, harga, dan stok.', ['q' => $s('Nama produk')], [], false, 'products'],
            'daftar_pesanan' => ['Daftar pesanan toko.', ['status' => $s('new, processing, shipped, completed, atau cancelled')], [], false, 'orders'],
        ];
    }

    public function __invoke(Request $r)
    {
        $id = $r->input('id');
        $ok = fn ($res) => response()->json(['jsonrpc' => '2.0', 'id' => $id, 'result' => $res]);
        $bad = fn ($code, $m) => response()->json(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $m]]);
        $write = (bool) $r->attributes->get('can_write');

        switch ($r->input('method')) {
            case 'initialize':
                return $ok(['protocolVersion' => '2025-06-18', 'capabilities' => ['tools' => (object) []], 'serverInfo' => ['name' => config('app.name'), 'version' => config('omni.app_version')]]);
            case 'ping':
                return $ok((object) []);
            case 'tools/list':
                return $ok(['tools' => collect($this->tools())->filter(fn ($t) => $write || ! $t[3])->map(fn ($t, $k) => ['name' => $k, 'description' => $t[0], 'inputSchema' => ['type' => 'object', 'properties' => (object) $t[1], 'required' => $t[2]], 'annotations' => ['readOnlyHint' => ! $t[3]]])->values()]);
            case 'tools/call':
                $t = $this->tools()[$r->input('params.name')] ?? null;
                if (! $t || ($t[3] && ! $write)) {
                    return $bad(-32602, 'Alat tidak dikenal atau token hanya bisa membaca.');
                }
                $args = array_intersect_key((array) $r->input('params.arguments', []), $t[1]);
                try {
                    Validator::make($args, array_fill_keys($t[2], 'required'))->validate();
                    $sub = Request::create('/', $t[3] ? 'POST' : 'GET', $args);
                    $sub->setUserResolver(fn () => $r->user());
                    app()->instance('request', $sub);
                    $api = app(ApiController::class);
                    $out = isset($args['conversation']) ? $api->{$t[4]}($sub, (int) $args['conversation']) : $api->{$t[4]}($sub);
                    $data = $out instanceof \Illuminate\Http\JsonResponse ? $out->getData(true) : $out;

                    return $ok(['content' => [['type' => 'text', 'text' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]], 'isError' => false]);
                } catch (\Illuminate\Validation\ValidationException|HttpExceptionInterface|\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
                    return $ok(['content' => [['type' => 'text', 'text' => 'Gagal: '.($e->getMessage() ?: 'data tidak ditemukan')]], 'isError' => true]);
                }
            default:
                // Notifikasi tidak dijawab.
                return $id === null ? response('', 202) : $bad(-32601, 'Metode tidak didukung.');
        }
    }
}
