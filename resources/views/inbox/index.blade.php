<x-layout title="Inbox" full>
<div x-data="inbox(@js($cfg))" class="flex h-[calc(100dvh-3.5rem)] overflow-hidden bg-panel">

    {{-- ------------------------------------------------ daftar percakapan --}}
    <section class="flex w-full shrink-0 flex-col border-r md:w-[21rem]" :class="id && 'max-md:hidden'" aria-label="Daftar percakapan">
        <div class="space-y-2 border-b p-3">
            <div class="flex items-center gap-2">
                <div class="relative flex-1" x-data="{ open: false }" x-on:click.outside="open = false">
                    <button type="button" class="flex w-full items-center gap-1.5 rounded-lg px-2 py-1.5 text-left text-[15px] font-bold hover:bg-soft" x-on:click="open = !open"><span x-text="({ @foreach ($viewNames as $k => $v) {{ $k }}: '{{ $v }}', @endforeach })[f.view] || 'Percakapan'"></span><x-i name="chevron-down" class="text-muted" /></button>
                    <div class="menu left-0 mt-1 w-64" x-show="open" x-cloak x-on:click="open = false">
                        @foreach ($viewNames as $k => $v)<button type="button" class="menu-item" :class="f.view === '{{ $k }}' && 'on'" x-on:click="pilihTampilan('{{ $k }}')">{{ $v }}<span class="ml-auto tabular-nums text-muted" x-text="counts['{{ $k }}'] || ''"></span></button>@endforeach
                        <template x-if="views.length"><p class="border-t px-2.5 pt-2 text-xs font-semibold text-muted">Tampilan tersimpan</p></template>
                        <template x-for="v in views" :key="v.id"><div class="flex items-center"><button type="button" class="menu-item flex-1" x-on:click="pilihTampilan(v)" x-text="v.name"></button><button type="button" class="btn btn-ghost btn-icon btn-sm" x-on:click.stop="hapusTampilan(v)" aria-label="Hapus tampilan"><x-i name="x" /></button></div></template>
                        <button type="button" class="menu-item border-t" x-on:click="simpanTampilan()"><x-i name="bookmark" /> Simpan saringan ini</button>
                    </div>
                </div>
                <button type="button" class="btn btn-icon btn-sm" x-on:click="$dispatch('buka', 'chat-baru')" aria-label="Chat baru" title="Chat baru"><x-i name="square-pen" /></button>
                @if (\App\Models\AppInstall::where('app', 'blibli_chat')->where('is_active', true)->exists())<a href="{{ route('inbox.blibli') }}" class="btn btn-icon btn-sm" aria-label="Chat Blibli" title="Chat Blibli"><x-i name="store" /></a>@endif
                <a href="{{ route('inbox.simulator') }}" class="btn btn-icon btn-sm" aria-label="Simulator pelanggan" title="Simulator pelanggan"><x-i name="flask-conical" /></a>
            </div>
            <div class="flex gap-2" x-data="{ open: false }">
                <label class="relative flex-1"><x-i name="search" class="absolute left-2.5 top-1/2 -translate-y-1/2 text-muted" /><input class="input !pl-8" placeholder="Cari nama, nomor, isi chat" x-model="f.q" x-on:input.debounce.350ms="muat()" aria-label="Cari percakapan"></label>
                <button type="button" class="btn btn-icon" :class="(f.channel || f.team || f.label || f.assignee || f.priority || f.kind || f.sort !== 'new') && '!border-brand !text-brand-text'" x-on:click="open = !open" aria-label="Saringan"><x-i name="sliders-horizontal" /></button>
                <div class="absolute inset-x-3 top-[6.6rem] z-10 grid grid-cols-2 gap-2 rounded-xl border bg-panel p-3 shadow-xl md:right-auto md:w-[19.5rem] lg:left-[15.75rem]" x-show="open" x-cloak x-on:click.outside="open = false" x-on:change="muat()">
                    <select class="input" x-model="f.channel" aria-label="Kanal"><option value="">Semua kanal</option>@foreach ($channels as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select>
                    <select class="input" x-model="f.assignee" aria-label="Petugas"><option value="">Semua petugas</option>@foreach ($people as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
                    <select class="input" x-model="f.team" aria-label="Tim"><option value="">Semua tim</option>@foreach ($teams as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
                    <select class="input" x-model="f.label" aria-label="Label"><option value="">Semua label</option>@foreach ($tags as $n)<option>{{ $n }}</option>@endforeach</select>
                    <select class="input" x-model="f.priority" aria-label="Prioritas"><option value="">Semua prioritas</option>@foreach (\App\Models\Conversation::PRIORITIES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                    <select class="input" x-model="f.kind" aria-label="Jenis"><option value="">Semua jenis</option>@foreach (\App\Models\Conversation::KINDS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                    <select class="input col-span-2" x-model="f.sort" aria-label="Urutan"><option value="new">Terbaru dulu</option><option value="wait">Paling lama menunggu</option><option value="prio">Prioritas tertinggi</option></select>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-1.5" x-show="picked.length" x-cloak>
                <b class="text-[13px]" x-text="picked.length + ' dipilih'"></b>
                <button type="button" class="btn btn-sm" x-on:click="massal('resolve')">Selesaikan</button>
                @if (izin('inbox.assign'))<select class="input !min-h-[1.9rem] !w-auto !py-0 text-[13px]" x-on:change="massal('assign', $event.target.value); $event.target.value = ''" aria-label="Tugaskan yang dipilih"><option value="">Tugaskan</option>@foreach ($people as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>@endif
                <button type="button" class="btn btn-ghost btn-sm" x-on:click="picked = []">Batal</button>
            </div>
        </div>
        <div class="scroll-thin flex-1 overflow-y-auto">
            <template x-for="r in list" :key="r.id">
                <div class="group relative border-b" :class="r.id === id ? 'bg-brand-soft' : 'hover:bg-soft'">
                    <button type="button" class="flex w-full gap-3 px-3 py-2.5 text-left" x-on:click="buka(r.id)">
                        <span class="relative h-fit shrink-0"><template x-if="r.avatar"><img :src="r.avatar" alt="" class="size-10 rounded-full object-cover"></template><template x-if="!r.avatar"><span class="flex size-10 items-center justify-center rounded-full text-[13px] font-bold text-white" :style="`background:hsl(${r.hue} 38% 40%)`" x-text="r.initials"></span></template>
                            <span class="absolute -bottom-1 -right-1 flex size-[18px] items-center justify-center rounded-md border-2 border-panel text-white" :style="`background:${kanal[r.type]?.c}`" x-html="kanal[r.type]?.i"></span></span>
                        <span class="min-w-0 flex-1">
                            <span class="flex items-baseline gap-2"><span class="truncate" :class="r.unread ? 'font-bold' : 'font-semibold'" x-text="r.name"></span><span class="ml-auto shrink-0 text-xs text-muted" x-text="r.at"></span></span>
                            <span class="mt-0.5 flex items-center gap-1.5"><span class="truncate text-[13px]" :class="r.unread ? 'text-ink' : 'text-muted'"><span x-show="r.out">Anda: </span><span x-text="r.preview"></span></span><span class="ml-auto shrink-0 rounded-full bg-brand px-1.5 text-[11px] font-bold leading-[18px] text-white" x-show="r.unread > 0" x-text="r.unread"></span></span>
                            <span class="mt-1 flex flex-wrap items-center gap-1 text-[11.5px]">
                                <span class="badge" x-show="r.kind !== 'dm'" x-text="{ group: 'Grup', comment: 'Komentar', email: 'Email', review: 'Ulasan' }[r.kind]"></span>
                                <span class="badge badge-bad" x-show="r.priority === 'urgent'">Mendesak</span><span class="badge badge-warn" x-show="r.priority === 'high'">Tinggi</span>
                                <span class="badge badge-info" x-show="r.bot">Bot</span>
                                <span class="badge" :class="r.late ? 'badge-bad' : ''" x-show="r.due || r.late" x-text="r.due ? sisa(r.due) : 'Telat'"></span>
                                <template x-for="t in r.tags" :key="t.name"><span class="badge" :style="`background:color-mix(in srgb, ${t.color} 14%, var(--panel));color:color-mix(in srgb, ${t.color} 80%, var(--ink))`" x-text="t.name"></span></template>
                                <span class="ml-auto truncate text-muted" x-text="r.assignee || (r.bot ? '' : 'Belum ditugaskan')"></span>
                            </span>
                        </span>
                    </button>
                    <input type="checkbox" class="check absolute left-1.5 top-1.5 opacity-0 focus:opacity-100 group-hover:opacity-100" :class="picked.length && '!opacity-100'" :value="r.id" x-model.number="picked" aria-label="Pilih percakapan">
                </div>
            </template>
            <template x-if="!loading && !list.length"><div class="px-6 py-14 text-center"><p class="font-bold">Tidak ada percakapan di sini</p><p class="mt-1 text-muted">Ganti tampilan, atau kirim chat contoh dari <a class="link" href="{{ route('inbox.simulator') }}">simulator pelanggan</a>.</p></div></template>
            <template x-if="loading && !list.length"><div class="space-y-3 p-4"><template x-for="i in 6" :key="i"><div class="h-12 animate-pulse rounded-lg bg-soft"></div></template></div></template>
            <button type="button" class="w-full py-3 text-[13px] font-semibold text-brand-text" x-show="more" x-on:click="page++; muat(false)">Muat lebih banyak</button>
        </div>
    </section>

    {{-- ------------------------------------------------ percakapan --}}
    <section class="flex min-w-0 flex-1 flex-col bg-bg" :class="!id && 'max-md:hidden'" aria-label="Percakapan" x-on:dragover.prevent x-on:drop.prevent="unggah($event.dataTransfer.files)">
        <template x-if="!c && !opening"><div class="m-auto max-w-sm px-6 text-center"><span class="mx-auto mb-3 flex size-12 items-center justify-center rounded-2xl bg-brand-soft text-brand-text"><x-i name="messages-square" class="size-6" /></span><p class="font-bold">Pilih percakapan untuk membalas</p><p class="mt-1 text-muted">Pintasan: J dan K untuk pindah chat, R untuk membalas, N untuk catatan, E untuk menyelesaikan.</p></div></template>
        <template x-if="!c && opening"><p class="m-auto text-muted">Membuka percakapan</p></template>
        <template x-if="c"><div class="flex min-h-0 flex-1 flex-col">
            <header class="flex items-center gap-2 border-b bg-panel px-3 py-2 sm:px-4">
                <button type="button" class="btn btn-ghost btn-icon btn-sm md:hidden" x-on:click="tutup()" aria-label="Kembali ke daftar"><x-i name="arrow-left" /></button>
                <button type="button" class="min-w-0 text-left" x-on:click="detail = !detail"><span class="block truncate font-bold" x-text="c.name"></span><span class="flex items-center gap-1.5 text-[12.5px] text-muted"><span class="flex size-4 items-center justify-center rounded text-white" :style="`background:${kanal[c.type]?.c}`" x-html="kanal[c.type]?.i"></span><span class="truncate" x-text="c.channel"></span><span class="badge badge-warn" x-show="c.demo" title="Kanal demo: pesan tidak benar-benar terkirim">Demo</span></span></button>
                <div class="ml-auto flex items-center gap-1.5">
                    <select class="input !min-h-[1.9rem] !w-auto max-w-36 !py-0 text-[13px] max-sm:hidden" :value="c.assignee_id || ''" x-on:change="aksi('assign', $event.target.value)" aria-label="Petugas"><option value="">Belum ditugaskan</option>@foreach ($people as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
                    <button type="button" class="btn btn-sm" x-show="c.bot" x-on:click="aksi('bot', 0)"><x-i name="hand" /> <span class="max-sm:hidden">Ambil alih</span></button>
                    <button type="button" class="btn btn-sm btn-primary" x-show="c.status !== 'resolved'" x-on:click="selesai()"><x-i name="check" /> <span class="max-sm:hidden">Selesai</span></button>
                    <button type="button" class="btn btn-sm" x-show="c.status === 'resolved'" x-on:click="aksi('reopen')"><x-i name="rotate-ccw" /> Buka lagi</button>
                    @if (izin('calls.use'))<template x-if="c.type === 'whatsapp' || c.contact.phone"><button type="button" class="btn btn-ghost btn-icon btn-sm" :aria-label="c.type === 'whatsapp' ? 'Panggilan WhatsApp' : 'Telepon'" :title="c.type === 'whatsapp' ? 'Panggilan WhatsApp' : 'Telepon'" x-on:click="c.type === 'whatsapp' ? $dispatch('telepon-wa', { conversation_id: id }) : $dispatch('telepon', { contact_id: c.contact.id })"><x-i name="phone" /></button></template>@endif
                    <x-menu>
                        @if (izin('calls.use'))<button type="button" class="menu-item" x-show="c.type === 'whatsapp' && c.contact.phone" x-on:click="$dispatch('telepon', { contact_id: c.contact.id })"><x-i name="phone-call" /> Telepon biasa</button><button type="button" class="menu-item" x-show="c.type === 'whatsapp'" x-on:click="api(`/app/telepon/izin-wa/${id}`, 'POST').then((d) => kabar(d.text)).catch((e) => kabar(e.message, true))"><x-i name="shield-check" /> Minta izin menelepon</button>@endif
                        <button type="button" class="menu-item" x-on:click="aksi('snooze', 60)"><x-i name="clock" /> Tunda 1 jam</button>
                        <button type="button" class="menu-item" x-on:click="aksi('snooze', 'besok')"><x-i name="sunrise" /> Tunda sampai besok jam 9</button>
                        <button type="button" class="menu-item" x-on:click="$dispatch('buka', 'tunda')"><x-i name="calendar-clock" /> Pilih waktu lain</button>
                        <button type="button" class="menu-item border-t" x-on:click="aksi('unread')"><x-i name="mail" /> Tandai belum dibaca</button>
                        <button type="button" class="menu-item" x-on:click="aksi('follow')"><x-i name="eye" /> Ikuti atau berhenti mengikuti</button>
                        <button type="button" class="menu-item" x-show="!c.bot" x-on:click="aksi('bot', 1)"><x-i name="bot" /> Serahkan ke bot</button>
                        @if (izin('inbox.assign'))@foreach ($teams as $id => $n)<button type="button" class="menu-item" x-on:click="aksi('team', {{ $id }})"><x-i name="users" /> Pindah ke {{ $n }}</button>@endforeach @endif
                        @foreach ($surveys as $id => $n)<button type="button" class="menu-item" x-on:click="aksi('survey', {{ $id }})"><x-i name="smile" /> Kirim survei: {{ $n }}</button>@endforeach
                        <button type="button" class="menu-item" x-show="c.can.hide" x-on:click="aksi('hide', 1)"><x-i name="eye-off" /> Sembunyikan komentar</button>
                        @if (izin('contacts.edit'))<button type="button" class="menu-item border-t text-bad" x-on:click="aksi('block')"><x-i name="ban" /> <span x-text="c.contact.blocked ? 'Buka blokir' : 'Blokir kontak'"></span></button>@endif
                        @if (izin('inbox.delete'))<button type="button" class="menu-item text-bad" x-on:click="confirm('Hapus percakapan ini beserta semua pesannya?') && api(`/app/inbox/${id}`, 'DELETE').then(() => { tutup(); muat(); })"><x-i name="trash-2" /> Hapus percakapan</button>@endif
                    </x-menu>
                    <button type="button" class="btn btn-ghost btn-icon btn-sm xl:hidden" x-on:click="detail = !detail" aria-label="Detail pelanggan"><x-i name="panel-right" /></button>
                </div>
            </header>
            <p class="flex items-center gap-2 border-b bg-panel px-4 py-1.5 text-[13px] text-info" x-show="others.length" x-cloak><x-i name="users" /><span x-text="others.map(o => o.name + (o.typing ? ' sedang mengetik balasan' : ' juga membuka chat ini')).join(', ')"></span></p>
            <p class="border-b bg-panel px-4 py-2 text-[13px] font-medium text-bad" x-show="c.channel_error" x-text="'Kanal terputus: ' + c.channel_error"></p>
            <template x-for="a in c.actions" :key="a.id"><div class="flex flex-wrap items-center gap-2 border-b bg-panel px-4 py-2 text-[13px]"><x-i name="bot" class="text-warn" /><span><b x-text="'AI ingin: ' + a.label"></b> <span class="text-muted" x-text="a.args"></span></span><span class="ml-auto flex gap-1.5" x-show="c.approve"><button type="button" class="btn btn-sm btn-primary" x-on:click="putuskan(a, true)">Setujui</button><button type="button" class="btn btn-sm" x-on:click="putuskan(a, false)">Tolak</button></span></div></template>

            <div class="scroll-thin flex-1 overflow-y-auto px-3 py-4 sm:px-5" x-ref="thread" aria-live="polite">
                <button type="button" class="link mx-auto mb-3 block text-[13px]" x-show="msgs.length >= 80" x-on:click="api(`/app/inbox/${id}?before=${msgs[0].id}`).then(d => { msgs = [...d.messages, ...msgs]; d.messages.length || kabar('Ini pesan paling awal') })">Muat pesan sebelumnya</button>
                <template x-for="(m, i) in msgs" :key="m.id"><div>
                    <p class="my-4 text-center text-xs font-medium text-muted" x-show="i === 0 || msgs[i - 1].day !== m.day" x-text="m.day"></p>
                    <template x-if="m.by === 'system' && m.dir !== 'out'"><p class="my-2 text-center text-xs text-muted"><span x-text="m.text"></span> <span class="opacity-70" x-text="m.at"></span></p></template>
                    <template x-if="!(m.by === 'system' && m.dir !== 'out')"><div class="group mb-2 flex" :class="m.dir === 'in' ? 'justify-start' : 'justify-end'">
                        <div class="relative max-w-[min(34rem,84%)]">
                            <p class="mb-0.5 text-right text-xs text-muted" x-show="m.dir !== 'in' && (i === 0 || msgs[i - 1].who !== m.who || msgs[i - 1].dir !== m.dir)"><span x-text="m.who"></span><span x-show="m.dir === 'note'"> · catatan internal</span><span x-show="m.campaign"> · broadcast</span><span x-show="m.private"> · lewat DM</span></p>
                            <div class="bubble" :class="m.dir === 'in' ? 'bubble-in' : m.dir === 'note' ? 'bubble-note' : m.by === 'ai' || m.by === 'bot' ? 'bubble-ai' : 'bubble-out'">
                                <p class="mb-0.5 text-[12.5px] font-bold text-brand-text" x-show="m.author" x-text="m.author"></p>
                                <div class="mb-1.5 border-l-2 border-current/40 pl-2 text-[12.5px] opacity-80" x-show="m.reply"><b class="block" x-text="m.reply?.who"></b><span class="line-clamp-2" x-text="m.reply?.text"></span></div>
                                <template x-for="f in m.files" :key="f.url"><div class="mb-1">
                                    <template x-if="f.type === 'image' && f.url"><a :href="f.url" target="_blank"><img :src="f.url" :alt="f.name" class="max-h-64 rounded-lg" loading="lazy" x-on:load="diBawah() && gulung()"></a></template>
                                    <template x-if="f.type === 'video' && f.url"><video :src="f.url" controls class="max-h-64 rounded-lg" preload="metadata"></video></template>
                                    <template x-if="f.type === 'audio' && f.url"><audio :src="f.url" controls class="h-10 w-60 max-w-full" preload="metadata"></audio></template>
                                    <template x-if="(f.type === 'file' && f.url) || !f.url"><a :href="f.url" target="_blank" class="flex items-center gap-2 rounded-lg bg-black/5 px-2.5 py-2 dark:bg-white/10"><x-i name="file" /><span class="min-w-0"><span class="block truncate font-medium" x-text="f.name"></span><span class="block text-xs opacity-75" x-text="f.error || f.size"></span></span></a></template>
                                </div></template>
                                <template x-if="m.location"><a class="flex items-center gap-1.5 font-medium underline" target="_blank" rel="noopener" :href="`https://maps.google.com/?q=${m.location.lat},${m.location.lng}`"><x-i name="map-pin" /><span x-text="m.location.name || 'Lihat lokasi di peta'"></span></a></template>
                                <p class="whitespace-pre-wrap break-words" x-show="m.text" x-html="tandai(m.text)"></p>
                                <p class="mt-0.5 text-[11.5px] italic opacity-70" x-show="m.auto_text">Ditulis otomatis dari pesan suara</p>
                                <template x-if="m.dir === 'in' && !m.text && c.can_transcribe && m.files[0]?.type === 'audio'"><button type="button" class="link text-[12.5px]" x-on:click="aksi('transcribe', m.id)">Tulis jadi teks</button></template>
                                <template x-if="m.cards?.length"><div class="scroll-thin mt-2 flex max-w-full gap-2 overflow-x-auto pb-1"><template x-for="(k, n) in m.cards" :key="n"><div class="w-36 shrink-0 rounded-lg border border-current/20 p-1.5 text-[12.5px]"><img :src="k.image" x-show="k.image" alt="" class="h-20 w-full rounded object-cover" loading="lazy"><p class="mt-1 line-clamp-3" x-text="k.body"></p><p class="mt-1 border-t border-current/20 pt-1 text-center font-semibold" x-show="k.buttons?.length" x-text="k.buttons?.[0]"></p></div></template></div></template>
                                <p class="mt-2 inline-flex items-center gap-1.5 rounded-lg border border-current/25 px-2.5 py-1 text-[13px] font-medium" x-show="m.form"><x-i name="clipboard-list" /><span x-text="m.form"></span></p>
                                <template x-if="m.products?.length"><div class="mt-2 space-y-1"><template x-for="p in m.products" :key="p.name"><div class="flex items-center justify-between gap-3 rounded-lg bg-black/5 px-2.5 py-1.5 dark:bg-white/10"><span class="truncate" x-text="p.name"></span><b class="whitespace-nowrap" x-text="rp(p.price)"></b></div></template></div></template>
                                <div class="mt-2 flex flex-wrap gap-1.5" x-show="m.options.length"><template x-for="o in m.options" :key="o"><span class="rounded-lg border border-current/25 px-2.5 py-1 text-[13px] font-medium" x-text="o"></span></template></div>
                                <p class="mt-2 text-xs opacity-75" x-show="m.sources?.length" x-text="'Sumber: ' + (m.sources || []).join(', ')"></p>
                                <p class="mt-1 flex items-center justify-end gap-1 text-[11px] opacity-70"><span x-text="m.when ? 'Terjadwal ' + m.when : m.at"></span>
                                    <template x-if="m.dir === 'out'"><span class="inline-flex items-center gap-0.5" :title="{ queued: 'Menunggu kirim', sending: 'Mengirim', sent: 'Terkirim', delivered: 'Sampai', read: 'Dibaca', failed: 'Gagal', scheduled: 'Terjadwal' }[m.status]"><template x-if="['queued', 'sending', 'scheduled'].includes(m.status)"><x-i name="clock" class="size-3" /></template><template x-if="m.status === 'sent'"><x-i name="check" class="size-3" /></template><template x-if="m.status === 'delivered' || m.status === 'read'"><x-i name="check-check" class="size-3" /></template><span x-show="m.status === 'read'">Dibaca</span><span x-show="m.sim">· simulasi</span></span></template></p>
                            </div>
                            <div class="mt-1 flex flex-wrap items-center gap-2 text-[12.5px] text-bad" x-show="m.status === 'failed'"><x-i name="circle-alert" /><span class="flex-1" x-text="m.error || 'Gagal terkirim'"></span><button type="button" class="font-semibold underline" x-on:click="ulang(m)">Kirim ulang</button></div>
                            <button type="button" class="mt-0.5 block text-[12.5px] font-semibold text-bad" x-show="m.status === 'scheduled'" x-on:click="batalJadwal(m)">Batalkan jadwal</button>
                            <span class="absolute -bottom-2.5 rounded-full border bg-panel px-1.5 text-[13px] shadow-sm" :class="m.dir === 'in' ? 'right-1' : 'left-1'" x-show="m.reactions.length" x-text="m.reactions.join('')"></span>
                            <div class="absolute top-0 flex rounded-lg border bg-panel opacity-0 shadow-sm focus-within:opacity-100 group-hover:opacity-100" :class="m.dir === 'in' ? 'left-full ml-1' : 'right-full mr-1'" x-show="m.dir !== 'note'">
                                <button type="button" class="p-1.5 hover:bg-soft" x-on:click="reply = m; mode = 'reply'; $refs.box.focus()" aria-label="Balas pesan ini"><x-i name="reply" class="size-3.5" /></button>
                                <template x-if="m.dir === 'in'"><span class="flex"><button type="button" class="px-1.5 hover:bg-soft" x-on:click="reaksi(m, '👍')" aria-label="Suka">👍</button><button type="button" class="px-1.5 hover:bg-soft" x-on:click="reaksi(m, '❤️')" aria-label="Cinta">❤️</button><button type="button" class="px-1.5 hover:bg-soft" x-on:click="reaksi(m, '🙏')" aria-label="Terima kasih">🙏</button></span></template>
                                <button type="button" class="p-1.5 hover:bg-soft" x-on:click="salin(m.text)" aria-label="Salin"><x-i name="copy" class="size-3.5" /></button>
                            </div>
                        </div>
                    </div></template>
                </div></template>
                <p class="mb-2 text-[13px] italic text-muted" x-show="c.typing" x-text="'Sedang mengetik: ' + c.typing"></p>
            </div>

            {{-- ------------------------------------------------ kotak balasan --}}
            <footer class="border-t bg-panel p-3">
                <div class="mb-2 flex items-center gap-2 rounded-lg bg-soft px-3 py-2 text-[13px]" x-show="undo" x-cloak><span class="flex-1 truncate">Mengirim: <b x-text="undo?.text"></b></span><button type="button" class="link" x-on:click="undo.batal()">Batalkan</button><button type="button" class="link" x-on:click="undo.langsung()">Kirim sekarang</button></div>
                <div class="mb-2 flex items-center gap-2 text-[13px]" x-show="sisaJendela()?.tutup && mode === 'reply'" x-cloak><x-i name="timer-off" class="text-warn" /><span class="flex-1"><span x-show="c.can.templates">Sudah lewat 24 jam sejak pesan terakhir pelanggan. WhatsApp hanya mengizinkan template.</span><span x-show="!c.can.templates && c.can.human">Jendela 24 jam habis. Balasan dari manusia masih bisa sampai 7 hari.</span><span x-show="!c.can.templates && !c.can.human">Jendela balasan habis. Tunggu pelanggan menulis lagi.</span></span><button type="button" class="btn btn-sm btn-primary" x-show="c.can.templates" x-on:click="tplOpen = true">Pilih template</button></div>
                <div class="mb-2 rounded-xl border border-brand/30 bg-brand-soft p-3" x-show="suggestion?.text" x-cloak><p class="mb-1 flex items-center gap-1.5 text-[13px] font-semibold text-brand-text"><x-i name="sparkles" /> Saran balasan<span class="font-normal text-muted" x-text="suggestion?.note"></span></p><p class="whitespace-pre-wrap" x-text="suggestion?.text"></p><p class="mt-1 text-xs text-muted" x-show="suggestion?.sources?.length" x-text="'Sumber: ' + (suggestion?.sources || []).join(', ')"></p><div class="mt-2 flex gap-2"><button type="button" class="btn btn-sm btn-primary" x-on:click="text = suggestion.text; suggestion = null; $nextTick(() => { ketik(); $refs.box.focus() })">Pakai</button><button type="button" class="btn btn-sm" x-on:click="suggestion = null">Tutup</button></div></div>
                <div class="mb-2 rounded-xl border p-3" x-show="tplOpen" x-cloak>
                    <div class="mb-2 flex items-center gap-2"><select class="input" x-on:change="pilihTemplate(c.templates.find(t => t.id == $event.target.value))" aria-label="Template"><option value="">Pilih template</option><template x-for="t in c.templates" :key="t.id"><option :value="t.id" x-text="t.name"></option></template></select><button type="button" class="btn btn-ghost btn-icon" x-on:click="tplOpen = false" aria-label="Tutup"><x-i name="x" /></button></div>
                    <p class="text-[13px] text-muted" x-show="!c.templates.length">Belum ada template yang disetujui untuk kanal ini. Tambahkan di menu Template pesan.</p>
                    <template x-if="tpl"><div class="space-y-2"><template x-for="(v, i) in tplVars" :key="i"><input class="input" x-model="tplVars[i]" :placeholder="'Isian ' + (i + 1)"></template><p class="whitespace-pre-wrap rounded-lg bg-soft p-2.5" x-text="tplPreview()"></p><button type="button" class="btn btn-primary" x-on:click="kirimTemplate()">Kirim template</button></div></template>
                </div>
                <div class="mb-2 rounded-xl border p-3" x-show="formOpen" x-cloak><div class="mb-2 flex items-center gap-2"><b class="flex-1">Kirim formulir WhatsApp</b><button type="button" class="btn btn-ghost btn-icon btn-sm" x-on:click="formOpen = false" aria-label="Tutup"><x-i name="x" /></button></div><div class="flex flex-wrap gap-2"><template x-for="f in c.forms" :key="f.id"><button type="button" class="btn" x-on:click="kirimForm(f)"><x-i name="clipboard-list" /> <span x-text="f.name"></span></button></template></div></div>
                <div class="mb-2 flex items-center gap-2 border-l-2 border-brand pl-2 text-[13px]" x-show="reply" x-cloak><span class="min-w-0 flex-1 truncate"><b>Membalas</b> <span class="text-muted" x-text="reply?.text"></span></span><button type="button" x-on:click="reply = null" aria-label="Batal membalas"><x-i name="x" /></button></div>
                <div class="mb-2 flex flex-wrap gap-2" x-show="files.length" x-cloak><template x-for="(f, i) in files" :key="f.path"><span class="flex items-center gap-2 rounded-lg border bg-soft py-1 pl-1.5 pr-1 text-[13px]"><template x-if="f.type === 'image'"><img :src="f.url" alt="" class="size-8 rounded object-cover"></template><span class="max-w-40 truncate" x-text="f.name"></span><button type="button" class="p-1" x-on:click="files.splice(i, 1)" aria-label="Hapus lampiran"><x-i name="x" class="size-3.5" /></button></span></template></div>
                <div class="mb-2 space-y-1.5" x-show="showOpts" x-cloak><p class="text-[13px] font-semibold">Tombol pilihan untuk pelanggan</p><div class="flex flex-wrap gap-1.5"><template x-for="(o, i) in opts" :key="i"><input class="input !w-40" maxlength="20" x-model="opts[i]" :placeholder="'Tombol ' + (i + 1)"></template><button type="button" class="btn" x-show="opts.length < 10" x-on:click="opts.push('')"><x-i name="plus" /> Tombol</button></div></div>
                <div class="relative rounded-xl border focus-within:border-brand" :class="mode === 'note' && 'bg-[color-mix(in_srgb,#facc15_14%,var(--panel))]'">
                    <div class="absolute inset-x-0 bottom-full z-10 mb-1 overflow-hidden rounded-xl border bg-panel shadow-xl" x-show="slash?.length" x-cloak><template x-for="(s, i) in slash" :key="s.id"><button type="button" class="flex w-full items-baseline gap-2 px-3 py-2 text-left" :class="i === slashIdx && 'bg-soft'" x-on:click="pakaiCepat(s)"><b class="text-brand-text" x-text="'/' + s.shortcut"></b><span class="shrink-0 font-medium" x-text="s.title"></span><span class="truncate text-[13px] text-muted" x-text="s.body"></span></button></template></div>
                    <div class="flex gap-1 px-2 pt-1.5 text-[13px] font-semibold" role="tablist">
                        <button type="button" role="tab" class="rounded-md px-2 py-1" :class="mode === 'reply' ? 'bg-brand-soft text-brand-text' : 'text-muted'" x-on:click="mode = 'reply'">Balas</button>
                        <button type="button" role="tab" class="rounded-md px-2 py-1" :class="mode === 'private' ? 'bg-brand-soft text-brand-text' : 'text-muted'" x-show="c.can.private_reply" x-on:click="mode = 'private'">Balas lewat DM</button>
                        <button type="button" role="tab" class="rounded-md px-2 py-1" :class="mode === 'note' ? 'bg-black/10 dark:bg-white/10' : 'text-muted'" x-on:click="mode = 'note'">Catatan internal</button>
                        <span class="ml-auto self-center text-xs font-medium" :class="sisaJendela()?.dekat ? 'text-warn' : 'text-muted'" x-show="sisaJendela() && !sisaJendela().tutup" x-text="sisaJendela()?.text"></span>
                    </div>
                    <textarea x-ref="box" x-model="text" rows="2" class="block max-h-56 w-full resize-none bg-transparent px-3 py-2 outline-none" x-on:input="ketik()" x-on:keydown="tombol($event)" x-on:paste="tempel($event)" :placeholder="mode === 'note' ? 'Hanya terlihat oleh tim. Ketik @nama untuk memberi tahu rekan.' : 'Tulis balasan. Ketik / untuk balasan cepat.'" aria-label="Isi pesan"></textarea>
                    <div class="flex flex-wrap items-center gap-0.5 px-1.5 pb-1.5">
                        <label class="btn btn-ghost btn-icon btn-sm" title="Lampirkan berkas"><x-i name="paperclip" /><span class="sr-only">Lampirkan berkas</span><input type="file" multiple class="hidden" x-on:change="unggah($event.target.files); $event.target.value = ''"></label>
                        <button type="button" class="btn btn-ghost btn-icon btn-sm" :class="rec && '!text-bad'" x-on:click="rekam()" :aria-label="rec ? 'Berhenti merekam' : 'Rekam suara'" title="Rekam suara"><x-i name="mic" /></button><span class="text-xs font-semibold text-bad" x-show="rec" x-text="recSec + ' dtk'"></span>
                        <x-menu align="left-0 bottom-full mb-1" label="Emoji"><x-slot:trigger><x-i name="smile" /></x-slot:trigger><div class="grid w-56 grid-cols-7 p-1 text-xl">@foreach (['😀', '😂', '😊', '😍', '🙏', '👍', '👋', '🎉', '❤️', '🔥', '✅', '⭐', '😢', '😅', '🤝', '💪', '📦', '🚚', '💳', '🕐', '📍'] as $e)<button type="button" class="rounded p-1 hover:bg-soft" x-on:click="emoji('{{ $e }}')">{{ $e }}</button>@endforeach</div></x-menu>
                        <button type="button" class="btn btn-ghost btn-icon btn-sm" x-show="c.can.templates" x-on:click="tplOpen = !tplOpen" title="Template WhatsApp" aria-label="Template WhatsApp"><x-i name="layout-template" /></button>
                        <button type="button" class="btn btn-ghost btn-icon btn-sm" x-show="c.forms?.length" x-on:click="formOpen = !formOpen" title="Formulir WhatsApp" aria-label="Formulir WhatsApp"><x-i name="clipboard-list" /></button>
                        <button type="button" class="btn btn-ghost btn-icon btn-sm" x-show="c.kind === 'dm'" x-on:click="showOpts = !showOpts; if (showOpts && !opts.length) opts = ['', '']" title="Tombol pilihan" aria-label="Tombol pilihan"><x-i name="list" /></button>
                        <x-menu align="left-0 bottom-full mb-1" label="Jadwalkan"><x-slot:trigger><x-i name="calendar-clock" /></x-slot:trigger><div class="w-60 p-2" x-on:click.stop><label class="label">Kirim pada</label><input type="datetime-local" class="input" x-model="when"><p class="hint">Kosongkan untuk mengirim sekarang.</p></div></x-menu>
                        <span class="mx-1 h-5 border-l"></span>
                        <button type="button" class="btn btn-ghost btn-sm" x-on:click="bantu('suggest')" :disabled="!!thinking"><x-i name="sparkles" /> <span x-text="thinking === 'suggest' ? 'Berpikir' : 'Saran'"></span></button>
                        <button type="button" class="btn btn-ghost btn-sm" x-on:click="bantu('summary')" :disabled="!!thinking"><x-i name="text" /> <span class="max-sm:hidden" x-text="thinking === 'summary' ? 'Meringkas' : 'Ringkas'"></span></button>
                        <template x-if="meta.ai"><x-menu align="left-0 bottom-full mb-1" label="Poles tulisan"><x-slot:trigger><x-i name="wand-sparkles" /></x-slot:trigger> @foreach (['perbaiki' => 'Perbaiki ejaan', 'ramah' => 'Lebih ramah', 'formal' => 'Lebih formal', 'singkat' => 'Lebih singkat', 'inggris' => 'Terjemahkan ke Inggris', 'indonesia' => 'Terjemahkan ke Indonesia'] as $k => $v)<button type="button" class="menu-item" x-on:click="poles('{{ $k }}')">{{ $v }}</button>@endforeach</x-menu></template>
                        <template x-if="macros.length"><x-menu align="left-0 bottom-full mb-1" label="Makro"><x-slot:trigger><x-i name="zap" /></x-slot:trigger><template x-for="m in macros" :key="m.id"><button type="button" class="menu-item" x-on:click="makro(m)" x-text="m.name"></button></template></x-menu></template>
                        <button type="button" class="btn btn-primary btn-sm ml-auto" x-on:click="kirim()" :disabled="(!text.trim() && !files.length) || sending"><span x-text="mode === 'note' ? 'Simpan catatan' : when ? 'Jadwalkan' : 'Kirim'"></span><x-i name="send" /></button>
                    </div>
                </div>
            </footer>
        </div></template>
    </section>

    {{-- ------------------------------------------------ detail pelanggan --}}
    <template x-if="c"><aside class="scroll-thin w-80 shrink-0 overflow-y-auto border-l bg-panel max-xl:fixed max-xl:inset-y-14 max-xl:right-0 max-xl:z-20 max-xl:shadow-2xl" :class="!detail && 'max-xl:hidden'" aria-label="Detail pelanggan">
        <div class="border-b p-4">
            <div class="flex items-center gap-3"><span class="flex size-12 shrink-0 items-center justify-center rounded-full font-bold text-white" :style="`background:hsl(${c.contact.hue} 38% 40%)`" x-text="c.contact.initials"></span><div class="min-w-0 flex-1"><a :href="c.contact.url" class="block truncate text-base font-bold hover:underline" x-text="c.contact.name"></a><p class="truncate text-[13px] text-muted" x-text="[c.contact.company, c.contact.city].filter(Boolean).join(', ') || c.contact.source"></p></div><button type="button" class="btn btn-ghost btn-icon btn-sm xl:hidden" x-on:click="detail = false" aria-label="Tutup detail"><x-i name="x" /></button></div>
            <p class="mt-2 text-[13px] font-semibold text-bad" x-show="c.contact.opted_out">Berhenti menerima promosi</p>
            <div class="mt-3 grid grid-cols-2 gap-1.5">
                @if (izin('deals.edit'))<button type="button" class="btn btn-sm" x-on:click="bukaBuat('deal')"><x-i name="square-kanban" /> Deal</button>@endif
                @if (izin('tickets.view'))<button type="button" class="btn btn-sm" x-on:click="bukaBuat('ticket')"><x-i name="ticket" /> Tiket</button>@endif
                @if (izin('commerce.edit'))<button type="button" class="btn btn-sm" x-on:click="bukaBuat('order')"><x-i name="shopping-bag" /> Pesanan</button>@endif
                <button type="button" class="btn btn-sm" x-on:click="bukaBuat('task')"><x-i name="calendar-check" /> Tugas</button>
            </div>
        </div>
        <div class="border-b p-4" x-show="c.summary"><p class="mb-1 flex items-center gap-1.5 font-bold"><x-i name="text" /> Ringkasan</p><p class="whitespace-pre-wrap text-[13px]" x-text="c.summary"></p></div>
        <dl class="space-y-2 border-b p-4 text-[13px]">
            @foreach (['name' => 'Nama', 'phone' => 'Nomor HP', 'email' => 'Email', 'city' => 'Kota', 'address' => 'Alamat'] as $f => $l)
                <div class="flex items-start gap-2" x-data="{ e: false, v: '' }"><dt class="w-20 shrink-0 text-muted">{{ $l }}</dt><dd class="min-w-0 flex-1"><button type="button" class="w-full break-words text-left hover:underline" x-show="!e" @if (izin('contacts.edit') && (izin('contacts.reveal') || ! in_array($f, ['phone', 'email']))) x-on:click="e = true; v = c.contact.{{ $f }} || ''; $nextTick(() => $refs.i.focus())" @endif x-text="c.contact.{{ $f }} || '-'"></button><input x-ref="i" class="input !min-h-[1.7rem] !py-0 text-[13px]" x-show="e" x-model="v" x-on:keydown.enter="e = false; c.contact.{{ $f }} = v; simpanKontak('{{ $f }}', v)" x-on:keydown.escape="e = false" x-on:blur="e = false" aria-label="{{ $l }}"></dd></div>
            @endforeach
            <div class="flex items-center gap-2"><dt class="w-20 shrink-0 text-muted">Tahap</dt><dd class="flex-1"><select class="input !min-h-[1.8rem] !py-0 text-[13px]" :value="c.contact.stage_id || ''" x-on:change="simpanKontak('stage', $event.target.value)" aria-label="Tahap pelanggan"><option value="">Belum diatur</option>@foreach ($stages as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></dd></div>
            <div class="flex items-center gap-2"><dt class="w-20 shrink-0 text-muted">Prioritas</dt><dd class="flex-1"><select class="input !min-h-[1.8rem] !py-0 text-[13px]" :value="c.priority" x-on:change="aksi('priority', $event.target.value)" aria-label="Prioritas percakapan">@foreach (\App\Models\Conversation::PRIORITIES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></dd></div>
            <div class="flex items-center gap-2"><dt class="w-20 shrink-0 text-muted">Belanja</dt><dd><b x-text="rp(c.contact.spent)"></b> <span class="text-muted" x-text="c.contact.orders + ' pesanan'"></span></dd></div>
            <div class="flex items-center gap-2"><dt class="w-20 shrink-0 text-muted">Skor, poin</dt><dd x-text="c.contact.score + ' skor, ' + c.contact.points + ' poin' + (c.contact.tier ? ' (' + c.contact.tier + ')' : '')"></dd></div>
        </dl>
        <div class="space-y-3 border-b p-4">
            <div><p class="mb-1 text-[13px] font-bold">Label kontak</p><div class="flex flex-wrap gap-1"><template x-for="t in c.contact.tags" :key="t.name"><button type="button" class="badge" :style="`background:color-mix(in srgb, ${t.color} 14%, var(--panel));color:color-mix(in srgb, ${t.color} 80%, var(--ink))`" x-on:click="aksi('tag', t.name).then(() => buka(id, false))" :title="'Lepas ' + t.name"><span x-text="t.name"></span> <x-i name="x" class="size-3" /></button></template><input class="w-28 bg-transparent text-[13px] outline-none" list="semua-label" placeholder="Tambah label" x-on:change="if ($event.target.value.trim()) { aksi('tag', $event.target.value.trim()).then(() => buka(id, false)); $event.target.value = ''; }" aria-label="Tambah label kontak"></div></div>
            <div><p class="mb-1 text-[13px] font-bold">Label percakapan</p><div class="flex flex-wrap gap-1"><template x-for="t in c.labels" :key="t"><button type="button" class="badge" x-on:click="aksi('label', t)"><span x-text="t"></span> <x-i name="x" class="size-3" /></button></template><input class="w-28 bg-transparent text-[13px] outline-none" list="semua-label" placeholder="Tambah label" x-on:change="if ($event.target.value.trim()) { aksi('label', $event.target.value.trim()); $event.target.value = ''; }" aria-label="Tambah label percakapan"></div></div>
            <datalist id="semua-label">@foreach ($tags as $n)<option value="{{ $n }}"></option>@endforeach</datalist>
        </div>
        <div class="border-b p-4 text-[13px]" x-show="c.visitor"><p class="mb-1 font-bold">Di website <span class="font-normal" :class="c.visitor?.online ? 'text-good' : 'text-muted'" x-text="c.visitor?.online ? 'sedang online' : 'sudah pergi'"></span></p><p class="truncate" x-text="c.visitor?.page"></p><p class="text-muted" x-text="(c.visitor?.visits || 0) + ' kunjungan'"></p></div>
        <div class="border-b p-4 text-[13px]" x-show="c.referral"><p class="mb-1 font-bold">Datang dari iklan</p><p x-text="c.referral?.headline || c.referral?.ad_id || c.referral?.source"></p></div>
        <template x-for="[t, rows, icon] in [['Deal', c.deals], ['Pesanan', c.orders], ['Tiket', c.tickets]]" :key="t"><div class="border-b p-4 text-[13px]" x-show="rows.length"><p class="mb-1.5 font-bold" x-text="t"></p><template x-for="r in rows" :key="r.url"><a :href="r.url" class="-mx-2 flex items-center justify-between gap-2 rounded-lg px-2 py-1.5 hover:bg-soft"><span class="min-w-0"><span class="block truncate font-medium" x-text="r.title || r.subject || r.number"></span><span class="block text-muted" x-text="r.stage || r.status"></span></span><span class="shrink-0 text-right" x-text="r.value !== undefined ? rp(r.value) : r.total !== undefined ? rp(r.total) : r.number"></span></a></template></div></template>
        <div class="p-4 text-[13px]" x-show="c.past.length"><p class="mb-1.5 font-bold">Percakapan lain</p><template x-for="p in c.past" :key="p.id"><button type="button" class="-mx-2 flex w-[calc(100%+1rem)] items-center gap-2 rounded-lg px-2 py-1.5 text-left hover:bg-soft" x-on:click="buka(p.id)"><span class="flex size-5 shrink-0 items-center justify-center rounded text-white" :style="`background:${kanal[p.type]?.c}`" x-html="kanal[p.type]?.i"></span><span class="min-w-0 flex-1 truncate" x-text="p.preview"></span><span class="shrink-0 text-muted" x-text="p.at"></span></button></template></div>
    </aside></template>

    {{-- ------------------------------------------------ dialog --}}
    <x-modal id="buat-dari-chat" title="Buat dari chat ini">
        <form class="space-y-4" x-on:submit.prevent="buat()">
            <template x-if="make.type !== 'order'"><div class="space-y-4">
                <div><label class="label">Judul</label><input class="input" x-model="make.title" required></div>
                <div x-show="make.type === 'deal'"><label class="label">Perkiraan nilai (rupiah)</label><input class="input" type="number" min="0" x-model="make.value"></div>
                <div x-show="make.type === 'task'"><label class="label">Tenggat</label><input class="input" type="datetime-local" x-model="make.due_at"></div>
                <div x-show="make.type === 'ticket'"><label class="label">Prioritas</label><select class="input" x-model="make.priority">@foreach (\App\Models\Conversation::PRIORITIES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
            </div></template>
            <template x-if="make.type === 'order'"><div class="space-y-3">
                <template x-for="(r, i) in make.items" :key="i"><div class="flex gap-2"><select class="input flex-1" x-model="r.id" aria-label="Produk"><option value="">Pilih produk</option><template x-for="p in products" :key="p.id"><option :value="p.id" x-text="p.name + ' - ' + rp(p.price) + (p.stock !== null ? ' (stok ' + p.stock + ')' : '')"></option></template></select><input class="input !w-20" type="number" min="1" x-model="r.qty" aria-label="Jumlah"></div></template>
                <button type="button" class="btn btn-sm" x-on:click="make.items.push({ id: '', qty: 1 })"><x-i name="plus" /> Produk</button>
                <div><label class="label">Alamat kirim</label><textarea class="input" x-model="make.address"></textarea></div>
                <p class="text-[13px] text-muted">Tautan invoice dan pembayaran langsung dikirim ke pelanggan di chat ini.</p>
            </div></template>
            <button class="btn btn-primary w-full" x-text="{ order: 'Buat pesanan dan kirim tautan', task: 'Buat tugas', deal: 'Buat deal', ticket: 'Buat tiket' }[make.type]"></button>
        </form>
    </x-modal>
    <x-modal id="tutup-chat" title="Selesaikan percakapan"><form class="space-y-4" x-on:submit.prevent="tutupChat()"><div><label class="label">Kategori</label><select class="input" x-model="close.category" required><option value="">Pilih kategori</option>@foreach ($categories as $k)<option>{{ $k }}</option>@endforeach</select></div><div><label class="label">Catatan penutup</label><textarea class="input" x-model="close.note"></textarea></div><button class="btn btn-primary w-full">Selesaikan</button></form></x-modal>
    <x-modal id="tunda" title="Tunda percakapan"><form class="space-y-4" x-data="{ v: '' }" x-on:submit.prevent="aksi('snooze', v); $dispatch('tutup')"><div><label class="label">Munculkan lagi pada</label><input type="datetime-local" class="input" x-model="v" required></div><button class="btn btn-primary w-full">Tunda</button></form></x-modal>
    <x-modal id="chat-baru" title="Mulai chat baru"><form method="post" action="{{ route('inbox.compose') }}" class="space-y-4">@csrf
        <x-select label="Lewat kanal" name="channel_id" required :options="$channels->whereNotIn('type', ['webchat'])->mapWithKeys(fn ($c) => [$c->id => $c->name.($c->is_demo ? ' (demo)' : '')])->all()" />
        <div class="grid gap-4 sm:grid-cols-2"><x-input label="Nomor HP" name="phone" placeholder="0812..." /><x-input label="atau email" name="email" type="email" /></div>
        <x-input label="Nama" name="name" />
        <x-textarea label="Pesan pertama" name="body" hint="WhatsApp resmi hanya mengizinkan template untuk membuka percakapan. Kosongkan lalu pilih template di layar chat." />
        <button class="btn btn-primary w-full">Mulai chat</button></form></x-modal>
</div>
<script>
    window.kanal = @js(collect(\App\Omni\ChannelTypes::all())->map(fn ($d) => ['c' => $d['color'], 'i' => '<svg class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">'.\App\View\Components\I::svg($d['icon']).'</svg>']));
</script>
</x-layout>
