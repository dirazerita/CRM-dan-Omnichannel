<?php

namespace App\Voice;

use App\Models\Call;
use App\Models\CallLeg;

/** Penyedia telepon. Twilio untuk telepon sungguhan, Demo untuk latihan, WhatsApp untuk panggilan WhatsApp. */
interface Gateway
{
    /** Dering ke petugas, atasan, atau nomor lain. */
    public function ring(Call $call, CallLeg $leg): ?string;

    public function drop(CallLeg $leg): void;

    /** Telepon pelanggan dan masukkan ke ruang bicara. */
    public function dialCustomer(Call $call, string $step = 'pelanggan'): ?string;

    public function hangup(Call $call): void;

    public function hold(Call $call, bool $on): void;

    /** Pindahkan pelanggan ke langkah lain, misalnya pesan suara atau antrean. */
    public function send(Call $call, string $step): void;
}
