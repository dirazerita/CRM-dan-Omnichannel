<?php

namespace App\Support;

/** Daftar izin dan peran bawaan. */
class Permissions
{
    public static function groups(): array
    {
        return [
            'Inbox' => [
                'inbox.view' => 'Buka inbox dan membalas chat',
                'inbox.all' => 'Lihat semua percakapan (bukan hanya miliknya)',
                'inbox.assign' => 'Menugaskan percakapan ke orang lain',
                'inbox.delete' => 'Hapus percakapan',
            ],
            'Kontak & penjualan' => [
                'contacts.view' => 'Lihat kontak dan perusahaan',
                'contacts.edit' => 'Tambah dan ubah kontak',
                'contacts.delete' => 'Hapus dan gabung kontak',
                'contacts.export' => 'Ekspor dan impor kontak',
                'contacts.reveal' => 'Lihat nomor dan email tanpa disamarkan',
                'deals.view' => 'Lihat pipeline dan deal',
                'deals.edit' => 'Ubah deal, penawaran, dan tugas',
                'deals.all' => 'Lihat deal milik semua orang',
                'quotes.approve' => 'Menyetujui penawaran dengan diskon besar',
            ],
            'Layanan' => [
                'tickets.view' => 'Lihat dan menangani tiket',
                'calls.use' => 'Menelepon dan menerima telepon',
                'calls.monitor' => 'Pantau antrean telepon, dengarkan, dan lihat laporannya',
                'kb.edit' => 'Kelola pusat bantuan',
                'qa.review' => 'Menilai kualitas percakapan',
            ],
            'Toko & booking' => [
                'commerce.view' => 'Lihat produk, pesanan, dan booking',
                'commerce.edit' => 'Ubah produk, pesanan, dan booking',
                'payments.verify' => 'Memverifikasi pembayaran',
            ],
            'Kampanye & otomasi' => [
                'campaigns.view' => 'Lihat kampanye',
                'campaigns.send' => 'Membuat dan mengirim broadcast',
                'automation.edit' => 'Kelola otomasi, alur bot, dan agen AI',
                'ai.approve' => 'Menyetujui tindakan AI',
            ],
            'Laporan & admin' => [
                'reports.view' => 'Lihat laporan',
                'settings.manage' => 'Kelola pengaturan, kanal, dan integrasi',
                'team.manage' => 'Kelola anggota, tim, dan peran',
                'audit.view' => 'Lihat catatan audit',
            ],
        ];
    }

    public static function flat(): array
    {
        return array_merge(...array_values(self::groups()));
    }

    /** Peran bawaan: kunci => [nama, izin]. */
    public static function defaults(): array
    {
        $all = array_keys(self::flat());
        $cs = ['inbox.view', 'contacts.view', 'contacts.edit', 'contacts.reveal', 'tickets.view', 'commerce.view', 'commerce.edit', 'deals.view', 'calls.use'];

        return [
            'owner' => ['Pemilik', $all],
            'admin' => ['Admin', $all],
            'supervisor' => ['Supervisor', array_values(array_diff($all, ['settings.manage', 'team.manage']))],
            'agent' => ['Agen CS', $cs],
            'sales' => ['Sales', array_merge($cs, ['deals.edit', 'campaigns.view'])],
            'viewer' => ['Hanya lihat', ['contacts.view', 'deals.view', 'deals.all', 'campaigns.view', 'commerce.view', 'reports.view']],
        ];
    }
}
