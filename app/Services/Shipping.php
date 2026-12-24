<?php

namespace App\Services;

use App\Support\Tenant;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/** Ongkir lewat RajaOngkir (Komerce). Tanpa kunci, memakai tarif rata buatan pemilik toko. */
class Shipping
{
    private const BASE = 'https://rajaongkir.komerce.id/api/v1/';

    public static function live(): bool
    {
        return (bool) Tenant::secret('rajaongkir.key') && (bool) Tenant::setting('store.origin_id');
    }

    public static function destinations(string $q): array
    {
        if (! Tenant::secret('rajaongkir.key') || mb_strlen(trim($q)) < 3) {
            return [];
        }

        return Cache::remember('ro:d:'.md5(Str::lower($q)), 86400, function () use ($q) {
            $r = Http::timeout(15)->withHeaders(['key' => Tenant::secret('rajaongkir.key')])->get(self::BASE.'destination/domestic-destination', ['search' => $q, 'limit' => 15, 'offset' => 0]);

            return collect($r->json('data') ?? [])->map(fn ($d) => ['id' => (string) $d['id'], 'label' => $d['label']])->all();
        });
    }

    /** @return list<array{courier:string,service:string,cost:int,etd:string}> */
    public static function rates(?string $destination, int $weight): array
    {
        if (! self::live()) {
            $flat = (int) Tenant::setting('store.flat_shipping', 0);

            return [['courier' => 'kurir toko', 'service' => 'Tarif rata', 'cost' => $flat, 'etd' => '']];
        }
        if (! $destination) {
            return [];
        }
        $weight = max(1, $weight);
        $couriers = Tenant::setting('store.couriers', 'jne:jnt:sicepat');

        return Cache::remember('ro:c:'.Tenant::id().":{$destination}:{$weight}:{$couriers}", 21600, function () use ($destination, $weight, $couriers) {
            $r = Http::asForm()->timeout(20)->withHeaders(['key' => Tenant::secret('rajaongkir.key')])->post(self::BASE.'calculate/domestic-cost', ['origin' => Tenant::setting('store.origin_id'), 'destination' => $destination, 'weight' => $weight, 'courier' => $couriers, 'price' => 'lowest']);
            if ($r->failed()) {
                throw new RuntimeException('Ongkir tidak bisa dihitung: '.Str::limit((string) ($r->json('meta.message') ?? $r->status()), 120));
            }

            return collect($r->json('data') ?? [])->map(fn ($d) => ['courier' => $d['code'], 'service' => $d['service'], 'cost' => (int) $d['cost'], 'etd' => (string) ($d['etd'] ?? '')])->sortBy('cost')->values()->all();
        });
    }
}
