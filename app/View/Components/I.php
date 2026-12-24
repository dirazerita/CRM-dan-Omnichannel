<?php

namespace App\View\Components;

use Illuminate\View\Component;

/** Ikon garis: <x-i name="mail" class="size-4" /> */
class I extends Component
{
    private static array $cache = [];

    public function __construct(public string $name) {}

    public static function svg(string $name): string
    {
        return self::$cache[$name] ??= @file_get_contents(resource_path('icons/'.basename($name).'.svg')) ?: '<circle cx="12" cy="12" r="9"/>';
    }

    public function render(): string
    {
        return '<svg {{ $attributes->merge([\'class\' => \'size-4 shrink-0\']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! \App\View\Components\I::svg($name) !!}</svg>';
    }
}
