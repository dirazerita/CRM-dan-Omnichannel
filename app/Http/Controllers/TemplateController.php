<?php

namespace App\Http\Controllers;

use App\Models\Channel;
use App\Models\MessageTemplate;
use Illuminate\Http\Request;

class TemplateController extends Controller
{
    public function index(Request $r)
    {
        return view('templates.index', ['rows' => MessageTemplate::with('channel')->when($r->query('q'), fn ($q, $v) => $q->where('name', 'like', "%{$v}%"))->orderByRaw("case when kind = 'whatsapp' then 0 else 1 end")->orderBy('name')->paginate(40)->withQueryString(), 'channels' => Channel::where('type', 'whatsapp')->pluck('name', 'id'), 'forms' => \App\Models\WaForm::where('status', 'PUBLISHED')->pluck('name', 'external_id')]);
    }

    public function save(Request $r, ?MessageTemplate $template = null)
    {
        $d = $r->validate(['kind' => 'required|in:whatsapp,text', 'channel_id' => ['nullable', 'required_if:kind,whatsapp', $this->own('channels')], 'name' => 'required|string|max:120', 'language' => 'nullable|string|max:10', 'category' => 'nullable|in:MARKETING,UTILITY,AUTHENTICATION', 'header' => 'nullable|string|max:60', 'body' => 'required|string|max:1024', 'footer' => 'nullable|string|max:60', 'examples' => 'nullable|array', 'examples.*' => 'nullable|string|max:200', 'buttons' => 'nullable|array|max:10', 'buttons.*.type' => 'nullable|in:QUICK_REPLY,URL,PHONE_NUMBER,FLOW', 'header_media' => 'nullable|string|max:500', 'cards' => 'nullable|array|max:10', 'cards.*.image' => 'nullable|string|max:500', 'cards.*.body' => 'nullable|string|max:160', 'cards.*.b1' => 'nullable|string|max:25', 'cards.*.url' => 'nullable|url|max:2000', 'buttons.*.text' => 'nullable|string|max:25', 'buttons.*.value' => 'nullable|string|max:500'], attributes: ['channel_id' => 'nomor WhatsApp']);
        if ($template?->exists && in_array($template->status, ['APPROVED', 'PENDING'], true) && $template->external_id) {
            abort(422, 'Template yang sudah diajukan diubah di WhatsApp Manager. Buat template baru bila isinya beda.');
        }
        $d['name'] = $d['kind'] === 'whatsapp' ? trim(preg_replace('/[^a-z0-9]+/', '_', mb_strtolower($d['name'])), '_') : $d['name'];
        $d['buttons'] = collect($d['buttons'] ?? [])->filter(fn ($b) => filled($b['text'] ?? null))->map(fn ($b) => array_filter(['type' => $b['type'] ?? 'QUICK_REPLY', 'text' => $b['text'], 'url' => ($b['type'] ?? '') === 'URL' ? ($b['value'] ?? '') : null, 'phone' => ($b['type'] ?? '') === 'PHONE_NUMBER' ? ($b['value'] ?? '') : null, 'flow_id' => ($b['type'] ?? '') === 'FLOW' ? ($b['value'] ?? '') : null]))->values()->all() ?: null;
        $mine = fn (?string $p) => filled($p) && str_starts_with($p, 'media/'.\App\Support\Tenant::id().'/') && ! str_contains($p, '..') ? $p : null;
        $d['header_media'] = $mine($d['header_media'] ?? null);
        $d['header_type'] = $d['header_media'] ? 'IMAGE' : (filled($d['header'] ?? null) ? 'TEXT' : null);
        $d['cards'] = $d['kind'] === 'whatsapp' ? collect($d['cards'] ?? [])->filter(fn ($c) => filled($c['image'] ?? null))->map(fn ($c) => ['image' => $mine($c['image']), 'body' => (string) ($c['body'] ?? ''), 'buttons' => filled($c['b1'] ?? null) ? [array_filter(['type' => filled($c['url'] ?? null) ? 'URL' : 'QUICK_REPLY', 'text' => $c['b1'], 'url' => $c['url'] ?? null])] : []])->values()->all() ?: null : null;
        if ($d['cards']) {
            abort_if(count($d['cards']) < 2, 422, 'Carousel butuh minimal dua kartu bergambar.');
            abort_if(collect($d['cards'])->map(fn ($c) => ($c['buttons'][0]['type'] ?? '-').(filled($c['body']) ? 1 : 0))->unique()->count() > 1, 422, 'Semua kartu harus punya susunan yang sama: sama-sama berisi teks, dan tombolnya sejenis.');
            $d['category'] = 'MARKETING';
            [$d['header_type'], $d['header_media'], $d['header'], $d['footer'], $d['buttons']] = [null, null, null, null, null];
        }
        $d['language'] = ($d['language'] ?? null) ?: 'id';
        $d['category'] = ($d['category'] ?? null) ?: 'UTILITY';
        $d['examples'] = array_values($d['examples'] ?? []);
        if ($d['kind'] !== 'whatsapp') {
            $d['channel_id'] = null;
        }
        ($template?->exists ? $template : new MessageTemplate(['status' => 'DRAFT']))->fill($d)->save();

        return $this->done('Template disimpan');
    }

    public function image(Request $r)
    {
        $r->validate(['file' => 'required|image|mimes:jpg,jpeg,png|max:5120'], ['file.max' => 'Ukuran gambar maksimal 5 MB.']);

        return ['path' => \App\Omni\Media::upload($r->file('file'), \App\Support\Tenant::id())['path']];
    }

    public function sync(Request $r)
    {
        $n = 0;
        foreach (Channel::where('type', 'whatsapp')->where('is_active', true)->where('is_demo', false)->get() as $c) {
            try {
                foreach ($c->driver()->fetchTemplates() as $t) {
                    MessageTemplate::updateOrCreate(['channel_id' => $c->id, 'name' => $t['name'], 'language' => $t['language']], $t + ['kind' => 'whatsapp']);
                    $n++;
                }
            } catch (\Throwable $e) {
                report($e);

                return back()->with('gagal', $c->name.': '.$e->getMessage());
            }
        }

        return $n ? $this->done($n.' template diperbarui dari Meta') : back()->with('gagal', 'Belum ada nomor WhatsApp resmi yang tersambung. Template di kanal demo tidak dikirim ke Meta.');
    }

    public function submit(MessageTemplate $template)
    {
        abort_unless($template->kind === 'whatsapp' && $template->channel, 422, 'Template ini tidak perlu diajukan.');
        if ($template->channel->is_demo) {
            $template->update(['status' => 'APPROVED']);

            return $this->done('Kanal demo: template langsung dianggap disetujui. Di nomor asli, Meta yang meninjau.');
        }
        try {
            $x = $template->channel->driver()->submitTemplate($template);
        } catch (\Throwable $e) {
            report($e);

            return back()->with('gagal', $e->getMessage());
        }
        $template->update(['external_id' => $x['external_id'], 'status' => $x['status'], 'category' => $x['category']]);

        return $this->done('Template diajukan ke Meta. Hasilnya muncul setelah ditinjau.');
    }

    public function destroy(MessageTemplate $template)
    {
        $template->delete();

        return $this->done('Template dihapus dari aplikasi ini. Di WhatsApp Manager tetap ada.');
    }
}
