<?php

namespace App\Support;

class Nav
{
    private const ALL = [
        '' => [
            ['route' => 'dashboard', 'label' => 'Ringkasan', 'icon' => 'layout-dashboard', 'match' => 'dashboard'],
            ['route' => 'inbox', 'label' => 'Inbox', 'icon' => 'messages-square', 'match' => 'inbox*', 'can' => 'inbox.view'],
        ],
        'Penjualan' => [
            ['route' => 'contacts.index', 'label' => 'Kontak', 'icon' => 'contact', 'match' => 'contacts.*', 'can' => 'contacts.view'],
            ['route' => 'companies.index', 'label' => 'Perusahaan', 'icon' => 'building-2', 'match' => 'companies.*', 'can' => 'contacts.view'],
            ['route' => 'deals.index', 'label' => 'Pipeline', 'icon' => 'square-kanban', 'match' => 'deals.*', 'can' => 'deals.view'],
            ['route' => 'quotes.index', 'label' => 'Penawaran', 'icon' => 'file-text', 'match' => 'quotes.*', 'can' => 'deals.view'],
            ['route' => 'tasks.index', 'label' => 'Tugas & kalender', 'short' => 'Tugas', 'icon' => 'calendar-check', 'match' => 'tasks.*'],
            ['route' => 'visits.index', 'label' => 'Kunjungan', 'icon' => 'map-pin', 'match' => 'visits.*', 'can' => 'deals.view'],
            ['route' => 'forms.index', 'label' => 'Formulir lead', 'icon' => 'clipboard-list', 'match' => 'forms.*|wa-forms.*', 'can' => 'campaigns.view'],
        ],
        'Layanan' => [
            ['route' => 'tickets.index', 'label' => 'Tiket', 'icon' => 'ticket', 'match' => 'tickets.*', 'can' => 'tickets.view'],
            ['route' => 'kb.index', 'label' => 'Pusat bantuan', 'icon' => 'book-open', 'match' => 'kb.*', 'can' => 'kb.edit'],
            ['route' => 'forum.index', 'label' => 'Komunitas', 'icon' => 'users-round', 'match' => 'forum.*', 'can' => 'kb.edit'],
            ['route' => 'surveys.index', 'label' => 'Survei', 'icon' => 'smile', 'match' => 'surveys.*', 'can' => 'reports.view'],
            ['route' => 'qa.index', 'label' => 'Mutu chat', 'icon' => 'badge-check', 'match' => 'qa.*', 'can' => 'qa.review'],
            ['route' => 'calls.index', 'label' => 'Telepon', 'icon' => 'phone', 'match' => 'calls.*|phone.*', 'can' => 'calls.use'],
        ],
        'Toko' => [
            ['route' => 'orders.index', 'label' => 'Pesanan', 'icon' => 'shopping-bag', 'match' => 'orders.*|subscriptions.*', 'can' => 'commerce.view'],
            ['route' => 'products.index', 'label' => 'Produk', 'icon' => 'package', 'match' => 'products.*|stock.*|market.*', 'can' => 'commerce.view'],
            ['route' => 'bookings.index', 'label' => 'Booking', 'icon' => 'calendar-clock', 'match' => 'bookings.*', 'can' => 'commerce.view'],
            ['route' => 'courses.index', 'label' => 'Kelas online', 'icon' => 'graduation-cap', 'match' => 'courses.*', 'can' => 'commerce.edit'],
            ['route' => 'loyalty.index', 'label' => 'Loyalti', 'icon' => 'gift', 'match' => 'loyalty.*', 'can' => 'commerce.view'],
        ],
        'Pemasaran & otomasi' => [
            ['route' => 'campaigns.index', 'label' => 'Broadcast', 'icon' => 'megaphone', 'match' => 'campaigns.*', 'can' => 'campaigns.view'],
            ['route' => 'templates.index', 'label' => 'Template & grup', 'icon' => 'layout-template', 'match' => 'templates.*|wa-groups.*', 'can' => 'campaigns.view'],
            ['route' => 'site.index', 'label' => 'Halaman & email', 'icon' => 'panels-top-left', 'match' => 'site.*', 'can' => 'campaigns.view'],
            ['route' => 'automation.index', 'label' => 'Otomasi', 'icon' => 'zap', 'match' => 'automation.*', 'can' => 'automation.edit'],
            ['route' => 'flows.index', 'label' => 'Alur bot', 'icon' => 'workflow', 'match' => 'flows.*', 'can' => 'automation.edit'],
            ['route' => 'ai.index', 'label' => 'Agen AI', 'icon' => 'bot', 'match' => 'ai.*', 'can' => 'automation.edit'],
        ],
        'Bisnis' => [
            ['route' => 'reports.index', 'label' => 'Laporan', 'icon' => 'chart-column', 'match' => 'reports.*', 'can' => 'reports.view'],
            ['route' => 'channels.index', 'label' => 'Kanal chat', 'icon' => 'plug', 'match' => 'channels.*', 'can' => 'settings.manage'],
            ['route' => 'settings.index', 'label' => 'Pengaturan', 'icon' => 'settings', 'match' => 'settings.*|kelola.*|team.*|integrations.*|audit.*|operator.*|apps.*', 'can' => null],
        ],
    ];

    private static function prepare(array $l): ?array
    {
        if (! empty($l['can']) && ! izin($l['can'])) {
            return null;
        }
        $l['url'] = route($l['route']);
        $l['active'] = request()->routeIs(...explode('|', $l['match']));

        return $l;
    }

    public static function items(): array
    {
        $out = [];
        foreach (self::ALL as $g => $links) {
            if ($v = array_values(array_filter(array_map([self::class, 'prepare'], $links)))) {
                $out[$g] = $v;
            }
        }

        return $out;
    }

    public static function mobile(): array
    {
        $all = collect(self::ALL)->flatten(1)->keyBy('route');

        return collect(['dashboard', 'inbox', 'contacts.index', 'deals.index', 'tasks.index', 'tickets.index'])->map(fn ($r) => self::prepare($all[$r]))->filter()->take(5)->values()->all();
    }
}
