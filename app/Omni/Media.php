<?php

namespace App\Omni;

use App\Models\Channel;
use App\Models\Message;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Simpan lampiran masuk dan keluar di disk publik dengan nama acak. */
class Media
{
    /** Jenis berkas yang diterima: ekstensi => MIME. Berkas yang bisa menjalankan skrip sengaja tidak ada. */
    public const TYPES = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif',
        'mp4' => 'video/mp4', '3gp' => 'video/3gpp', 'webm' => 'video/webm', 'mov' => 'video/quicktime',
        'ogg' => 'audio/ogg', 'oga' => 'audio/ogg', 'mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'aac' => 'audio/aac', 'amr' => 'audio/amr', 'wav' => 'audio/wav',
        'pdf' => 'application/pdf', 'txt' => 'text/plain', 'csv' => 'text/csv', 'doc' => 'application/msword', 'xls' => 'application/vnd.ms-excel', 'ppt' => 'application/vnd.ms-powerpoint',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'zip' => 'application/zip',
    ];

    public static function kind(string $ext): string
    {
        $mime = self::TYPES[strtolower($ext)] ?? '';

        return match (explode('/', $mime)[0]) {
            'image' => 'image', 'video' => 'video', 'audio' => 'audio', default => 'file',
        };
    }

    private static function ext(?string $name, ?string $mime, string $body = ''): string
    {
        $mime = strtolower(trim(explode(';', (string) $mime)[0]));
        if ($body !== '') {
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($body) ?: $mime;
        }
        $byName = strtolower(pathinfo((string) $name, PATHINFO_EXTENSION));
        $byMime = array_search($mime, self::TYPES, true) ?: null;
        if ($byMime) {
            return $byMime;
        }

        // Dokumen Office terbaca sebagai zip atau octet-stream; percaya nama berkas bila ada di daftar.
        return isset(self::TYPES[$byName]) && ! in_array($mime, ['text/html', 'image/svg+xml', 'application/x-httpd-php', 'text/x-php'], true) ? $byName : 'bin';
    }

    public static function store(string $body, ?string $name, ?string $mime, int $workspaceId): array
    {
        $ext = self::ext($name, $mime, $body);
        $path = "media/{$workspaceId}/".date('Y/m').'/'.Str::uuid().'.'.$ext;
        Storage::disk('public')->put($path, $body);

        return ['type' => self::kind($ext), 'path' => $path, 'name' => $name ?: basename($path), 'mime' => self::TYPES[$ext] ?? 'application/octet-stream', 'size' => strlen($body)];
    }

    public static function upload(UploadedFile $file, int $workspaceId): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        abort_unless(isset(self::TYPES[$ext]), 422, 'Jenis berkas .'.$ext.' tidak didukung.');
        $path = $file->storeAs("media/{$workspaceId}/".date('Y/m'), Str::uuid().'.'.$ext, 'public');

        return ['type' => self::kind($ext), 'path' => $path, 'name' => $file->getClientOriginalName(), 'mime' => self::TYPES[$ext], 'size' => $file->getSize()];
    }

    /** Ambil lampiran pesan masuk dari kanal sebelum tautannya kedaluwarsa. */
    public static function fetch(Message $message, Channel $channel): void
    {
        $changed = false;
        $list = $message->attachments ?? [];
        foreach ($list as $i => $a) {
            if (! empty($a['path']) || ($a['type'] ?? '') === 'link') {
                continue;
            }
            try {
                [$body, $mime] = $channel->driver()->download($a) ?? [null, null];
                if ($body !== null && strlen($body) <= 50 * 1024 * 1024) {
                    $saved = self::store($body, $a['name'] ?? null, $a['mime'] ?? $mime, $message->workspace_id);
                    $list[$i] = array_merge($saved, array_intersect_key($a, ['voice' => 1]), ['type' => $a['type'] === 'sticker' ? 'sticker' : $saved['type']]);
                } else {
                    $list[$i]['missing'] = true;
                }
            } catch (\Throwable $e) {
                report($e);
                $list[$i]['missing'] = true;
            }
            $changed = true;
        }
        if ($changed) {
            $message->update(['attachments' => $list]);
        }
    }
}
