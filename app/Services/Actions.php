<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Deal;
use App\Models\Flow;
use App\Models\LifecycleStage;
use App\Models\MessageTemplate;
use App\Models\Sequence;
use App\Models\Survey;
use App\Models\Task;
use App\Omni\Outbound;
use App\Support\Template;

/** Aksi yang dipakai bersama oleh otomasi, makro, alur bot, dan agen AI. */
class Actions
{
    /** kunci => [label, jenis isian] */
    public const LIST = [
        'send_message' => ['Kirim pesan', 'text'],
        'send_template' => ['Kirim template WhatsApp', 'template'],
        'send_wa_form' => ['Kirim formulir WhatsApp', 'wa_form'],
        'private_reply' => ['Balas komentar lewat DM', 'text'],
        'internal_note' => ['Tulis catatan internal', 'text'],
        'add_tag' => ['Tambah label kontak', 'tag'],
        'remove_tag' => ['Hapus label kontak', 'tag'],
        'label_conversation' => ['Label percakapan', 'tag'],
        'assign_user' => ['Tugaskan ke orang', 'user'],
        'assign_team' => ['Tugaskan ke tim', 'team'],
        'auto_assign' => ['Bagikan otomatis ke agen', 'none'],
        'set_priority' => ['Ubah prioritas', 'priority'],
        'set_lifecycle' => ['Ubah tahap pelanggan', 'lifecycle'],
        'set_field' => ['Isi data kontak', 'field'],
        'add_score' => ['Tambah skor lead', 'number'],
        'add_points' => ['Tambah poin loyalti', 'number'],
        'create_task' => ['Buat tugas', 'text'],
        'create_deal' => ['Buat deal', 'text'],
        'move_deal' => ['Pindahkan deal ke tahap', 'stage'],
        'create_ticket' => ['Buat tiket', 'text'],
        'start_flow' => ['Jalankan alur bot', 'flow'],
        'start_sequence' => ['Masukkan ke rangkaian pesan', 'sequence'],
        'stop_sequences' => ['Hentikan semua rangkaian', 'none'],
        'send_survey' => ['Kirim survei', 'survey'],
        'notify_user' => ['Beri tahu anggota tim', 'user'],
        'notify_managers' => ['Beri tahu supervisor', 'text'],
        'handoff' => ['Serahkan ke manusia', 'none'],
        'snooze' => ['Tunda percakapan (jam)', 'number'],
        'resolve' => ['Selesaikan percakapan', 'none'],
        'webhook' => ['Panggil webhook', 'url'],
        'conversion' => ['Catat konversi iklan', 'text'],
    ];

