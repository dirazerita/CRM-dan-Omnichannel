<?php

namespace App\Ai;

use App\Models\AiChunk;
use App\Models\AiQuestion;
use App\Models\AiSource;
use App\Models\KbArticle;
use App\Support\SafeHttp;
use Illuminate\Support\Str;
use Smalot\PdfParser\Parser;

/** Basis pengetahuan: potong teks, simpan kata kunci, cari dengan BM25. Jalan di MySQL dan SQLite tanpa layanan lain. */
class Knowledge
{
    private const STOP = ['yang', 'dan', 'di', 'ke', 'dari', 'untuk', 'dengan', 'pada', 'adalah', 'itu', 'ini', 'ada', 'apa', 'apakah', 'bagaimana', 'gimana', 'saya', 'kami', 'kita', 'anda', 'kak', 'min', 'mau', 'bisa', 'dong', 'ya', 'yah', 'nya', 'sih', 'kok', 'atau', 'juga', 'akan', 'sudah', 'belum', 'tidak', 'ga', 'gak', 'nggak', 'jadi', 'kalau', 'kalo', 'the', 'a', 'is', 'halo', 'hai', 'tanya', 'tolong', 'mohon', 'permisi', 'aja', 'saja', 'lagi', 'buat', 'pak', 'bu', 'gan', 'sis'];

    private const SAME = ['ongkir' => 'kirim', 'ongkos' => 'kirim', 'pengiriman' => 'kirim', 'mengirim' => 'kirim', 'dikirim' => 'kirim', 'bayar' => 'bayar', 'pembayaran' => 'bayar', 'membayar' => 'bayar', 'dibayar' => 'bayar', 'tf' => 'bayar', 'transfer' => 'bayar', 'cod' => 'bayar',
        'retur' => 'kembali', 'pengembalian' => 'kembali', 'mengembalikan' => 'kembali', 'refund' => 'kembali', 'tukar' => 'kembali', 'penukaran' => 'kembali', 'buka' => 'jam', 'tutup' => 'jam', 'operasional' => 'jam', 'alamat' => 'lokasi', 'dimana' => 'lokasi', 'mana' => 'lokasi', 'harganya' => 'harga', 'berapa' => 'harga', 'biaya' => 'harga', 'garansinya' => 'garansi', 'pesan' => 'pesan', 'memesan' => 'pesan', 'pemesanan' => 'pesan', 'order' => 'pesan', 'beli' => 'pesan', 'membeli' => 'pesan', 'ukuran' => 'ukuran', 'size' => 'ukuran'];

    /** @return list<string> */
    public static function terms(string $text): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', Str::lower($text), -1, PREG_SPLIT_NO_EMPTY);
        $out = [];
        foreach ($words as $w) {
            if (in_array($w, self::STOP, true)) {
                continue;
            }
            $w = self::SAME[$w] ?? $w;
            if (mb_strlen($w) > 5) {
                $w = preg_replace('/(nya|kah|lah|mu|ku)$/u', '', $w);
                $w = self::SAME[$w] ?? $w;
            }
            if (mb_strlen($w) > 1) {
                $out[] = $w;
            }
        }

