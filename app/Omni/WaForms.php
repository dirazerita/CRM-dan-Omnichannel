<?php

namespace App\Omni;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\WaForm;
use App\Services\Actions;
use App\Services\EventBus;
use App\Services\Notifier;
use App\Services\Sequences;
use App\Services\Timelines;
use Illuminate\Support\Str;

/** Formulir di dalam WhatsApp: susun Flow JSON, terbitkan, kirim, dan baca jawabannya. */
class WaForms
{
    public const JSON_VERSION = '7.3';

    /** Halaman formulir: isian dengan nomor halaman yang sama tampil bersama. */
    public static function pages(WaForm $f): array
    {
        return collect($f->fields)->groupBy(fn ($x) => max(1, (int) ($x['page'] ?? 1)))->sortKeys()->values()->map(fn ($g) => $g->values()->all())->all();
    }

    /** Id layar hanya boleh huruf dan garis bawah. */
    private static function screen(int $i): string
    {
        return 'LAYAR_'.chr(65 + $i);
    }

    public static function json(WaForm $f): array
    {
        $pages = self::pages($f);
        $screens = [];
        foreach ($pages as $i => $fields) {
            $kids = [];
            if ($i === 0 && $f->intro) {
                $kids[] = ['type' => 'TextBody', 'text' => $f->intro];
            }
            foreach ($fields as $x) {
                array_push($kids, ...self::component($x));
            }
            $last = $i === count($pages) - 1;
            if ($last) {
                $payload = [];
                foreach ($pages as $n => $list) {
                    foreach ($list as $x) {
                        $payload[$x['key']] = $n === $i ? '${form.'.$x['key'].'}' : '${screen.'.self::screen($n).'.form.'.$x['key'].'}';
                    }
                }
            }
            $kids[] = ['type' => 'Footer', 'label' => $last ? 'Kirim' : 'Lanjut', 'on-click-action' => $last
                ? ['name' => 'complete', 'payload' => $payload]
                : ['name' => 'navigate', 'next' => ['type' => 'screen', 'name' => self::screen($i + 1)], 'payload' => (object) []]];
            $screens[] = ['id' => self::screen($i), 'title' => $f->title, 'data' => (object) []] + ($last ? ['terminal' => true, 'success' => true] : [])
                + ['layout' => ['type' => 'SingleColumnLayout', 'children' => [['type' => 'Form', 'name' => 'form', 'children' => $kids]]]];
        }

        return ['version' => self::JSON_VERSION, 'screens' => $screens];
    }

    private static function component(array $x): array
    {
        $max = match ($x['type']) {
            'date' => 40, 'select', 'textarea', 'text', 'number', 'email', 'phone' => 20, 'checkbox' => 120, default => 30
        };
        $label = trim($x['label']);
        $out = [];
        if (mb_strlen($label) > $max) {
            $out[] = ['type' => 'TextBody', 'text' => $label];
            $label = $x['type'] === 'select' ? 'Pilih salah satu' : 'Jawaban Anda';
        }
        $base = ['name' => $x['key'], 'label' => mb_substr($label, 0, $max), 'required' => ! empty($x['required'])];
        $rows = array_map(fn ($o) => ['id' => mb_substr($o, 0, 200), 'title' => mb_substr($o, 0, 30)], self::choices($x));
        $out[] = match ($x['type']) {
            'textarea' => ['type' => 'TextArea'] + $base,
            'date' => ['type' => 'DatePicker'] + $base,
            'select' => count($rows) <= 6 ? ['type' => 'RadioButtonsGroup'] + $base + ['data-source' => $rows] : ['type' => 'Dropdown'] + $base + ['data-source' => $rows],
            'multi' => ['type' => 'CheckboxGroup'] + $base + ['data-source' => array_slice($rows, 0, 20)],
            'checkbox' => ['type' => 'OptIn'] + $base,
            default => ['type' => 'TextInput', 'input-type' => ['number' => 'number', 'email' => 'email', 'phone' => 'phone'][$x['type']] ?? 'text'] + $base,
        };

        return $out;
    }