    /** @return string keterangan hasil untuk log */
    public static function run(string $type, mixed $value, array $ctx): string
    {
        /** @var ?Contact $contact */
        $contact = $ctx['contact'] ?? null;
        /** @var ?Conversation $c */
        $c = $ctx['conversation'] ?? null;
        $text = is_string($value) ? Template::render($value, $ctx, $ctx['vars'] ?? []) : '';
        $needChat = ['send_message', 'send_template', 'send_wa_form', 'private_reply', 'internal_note', 'label_conversation', 'assign_user', 'assign_team', 'auto_assign', 'set_priority', 'start_flow', 'handoff', 'snooze', 'resolve'];
        if (! $c && $contact && in_array($type, $needChat, true)) {
            $c = $contact->conversations()->latest('last_message_at')->first();
            if (! $c && ($ch = self::defaultChannel($contact))) {
                $c = Outbound::conversationFor($contact, $ch);
            }
        }
        if (in_array($type, $needChat, true) && ! $c) {
            return 'Dilewati: belum ada percakapan';
        }

        switch ($type) {
            case 'send_message':
                if ($text === '') {
                    return 'Dilewati: pesan kosong';
                }
                $m = Outbound::send($c, ['body' => $text], ['sender_type' => $ctx['sender_type'] ?? 'bot']);

                return $m->fresh()->status === 'failed' ? 'Gagal kirim: '.$m->fresh()->error : 'Pesan dikirim';
            case 'send_template':
                $t = MessageTemplate::find($value);
                if (! $t) {
                    return 'Template tidak ditemukan';
                }
                $vars = collect($t->examples ?? [])->map(fn ($v) => Template::render((string) $v, $ctx))->all();
                Outbound::send($c, $t->message($vars), ['sender_type' => 'bot']);

                return 'Template '.$t->name.' dikirim';
            case 'send_wa_form':
                $f = \App\Models\WaForm::where('status', 'PUBLISHED')->find($value);
                if (! $f || $f->channel_id !== $c->channel_id) {
                    return 'Dilewati: formulir tidak cocok dengan nomor WhatsApp percakapan ini';
                }
                \App\Omni\WaForms::send($c, $f);

                return 'Formulir '.$f->name.' dikirim';
            case 'private_reply':
                if ($c->kind !== 'comment') {
                    return 'Dilewati: bukan komentar';
                }
                Outbound::send($c, ['body' => $text, 'payload' => ['private_reply' => true]], ['sender_type' => 'bot']);

                return 'DM dikirim ke penulis komentar';
            case 'internal_note':
                $c->messages()->create(['channel_id' => $c->channel_id, 'direction' => 'note', 'sender_type' => 'bot', 'user_id' => auth()->id(), 'body' => $text, 'status' => 'sent']);

                return 'Catatan ditulis';
            case 'add_tag':
                if ($contact?->addTag($text)) {
                    EventBus::fire('contact.tagged', ['contact' => $contact, 'conversation' => $c, 'data' => ['tag' => $text]]);
                }

                return 'Label '.$text.' dipasang';
            case 'remove_tag':
                $contact?->removeTag($text);

                return 'Label '.$text.' dihapus';
            case 'label_conversation':
                $c->addTag($text);

                return 'Percakapan diberi label '.$text;
            case 'assign_user':
                Router::assign($c, (int) $value ?: null, 'otomasi');

                return 'Ditugaskan';
            case 'assign_team':
                $c->update(['team_id' => (int) $value]);
                Router::assignAutomatically($c->fresh());

                return 'Tim diubah';
            case 'auto_assign':
                Router::assignAutomatically($c);

                return 'Dibagikan otomatis';
            case 'set_priority':
                $c->update(['priority' => $value]);

                return 'Prioritas '.$value;
            case 'set_lifecycle':
                return self::setLifecycle($contact, (int) $value) ? 'Tahap pelanggan diubah' : 'Tahap tidak berubah';
            case 'set_field':
                [$field, $v] = array_pad(explode('=', $text, 2), 2, '');
                self::setField($contact, trim($field), trim($v));

                return 'Data kontak diisi';
            case 'add_score':
                $contact?->update(['score' => max(0, $contact->score + (int) $value)]);

                return 'Skor ditambah '.(int) $value;
            case 'add_points':
                Loyalty::add($contact, (int) $value, 'Bonus otomatis');

                return 'Poin ditambah '.(int) $value;
            case 'create_task':
                Task::create(['title' => $text, 'user_id' => $c?->assignee_id ?? $contact?->owner_id ?? ($ctx['deal']->owner_id ?? null), 'contact_id' => $contact?->id, 'deal_id' => $ctx['deal']->id ?? null, 'ticket_id' => $ctx['ticket']->id ?? null, 'due_at' => now()->addDay()]);

                return 'Tugas dibuat';
            case 'create_deal':
                Deals::create(['title' => $text ?: 'Deal '.$contact?->name, 'contact_id' => $contact?->id, 'conversation_id' => $c?->id, 'owner_id' => $c?->assignee_id ?? $contact?->owner_id, 'source' => $contact?->source]);

                return 'Deal dibuat';
            case 'move_deal':
                $deal = $ctx['deal'] ?? ($contact ? Deal::where('contact_id', $contact->id)->where('status', 'open')->latest('id')->first() : null);
                if (! $deal) {
                    return 'Dilewati: tidak ada deal terbuka';
                }
                Deals::move($deal, (int) $value, force: true);

                return 'Deal dipindahkan';
            case 'create_ticket':
                Tickets::create(['subject' => $text ?: 'Tiket dari '.$contact?->name, 'contact_id' => $contact?->id, 'conversation_id' => $c?->id, 'source' => 'otomasi']);

                return 'Tiket dibuat';
            case 'start_flow':
                $f = Flow::find($value);
                if ($f?->graph) {
                    FlowEngine::start($c, $f);
                }

                return $f ? 'Alur '.$f->name.' dijalankan' : 'Alur tidak ditemukan';
            case 'start_sequence':
                $s = Sequence::find($value);
                if ($s && $contact) {
                    Sequences::enroll($s, $contact);
                }

                return 'Masuk rangkaian '.$s?->name;
            case 'stop_sequences':
                $contact && Sequences::stopAll($contact, 'dihentikan otomasi');

                return 'Rangkaian dihentikan';
            case 'send_survey':
                $s = Survey::find($value);
                if ($s && $contact) {
                    Surveys::send($s, $contact, $c, $ctx['ticket'] ?? null, $ctx['order'] ?? null);
                }

                return 'Survei dikirim';
            case 'notify_user':
                Notifier::send((int) $value, 'Otomasi: '.($contact?->name ?? 'kejadian baru'), $ctx['message']->body ?? null, $c ? route('inbox', ['c' => $c->id]) : null);

                return 'Pemberitahuan dikirim';
            case 'notify_managers':
                Notifier::managers($text ?: 'Perhatian', $contact?->name, $c ? route('inbox', ['c' => $c->id]) : null);

                return 'Supervisor diberi tahu';
            case 'handoff':
                BotDispatcher::handoff($c, 'Diserahkan oleh otomasi');

                return 'Diserahkan ke manusia';
            case 'snooze':
                $c->update(['status' => 'snoozed', 'snoozed_until' => now()->addHours(max(1, (int) $value))]);

                return 'Ditunda '.(int) $value.' jam';
            case 'resolve':
                Conversations::resolve($c, ['closing_note' => 'Ditutup otomatis'], byAi: ($ctx['sender_type'] ?? '') === 'ai');

                return 'Percakapan diselesaikan';
            case 'webhook':
                $r = \App\Support\SafeHttp::to($text)->post($text, EventBus::payload($ctx['event'] ?? 'automation', $ctx));

                return 'Webhook menjawab kode '.$r->status();
            case 'conversion':
                Attribution::record($contact, $text ?: 'Lead', (float) ($ctx['order']->total ?? $ctx['deal']->value ?? 0));

                return 'Konversi dicatat';
        }

        return 'Aksi tidak dikenal: '.$type;
    }

