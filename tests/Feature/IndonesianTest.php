<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IndonesianTest extends TestCase
{
    use RefreshDatabase;

    public function test_semua_pesan_kesalahan_formulir_ada_terjemahannya(): void
    {
        $en = require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php');
        $id = require lang_path('id/validation.php');
        $this->assertSame([], array_values(array_diff(array_keys($en), array_keys($id))));
        $this->shop();
        $this->from('/masuk')->post('/masuk', [])->assertSessionHasErrors(['email' => 'Email wajib diisi.', 'password' => 'Kata sandi wajib diisi.']);
    }

    public function test_email_lupa_sandi_berbahasa_indonesia(): void
    {
        $this->shop();
        $u = User::first();
        $m = (new ResetPassword('abc'))->toMail($u);
        $this->assertStringContainsString('Atur ulang kata sandi', $m->subject);
        $html = (string) $m->render();
        $this->assertStringNotContainsString("If you're having trouble", $html);
        $this->assertStringNotContainsString('All rights reserved', $html);
    }
}
