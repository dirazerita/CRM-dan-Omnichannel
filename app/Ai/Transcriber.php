<?php

namespace App\Ai;

use App\Support\SafeHttp;
use App\Support\Tenant;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Mengubah suara menjadi teks lewat layanan dengan format /audio/transcriptions (OpenAI, Groq, atau server sendiri). */
class Transcriber
{
    public static function on(): bool
    {
        return (bool) (Tenant::secret('ai.stt_key') && Tenant::setting('ai.stt_model'));
    }

    public static function file(string $path): string
    {
        $disk = Storage::disk('public');
        if (! $disk->exists($path) || $disk->size($path) > 24 * 1024 * 1024) {
            throw new RuntimeException('Berkas suara tidak ada atau lebih dari 24 MB.');
        }
        $url = rtrim((string) (Tenant::setting('ai.stt_url') ?: 'https://api.openai.com/v1'), '/').'/audio/transcriptions';
        $r = SafeHttp::to($url)->timeout(60)->withToken(Tenant::secret('ai.stt_key'))->attach('file', $disk->get($path), basename($path))
            ->post($url, ['model' => Tenant::setting('ai.stt_model'), 'response_format' => 'json', 'language' => Tenant::setting('ai.stt_lang', 'id') ?: 'id']);
        if ($r->failed()) {
            throw new RuntimeException('Layanan suara ke teks menjawab kode '.$r->status().'.');
        }

        return trim((string) $r->json('text'));
    }
}
