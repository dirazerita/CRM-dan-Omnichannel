<?php

namespace App\Services;

use App\Models\Conversation;

/** Penilaian sentimen sederhana berbasis daftar kata Indonesia. Tidak memakai AI. */
class Sentiment
{
    private const GOOD = ['terima kasih', 'makasih', 'mantap', 'bagus', 'puas', 'senang', 'suka', 'keren', 'cepat', 'ramah', 'oke', 'sip', 'top', 'rekomendasi', 'love', 'thanks'];

    private const BAD = ['kecewa', 'marah', 'lama', 'lambat', 'rusak', 'cacat', 'salah', 'komplain', 'refund', 'kembalikan', 'buruk', 'jelek', 'bohong', 'penipu', 'tipu', 'parah', 'kapok', 'belum sampai', 'belum datang', 'tidak sesuai', 'ga sesuai', 'gak sesuai', 'kesal', 'capek', 'batal'];

    public static function of(string $text): string
    {
        $t = mb_strtolower($text);
        $s = 0;
        foreach (self::GOOD as $w) {
            $s += Automation::containsWord($t, $w) ? 1 : 0;
        }
        foreach (self::BAD as $w) {
            $s -= Automation::containsWord($t, $w) ? 1.5 : 0;
        }

        return $s > 0 ? 'positif' : ($s < 0 ? 'negatif' : 'netral');
    }

    public static function ofConversation(Conversation $c): string
    {
        return self::of($c->messages()->where('direction', 'in')->latest('id')->limit(15)->pluck('body')->implode(' . '));
    }
}
