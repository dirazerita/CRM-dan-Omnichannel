<?php

namespace App\Http\Controllers;

use App\Models\Channel;
use App\Models\WaForm;
use App\Omni\WaForms;
use App\Support\Meta;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Formulir yang dibuka di dalam WhatsApp (WhatsApp Flows). */
class WaFormController extends Controller
{
    public const TYPES = ['text' => 'Teks pendek', 'textarea' => 'Teks panjang', 'phone' => 'Nomor HP', 'email' => 'Email', 'number' => 'Angka', 'date' => 'Tanggal', 'select' => 'Pilih satu', 'multi' => 'Pilih beberapa', 'checkbox' => 'Persetujuan'];

    public const SAVE_TO = ['nama' => 'Nama kontak', 'telepon' => 'Nomor HP', 'email' => 'Email', 'kota' => 'Kota', 'alamat' => 'Alamat', 'jabatan' => 'Jabatan'];

    public function index()
    {
        return view('wa-forms.index', ['rows' => WaForm::with('channel')->withCount('answers')->latest('id')->get(), 'channels' => Channel::where('type', 'whatsapp')->pluck('name', 'id')]);
    }

    public function store(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:100', 'channel_id' => ['required', $this->own('channels')]], attributes: ['channel_id' => 'nomor WhatsApp']);
        abort_unless(Channel::find($d['channel_id'])->type === 'whatsapp', 422, 'Pilih nomor WhatsApp resmi.');
        $f = WaForm::create($d + ['title' => Str::limit($d['name'], 27, ''), 'body' => 'Halo {{nama_depan}}, mohon isi formulir singkat ini ya.', 'done_text' => 'Terima kasih, data Anda sudah kami terima.', 'fields' => [
            ['key' => 'nama', 'label' => 'Nama lengkap', 'type' => 'text', 'required' => true, 'page' => 1, 'save_to' => 'nama'], ['key' => 'kebutuhan', 'label' => 'Yang Anda butuhkan', 'type' => 'textarea', 'required' => true, 'page' => 1, 'save_to' => null]]]);

        return redirect()->route('wa-forms.edit', $f);
    }

    public function edit(WaForm $waForm)
    {
        return view('wa-forms.edit', ['f' => $waForm->load('channel'), 'answers' => $waForm->answers()->with('contact')->latest('id')->paginate(25), 'lists' => Meta::lists(), 'json' => WaForms::json($waForm)]);
    }

    public function update(Request $r, WaForm $waForm)
    {
        $d = $r->validate(['name' => 'required|string|max:100', 'category' => 'required|in:'.implode(',', array_keys(WaForm::CATEGORIES)), 'title' => 'required|string|max:30', 'intro' => 'nullable|string|max:1000', 'body' => 'required|string|max:1000', 'cta' => 'required|string|max:20', 'done_text' => 'nullable|string|max:1000',
            'fields' => 'required|array|min:1|max:30', 'fields.*.key' => 'required|string|max:40', 'fields.*.label' => 'required|string|max:300', 'fields.*.type' => 'required|in:'.implode(',', array_keys(self::TYPES)), 'fields.*.options' => 'nullable|string|max:3000', 'fields.*.page' => 'required|integer|between:1,8', 'fields.*.save_to' => 'nullable|string|max:60',
            'settings.tag' => 'nullable|string|max:60', 'settings.create_deal' => 'boolean', 'settings.sequence_id' => ['nullable', $this->own('sequences')]], attributes: ['cta' => 'tulisan tombol', 'title' => 'judul layar']);
        $seen = [];
        $d['fields'] = collect($d['fields'])->map(function ($x, $i) use ($r, &$seen) {
            $key = Str::limit(preg_replace('/[^a-z_]/', '', Str::lower(str_replace([' ', '-'], '_', $x['key']))), 30, '') ?: 'isian';
            for ($k = $key, $n = 0; isset($seen[$k]); $n++) {
                $k = $key.'_'.chr(97 + $n);
            }
            $seen[$k] = true;

            return ['key' => $k, 'required' => (bool) $r->input("fields.$i.required"), 'page' => (int) $x['page']] + $x;
        })->values()->all();
        foreach ($d['fields'] as $x) {
            abort_if(in_array($x['type'], ['select', 'multi'], true) && ! WaForms::choices($x), 422, 'Isi pilihan untuk "'.$x['label'].'".');
        }
        $changed = $waForm->status === 'PUBLISHED' && ($waForm->fields != $d['fields'] || $waForm->title !== $d['title'] || $waForm->intro !== ($d['intro'] ?? null));
        // Formulir yang sudah terbit tidak bisa diubah di WhatsApp; versi baru diterbitkan ulang dengan ID baru.
        $waForm->update($d + ($changed ? ['status' => 'DRAFT', 'external_id' => null] : []));

        return $this->done($changed ? 'Disimpan. Isinya berubah, jadi terbitkan ulang sebelum dikirim.' : 'Formulir disimpan');
    }

    public function publish(WaForm $waForm)
    {
        try {
            WaForms::publish($waForm);
        } catch (\Throwable $e) {
            report($e);

            return back()->with('gagal', $e->getMessage());
        }

        return $this->done($waForm->channel->is_demo ? 'Kanal demo: formulir dianggap terbit dan bisa dicoba di simulator. Tidak ada yang dikirim ke Meta.' : 'Formulir terbit di WhatsApp');
    }

    public function destroy(WaForm $waForm)
    {
        $waForm->delete();

        return redirect()->route('wa-forms.index')->with('ok', 'Formulir dihapus');
    }
}