    public static function choices(array $x): array
    {
        return array_values(array_unique(array_filter(array_map('trim', preg_split('/[\n,]+/', (string) ($x['options'] ?? ''))))));
    }

    /** Terbitkan ke Meta. Formulir di kanal demo hanya ditandai aktif di aplikasi ini. */
    public static function publish(WaForm $f): void
    {
        if ($f->channel->is_demo) {
            $f->update(['status' => 'PUBLISHED', 'external_id' => $f->external_id ?? 'demo-'.Str::random(10)]);

            return;
        }
        $f->update(['external_id' => $f->channel->driver()->publishFlow($f, self::json($f)), 'status' => 'PUBLISHED']);
    }

    public static function send(Conversation $c, WaForm $f, array $opts = [], ?string $body = null): Message
    {
        if ($c->channel->type !== 'whatsapp' || $f->channel_id !== $c->channel_id) {
            abort(422, 'Formulir ini hanya bisa dikirim lewat nomor '.$f->channel?->name.'.');
        }
        abort_unless($f->status === 'PUBLISHED', 422, 'Terbitkan formulir ini dulu.');
        $f->increment('sent_count');

        return Outbound::send($c, ['type' => 'interactive', 'body' => $body ?: $f->body, 'payload' => ['wa_form' => ['id' => $f->id, 'flow_id' => $f->external_id, 'cta' => $f->cta, 'screen' => self::screen(0), 'token' => self::token($f)]]], $opts + ['sender_type' => 'bot']);
    }

    public static function token(WaForm $f): string
    {
        return 'f'.$f->id.'-'.Str::lower(Str::random(16));
    }

    /** Pesan jawaban datang: simpan isiannya, lengkapi kontak, lalu jalankan tindak lanjut. */
    public static function received(Conversation $c, Message $m): void
    {
        $p = $m->payload ?? [];
        if (! isset($p['form'], $p['form_token']) || ! preg_match('/^f(\d+)-/', $p['form_token'], $x) || ! ($f = WaForm::find((int) $x[1])) || $f->channel_id !== $c->channel_id) {
            return;
        }
        $data = [];
        $contact = $c->contact;
        foreach ($f->fields as $x) {
            $v = $p['form'][$x['key']] ?? null;
            $v = is_array($v) ? implode(', ', array_filter($v, 'is_scalar')) : (is_bool($v) ? ($v ? 'Ya' : 'Tidak') : (is_scalar($v) ? trim((string) $v) : ''));
            if ($v === '') {
                continue;
            }
            $data[$x['label']] = mb_substr($v, 0, 2000);
            if ($x['save_to'] ?? null) {
                Actions::setField($contact, $x['save_to'], $v);
            }
        }
        $f->answers()->create(['workspace_id' => $f->workspace_id, 'contact_id' => $contact->id, 'conversation_id' => $c->id, 'data' => $data]);
        $text = collect($data)->map(fn ($v, $k) => $k.': '.$v)->implode("\n");
        $m->update(['body' => 'Formulir "'.$f->name."\" diisi\n".$text]);
        $c->update(['last_preview' => 'Formulir '.$f->name.' diisi']);
        Timelines::add($contact, 'form', 'Mengisi formulir WhatsApp '.$f->name, $text);
        $s = $f->settings ?? [];
        $ctx = ['contact' => $contact->fresh(), 'conversation' => $c];
        if (! empty($s['tag'])) {
            Actions::run('add_tag', $s['tag'], $ctx);
        }
        if (! empty($s['create_deal'])) {
            Actions::run('create_deal', $f->name.' {{nama}}', $ctx);
        }
        if (! empty($s['sequence_id']) && ($q = \App\Models\Sequence::find($s['sequence_id']))) {
            Sequences::enroll($q, $contact);
        }
        if ($f->done_text) {
            Actions::run('send_message', $f->done_text, $ctx);
        }
        Notifier::conversation($c, 'Formulir baru: '.$f->name, $contact->name);
        EventBus::fire('form.submitted', $ctx + ['data' => $data + ['form' => $f->name]]);
    }
}
