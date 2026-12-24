<x-layout title="Profil">
    <x-page title="Profil dan keamanan" />
    <div class="grid max-w-5xl gap-5 lg:grid-cols-2">
        <form method="post" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="card space-y-4 p-5">@csrf
            <h2 class="font-bold">Data Anda</h2>
            <div class="flex items-center gap-3"><x-avatar :name="$u->name" :src="$u->avatarUrl()" size="size-14" text="text-lg" /><input type="file" name="avatar" accept="image/png,image/jpeg,image/webp" class="text-[13px]" aria-label="Foto profil"></div>
            <x-input label="Nama" name="name" :value="$u->name" required />
            <div class="grid gap-4 sm:grid-cols-2"><x-input label="Email" name="email" type="email" :value="$u->email" required /><x-input label="Nomor HP" name="phone" :value="$u->phone" /></div>
            <x-input label="Jabatan" name="job_title" :value="$u->job_title" />
            <x-textarea label="Tanda tangan email" name="signature" :value="$u->signature" hint="Ditambahkan di bawah balasan email." />
            <x-select label="Batalkan kirim" name="undo" :value="$u->preferences['undo'] ?? 0" :options="[0 => 'Kirim langsung', 3 => 'Tunda 3 detik', 5 => 'Tunda 5 detik', 10 => 'Tunda 10 detik']" hint="Memberi waktu untuk membatalkan pesan yang salah kirim." />
            <x-check label="Buka chat berikutnya setelah menyelesaikan satu chat" name="auto_next" :checked="$u->preferences['auto_next'] ?? true" />
            <button class="btn btn-primary">Simpan</button>
        </form>
        <div class="space-y-5">
            <form method="post" action="{{ route('profile.password') }}" class="card space-y-4 p-5">@csrf
                <h2 class="font-bold">Kata sandi</h2>
                <x-input label="Kata sandi sekarang" name="current_password" type="password" required autocomplete="current-password" />
                <x-input label="Kata sandi baru" name="password" type="password" required autocomplete="new-password" />
                <x-input label="Ulangi kata sandi baru" name="password_confirmation" type="password" required autocomplete="new-password" />
                <button class="btn">Ganti kata sandi</button>
            </form>
            <form method="post" action="{{ route('profile.2fa') }}" class="card space-y-4 p-5">@csrf
                <div class="flex items-center justify-between"><h2 class="font-bold">Verifikasi dua langkah</h2><span class="badge {{ $u->two_factor_enabled_at ? 'badge-good' : '' }}">{{ $u->two_factor_enabled_at ? 'Aktif' : 'Belum aktif' }}</span></div>
                @if ($u->two_factor_enabled_at)
                    <x-input label="Kata sandi, untuk mematikan" name="current_password" type="password" required />
                    <button class="btn btn-danger">Matikan</button>
                @else
                    <p class="text-muted">Pindai dengan Google Authenticator atau aplikasi sejenis, lalu isi kodenya.</p>
                    <canvas x-data x-init="gambarQr($el, @js($otp))" class="rounded-lg bg-white"></canvas>
                    <p class="text-[13px] text-muted">Tidak bisa memindai? Ketik kunci ini: <code class="break-all text-ink">{{ $secret }}</code></p>
                    <x-input label="Kode 6 angka" name="code" inputmode="numeric" maxlength="7" required autocomplete="one-time-code" />
                    <button class="btn btn-primary">Aktifkan</button>
                @endif
            </form>
            <section class="card space-y-3 p-5" x-data="sambungHp()"><h2 class="font-bold">Aplikasi HP</h2>
                <p class="text-muted">Masuk di aplikasi Android atau iOS tanpa mengetik kata sandi. Berguna juga bila Anda masuk lewat SSO.</p>
                <template x-if="kode"><div><canvas x-init="gambarQr($el, tautan)" class="rounded-lg bg-white"></canvas><p class="mt-2">Pindai dengan kamera HP, atau ketik kode <b class="tabular-nums tracking-wider" x-text="kode"></b> di layar masuk aplikasi. Berlaku 5 menit dan sekali pakai.</p></div></template>
                <button type="button" class="btn" x-on:click="buat()" :disabled="sibuk"><x-i name="smartphone" /> <span x-text="kode ? 'Buat kode baru' : 'Buat kode'"></span></button></section>
            <section class="card space-y-3 p-5" x-data><h2 class="font-bold">Kalender</h2>
                <p class="text-muted">Tugas dan booking Anda bisa tampil di Google Calendar, Outlook, atau kalender HP. Salin alamat ini, lalu pilih "Tambah kalender dari URL".</p>
                <button type="button" class="btn" x-on:click="salin(@js(\App\Http\Controllers\PublicSite\CalendarController::url($u, \App\Support\Tenant::get())))"><x-i name="copy" /> Salin alamat kalender</button>
                <p class="text-[13px] text-muted">Alamat ini rahasia. Mengganti kata sandi membuat alamat lama berhenti.</p></section>
        </div>
    </div>
</x-layout>
