<?php

namespace Tests;

use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Tenant::set(null);
        $this->withoutVite();
        $this->withoutDefer();
        config(['app.skip_dns_check' => true]);
        // Tidak ada tes yang boleh menghubungi layanan luar tanpa dipalsukan dulu.
        Http::preventStrayRequests();
    }

    /** Ruang kerja contoh lengkap dengan datanya. */
    protected function demo(): Workspace
    {
        $this->seed();

        return Workspace::where('is_demo', true)->firstOrFail();
    }

    /** Ruang kerja kosong tanpa data contoh, untuk menguji satu bagian saja. */
    protected function shop(string $name = 'Toko Uji', array $extra = []): Workspace
    {
        $u = User::create(['name' => 'Pemilik '.$name, 'email' => \Illuminate\Support\Str::slug($name).'@uji.test', 'password' => bcrypt('rahasia123')]);
        $w = \App\Services\Setup::workspace($name, $u, $extra);
        Tenant::set($w);

        return $w->fresh();
    }

    protected function owner(Workspace $w): User
    {
        return $w->users()->orderBy('users.id')->firstOrFail();
    }

    protected function channel(string $type, array $cred = [], array $extra = []): \App\Models\Channel
    {
        return \App\Models\Channel::create($extra + ['type' => $type, 'name' => $type, 'is_demo' => false, 'status' => 'connected', 'credentials' => $cred, 'settings' => ['verify_token' => 'rahasia-verifikasi']]);
    }

    protected function as(string $who): User
    {
        $u = User::where('email', $who.'@demo.test')->firstOrFail();
        $this->actingAs($u);

        return $u;
    }
}
