<?php

namespace App\Voice;

use App\Models\Call;
use App\Models\CallLeg;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Telepon latihan. Tidak ada nomor yang benar-benar dihubungi; pelanggan diperankan di halaman Telepon latihan. */
class DemoGateway implements Gateway
{
    public function ring(Call $call, CallLeg $leg): ?string
    {
        return 'SIM'.Str::random(12);
    }

    public function drop(CallLeg $leg): void {}

    public function dialCustomer(Call $call, string $step = 'pelanggan'): ?string
    {
        return 'SIM'.Str::random(12);
    }

    public function hangup(Call $call): void {}

    public function hold(Call $call, bool $on): void {}

    public function send(Call $call, string $step): void
    {
        Cache::put('telepon-langkah:'.$call->uuid, $step, 300);
    }
}
