<?php

namespace App\Omni;

use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Support\Phone;

/** Satu nomor dipakai bersama: aplikasi WhatsApp Business di HP dan Cloud API. */
class Coexistence
{
    /** Minta Meta mengirim kontak dan riwayat chat. Hanya bisa sekali, dalam 24 jam setelah nomor disambungkan. */
    public static function start(Channel $ch): void
    {
        foreach (['smb_app_state_sync', 'history'] as $type) {
            $ch->driver()->graph('POST', $ch->cred('phone_number_id').'/smb_app_data', ['messaging_product' => 'whatsapp', 'sync_type' => $type]);
        }
        $ch->putState(['coexist' => ['at' => now()->toIso8601String(), 'progress' => 0]]);
    }

    /** @param callable(array,string,bool):InboundMessage $read */
    public static function event(Channel $ch, string $field, array $v, callable $read): void
    {
        if ($field === 'smb_app_state_sync') {
            foreach ($v['state_sync'] ?? [] as $s) {
                self::contact($s);
            }

            return;
        }
        // Berkas dari chat lama datang terpisah, menyusul pesannya.
        foreach ($v['messages'] ?? [] as $msg) {
            $m = Message::where('channel_id', $ch->id)->where('external_id', $msg['id'] ?? '-')->first();
            if ($m && ! $m->attachments) {
                $in = $read($msg, (string) ($msg['from'] ?? ''), false);
                $m->update(['attachments' => $in->attachments, 'type' => $in->type, 'body' => $in->text]);
                Media::fetch($m, $ch);
            }
        }
        foreach ($v['history'] ?? [] as $h) {
            if ($e = $h['errors'][0] ?? null) {
                $ch->putState(['coexist' => ['error' => mb_substr($e['error_data']['details'] ?? $e['message'] ?? 'Ditolak', 0, 200)] + ($ch->state['coexist'] ?? [])]);

                continue;
            }
            $mine = preg_replace('/\D/', '', (string) ($v['metadata']['display_phone_number'] ?? ''));
            foreach ($h['threads'] ?? [] as $t) {
                foreach ($t['messages'] ?? [] as $msg) {
                    $echo = isset($msg['to']) || preg_replace('/\D/', '', (string) ($msg['from'] ?? '')) === $mine;
                    if (in_array($msg['type'] ?? '', ['reaction', 'system', 'revoke', 'edit'], true)) {
                        continue;
                    }
                    $file = ($msg['type'] ?? '') === 'media_placeholder';
                    $in = $read($file ? ['type' => 'text', 'text' => ['body' => 'Berkas dari chat lama']] + $msg : $msg, (string) ($t['id'] ?? ''), $echo);
                    Inbound::archive($ch, $in);
                }
            }
            $ch->putState(['coexist' => ['progress' => (int) ($h['metadata']['progress'] ?? 0), 'phase' => (int) ($h['metadata']['phase'] ?? 0)] + ($ch->state['coexist'] ?? [])]);
        }
    }

    /** Buku alamat di HP melengkapi nama kontak. Kontak yang dihapus di HP tidak dihapus di sini. */
    private static function contact(array $s): void
    {
        $phone = Phone::normalize($s['contact']['phone_number'] ?? null);
        $name = trim((string) ($s['contact']['full_name'] ?? $s['contact']['first_name'] ?? ''));
        if (! $phone || $name === '' || ($s['action'] ?? '') === 'remove') {
            return;
        }
        $c = Contact::where('phone', $phone)->first();
        if (! $c) {
            Contact::create(['name' => mb_substr($name, 0, 150), 'phone' => $phone, 'source' => 'whatsapp']);
        } elseif (preg_match('/^[+\d\s\-()]+$/', $c->name)) {
            $c->update(['name' => mb_substr($name, 0, 150)]);
        }
    }
}