        return $out;
    }

    public static function index(string $type, int $id, string $title, string $text): int
    {
        self::forget($type, $id);
        $n = 0;
        foreach (self::split($text) as $chunk) {
            AiChunk::create(['source_type' => $type, 'source_id' => $id, 'title' => mb_substr($title, 0, 200), 'content' => $chunk, 'terms' => ' '.implode(' ', self::terms($title.' '.$title.' '.$chunk)).' ']);
            $n++;
        }

        return $n;
    }

    public static function forget(string $type, int $id): void
    {
        AiChunk::where('source_type', $type)->where('source_id', $id)->delete();
    }

    public static function indexArticle(KbArticle $a): void
    {
        $a->status === 'published' && ($a->use_for_ai ?? true) ? self::index('article', $a->id, $a->title, trim(strip_tags(Str::markdown($a->body)))) : self::forget('article', $a->id);
    }

    /** @return list<string> */
    public static function split(string $text, int $size = 900): array
    {
        $text = trim(preg_replace("/[ \t]+/", ' ', str_replace("\r", '', $text)));
        $parts = preg_split("/\n\s*\n/", $text, -1, PREG_SPLIT_NO_EMPTY);
        $out = [];
        $buf = '';
        foreach ($parts as $p) {
            $p = trim($p);
            while (mb_strlen($p) > $size) {
                $cut = mb_strrpos(mb_substr($p, 0, $size), '. ') ?: $size - 1;
                $out[] = trim($buf."\n\n".mb_substr($p, 0, $cut + 1));
                $buf = '';
                $p = trim(mb_substr($p, $cut + 1));
            }
            // Tanya jawab dibiarkan sebagai potongan sendiri supaya hasil cari lebih tepat.
            $isQa = preg_match('/^(T|Q|Tanya|Pertanyaan)\s*:/i', $p);
            if ($buf !== '' && ($isQa || mb_strlen($buf) + mb_strlen($p) > $size)) {
                $out[] = $buf;
                $buf = '';
            }
            $buf = $buf === '' ? $p : $buf."\n\n".$p;
        }
        if (trim($buf) !== '') {
            $out[] = trim($buf);
        }

        return array_values(array_filter(array_map('trim', $out)));
    }

    /** @return list<array{title:string,content:string,score:float,source:string}> */
    public static function search(string $query, int $limit = 4): array
    {
        $terms = array_values(array_unique(self::terms($query)));
        if (! $terms) {
            return [];
        }
        $chunks = AiChunk::where(function ($q) use ($terms) {
            foreach (array_slice($terms, 0, 12) as $t) {
                $q->orWhere('terms', 'like', '% '.str_replace(['%', '_'], '', $t).' %');
            }
        })->limit(400)->get();
        if ($chunks->isEmpty()) {
            return [];
        }
        $total = max(1, AiChunk::count());
        $df = [];
        foreach ($terms as $t) {
            $df[$t] = max(1, $chunks->filter(fn ($c) => str_contains($c->terms, ' '.$t.' '))->count());
        }
        $avg = max(1, $chunks->avg(fn ($c) => substr_count($c->terms, ' ')));

        return $chunks->map(function ($c) use ($terms, $df, $total, $avg) {
            $len = substr_count($c->terms, ' ');
            $s = 0;
            $hit = 0;
            foreach ($terms as $t) {
                $tf = substr_count($c->terms, ' '.$t.' ');
                if ($tf) {
                    $hit++;
                    $s += log(1 + ($total - $df[$t] + 0.5) / ($df[$t] + 0.5)) * ($tf * 2.2) / ($tf + 1.2 * (0.25 + 0.75 * $len / $avg));
                }
            }

            return ['title' => $c->title, 'content' => $c->content, 'score' => round($s * (0.4 + 0.6 * $hit / count($terms)), 3), 'coverage' => $hit / count($terms), 'source' => $c->source_type.':'.$c->source_id];
        })->sortByDesc('score')->take($limit)->values()->all();
    }

    /** Ambil isi sumber (teks, tautan, atau PDF) lalu indeks. */
    public static function ingest(AiSource $s): void
    {
        try {
            if ($s->type === 'url') {
                $r = SafeHttp::to($s->url)->withOptions(['allow_redirects' => false])->withHeaders(['User-Agent' => 'CRM-Omnichannel-Bot/1.0'])->get($s->url);
                if (! $r->successful()) {
                    throw new \RuntimeException('Halaman menjawab kode '.$r->status());
                }
                $html = preg_replace('/<(script|style|nav|footer|header|noscript|svg)\b.*?<\/\1>/is', ' ', $r->body());
                $s->content = trim(preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+/', ' ', html_entity_decode(strip_tags(preg_replace('/<(\/p|br|\/h\d|\/li|\/div|\/tr)[^>]*>/i', "\n\n", $html))))));
            }
            if (trim((string) $s->content) === '') {
                throw new \RuntimeException('Tidak ada teks yang bisa dibaca');
            }
            $n = self::index('source', $s->id, $s->title, $s->content);
            $s->fill(['status' => 'ready', 'error' => null])->save();
            if ($n === 0) {
                throw new \RuntimeException('Tidak ada teks yang bisa dibaca');
            }
        } catch (\Throwable $e) {
            $s->fill(['status' => 'error', 'error' => mb_substr($e->getMessage(), 0, 300)])->save();
        }
    }

    public static function pdfText(string $path): string
    {
        return trim((new Parser)->parseFile($path)->getText());
    }

    /** Catat pertanyaan yang belum terjawab supaya pemilik bisa melengkapi pengetahuan. */
    public static function unanswered(string $question, ?int $conversationId): void
    {
        $terms = array_unique(self::terms($question));
        if (count($terms) < 1 || mb_strlen($question) < 6) {
            return;
        }
        sort($terms);
        $fp = hash('sha256', implode(' ', $terms));
        $q = AiQuestion::where('fingerprint', $fp)->first();
        $q ? $q->update(['count' => $q->count + 1, 'status' => $q->status === 'answered' ? 'open' : $q->status]) : AiQuestion::create(['question' => mb_substr($question, 0, 480), 'fingerprint' => $fp, 'conversation_id' => $conversationId]);
    }
}
