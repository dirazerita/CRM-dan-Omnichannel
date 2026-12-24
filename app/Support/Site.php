<?php

namespace App\Support;

use App\Models\SitePage;
use App\Models\Workspace;

/** Situs bisnis: beranda, menu, halaman, dan blog. Bisa dibuka di alamat aplikasi atau domain sendiri. */
class Site
{
    /** Tujuan menu yang sudah ada di aplikasi, selain halaman buatan sendiri. */
    public const LINKS = ['home' => 'Beranda', 'blog' => 'Blog', 'store' => 'Toko', 'booking' => 'Booking', 'help' => 'Pusat bantuan', 'forum' => 'Komunitas', 'courses' => 'Kelas online'];

    public static function url(Workspace $w, string $path = '', bool $absolute = false): string
    {
        $path = trim($path, '/');
        if ($w->site_domain) {
            $own = request()->getHost() === $w->site_domain;

            return ($own && ! $absolute ? '' : 'https://'.$w->site_domain).'/'.$path;
        }

        return url(rtrim('/situs/'.$w->slug.'/'.$path, '/'));
    }

    /** @return list<array{label:string,url:string,items:list<array{label:string,url:string}>}> */
    public static function menu(Workspace $w): array
    {
        $pages = SitePage::where('type', 'landing')->where('is_published', true)->pluck('slug', 'id');
        $one = function (array $m) use ($w, $pages): ?array {
            [$k, $v] = array_pad(explode(':', (string) ($m['to'] ?? ''), 2), 2, '');
            $url = match ($k) {
                'home' => self::url($w), 'blog' => self::url($w, 'blog'), 'store' => route('public.store', $w->slug), 'booking' => route('public.booking', $w->slug), 'help' => route('public.help', $w->slug), 'forum' => route('public.forum', $w->slug), 'courses' => route('public.courses', $w->slug),
                'page' => isset($pages[(int) $v]) ? self::url($w, $pages[(int) $v]) : null, 'url' => PageBlocks::url($v), default => null,
            };

            return $url || ! empty($m['items']) ? ['label' => (string) ($m['label'] ?? ''), 'url' => $url ?? '#'] : null;
        };
        $out = [];
        foreach ((array) $w->setting('site.menu', []) as $m) {
            $kids = array_values(array_filter(array_map($one, (array) ($m['items'] ?? []))));
            // Halaman yang ditarik kembali menjadi draf hilang sendiri dari menu.
            if (($x = $one($m)) && ($x['url'] !== '#' || $kids)) {
                $out[] = $x + ['items' => $kids];
            }
        }

        return $out;
    }

    public static function posts(int $limit = 3, ?string $category = null)
    {
        return SitePage::where('type', 'post')->where('is_published', true)->where('published_at', '<=', now())->when($category, fn ($q) => $q->where('category', $category))->latest('published_at')->limit($limit)->get();
    }
}