    public static function setLifecycle(?Contact $contact, int $stageId): bool
    {
        $s = LifecycleStage::find($stageId);
        if (! $contact || ! $s || $contact->lifecycle_stage_id === $s->id) {
            return false;
        }
        $contact->update(['lifecycle_stage_id' => $s->id]);
        Timelines::add($contact, 'stage', 'Tahap pelanggan menjadi '.$s->name);
        EventBus::fire('contact.stage_changed', ['contact' => $contact->fresh(), 'data' => ['stage' => $s->name]]);

        return true;
    }

    /** Isi kolom kontak dari bot atau AI, hanya kolom yang aman. */
    public static function setField(?Contact $contact, string $field, string $value): void
    {
        if (! $contact || $value === '') {
            return;
        }
        $map = ['nama' => 'name', 'name' => 'name', 'telepon' => 'phone', 'phone' => 'phone', 'email' => 'email', 'kota' => 'city', 'city' => 'city', 'alamat' => 'address', 'address' => 'address', 'provinsi' => 'province', 'jabatan' => 'job_title'];
        if ($col = $map[mb_strtolower($field)] ?? null) {
            if ($col === 'email' && ! filter_var($value, FILTER_VALIDATE_EMAIL)) {
                return;
            }
            $contact->update([$col => mb_substr($value, 0, 250)]);

            return;
        }
        $key = preg_replace('/[^a-z0-9_]/', '', mb_strtolower(str_replace([' ', 'custom.'], ['_', ''], $field)));
        if ($key !== '') {
            $contact->update(['custom' => array_merge($contact->custom ?? [], [$key => mb_substr($value, 0, 1000)])]);
        }
    }

    /** Kanal terakhir yang dipakai pelanggan, atau kanal pertama yang bisa memulai chat. */
    public static function defaultChannel(Contact $contact): ?\App\Models\Channel
    {
        $last = $contact->conversations()->where('kind', 'dm')->latest('last_message_at')->first();
        if ($last) {
            return $last->channel;
        }
        if ($contact->phone) {
            return \App\Models\Channel::whereIn('type', ['whatsapp', 'fonnte', 'wablas'])->where('is_active', true)->orderBy('id')->first();
        }

        return $contact->email ? \App\Models\Channel::whereIn('type', ['email', 'microsoft365'])->where('is_active', true)->first() : null;
    }

}
