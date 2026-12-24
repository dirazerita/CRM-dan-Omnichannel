<?php

namespace App\Omni\Drivers;

use App\Models\Channel;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Omni\ChannelException;
use Illuminate\Http\Client\Response as HttpResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Kontrak semua kanal. Satu berkas per kanal, hanya bagian yang didukung yang perlu diisi. */
abstract class Driver
{
    public function __construct(protected Channel $channel) {}

    /** Kirim pesan, kembalikan ID pesan dari kanal (boleh null). */
    abstract public function send(Message $message, Conversation $conversation): ?string;

    /** Uji kunci akses; kembalikan keterangan singkat atau lempar ChannelException. */
    abstract public function test(): string;

    /** Jawaban untuk verifikasi webhook (GET). */
    public function challenge(Request $request): ?Response
    {
        return null;
    }

    /** Periksa keaslian webhook. */
    public function verify(Request $request): bool
    {
        return false;
    }

    /** @return iterable<\App\Omni\InboundMessage|\App\Omni\InboundStatus|\App\Omni\InboundReaction> */
    public function parse(array $payload): iterable
    {
        return [];
    }

    public function webhookResponse(): Response
    {
        return response('OK');
    }

    /** Ambil pesan baru untuk kanal tanpa webhook. */
    public function poll(): iterable
    {
        return [];
    }

    public function markRead(Message $message, Conversation $conversation): void {}

    public function react(Message $message, Conversation $conversation, ?string $emoji): void {}

    public function hideComment(Conversation $conversation, bool $hide): void
    {
        throw new ChannelException('Kanal ini tidak mendukung sembunyikan komentar.');
    }

    /** Nama, foto, dan data profil pelanggan bila kanal menyediakannya. */
    public function profile(string $userId): array
    {
        return [];
    }

    public function fetchTemplates(): array
    {
        return [];
    }

    public function submitTemplate(MessageTemplate $template): array
    {
        throw new ChannelException('Kanal ini tidak memakai template.');
    }

    /** Unduh lampiran masuk; kembalikan isi berkas dan jenisnya. @return array{0:string,1:?string}|null */
    public function download(array $attachment): ?array
    {
        if (empty($attachment['url'])) {
            return null;
        }
        $r = \App\Support\SafeHttp::to($attachment['url'])->withOptions(['allow_redirects' => ['max' => 3, 'protocols' => ['https']]])->get($attachment['url']);

        return $r->successful() ? [$r->body(), $r->header('Content-Type') ?: null] : null;
    }

    // ------------------------------------------------------------------ bantu

    protected function publicUrl(array $a): string
    {
        return $a['url'] ?? asset('storage/'.$a['path']);
    }

    protected function localPath(array $a): ?string
    {
        return ! empty($a['path']) && Storage::disk('public')->exists($a['path']) ? Storage::disk('public')->path($a['path']) : null;
    }

    /** Pilihan tombol dari pesan interaktif: [[id, judul, keterangan], ...]. */
    protected function options(Message $m): array
    {
        $p = $m->payload ?? [];

        return collect($p['buttons'] ?? $p['list']['rows'] ?? [])->map(fn ($b) => [(string) ($b['id'] ?? Str::slug($b['title'])), (string) $b['title'], (string) ($b['description'] ?? '')])->all();
    }

    /** Untuk kanal tanpa tombol: tulis pilihan sebagai daftar bernomor. */
    protected function textWithOptions(Message $m): string
    {
        $text = (string) $m->body;
        foreach ($this->options($m) as $i => $o) {
            $text .= ($i === 0 ? "\n\n" : "\n").($i + 1).'. '.$o[1];
        }
        if ($u = $m->payload['url_button'] ?? null) {
            $text .= "\n\n".$u['title'].': '.$u['url'];
        }

        return $text;
    }

    protected function fail(HttpResponse $r, string $service, ?string $detail = null): never
    {
        $detail ??= Str::limit($r->json('error.message') ?? $r->json('message') ?? $r->json('description') ?? $r->body(), 200);
        throw new ChannelException(
            "{$service} menolak pesan: ".($detail ?: 'kode '.$r->status()),
            retryable: $r->status() === 429 || $r->serverError(),
            needsReconnect: $r->status() === 401,
        );
    }

    protected function need(string ...$keys): void
    {
        foreach ($keys as $k) {
            if (! $this->channel->cred($k)) {
                throw new ChannelException('Kunci akses belum lengkap: '.$k, needsReconnect: true);
            }
        }
    }
}
