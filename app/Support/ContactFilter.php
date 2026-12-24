<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/** Menerjemahkan aturan segmen (field, op, value) menjadi kueri kontak. */
class ContactFilter
{
    public static function fields(): array
    {
        return [
            'name' => ['Nama', 'text'], 'phone' => ['Nomor HP', 'text'], 'email' => ['Email', 'text'], 'city' => ['Kota', 'text'],
            'source' => ['Sumber', 'text'], 'tag' => ['Label', 'tag'], 'lifecycle_stage_id' => ['Tahap pelanggan', 'stage'], 'owner_id' => ['Pemilik', 'user'],
            'score' => ['Skor lead', 'number'], 'points' => ['Poin loyalti', 'number'], 'orders_count' => ['Jumlah pesanan', 'number'], 'orders_total' => ['Total belanja', 'number'],
            'last_order_at' => ['Pesanan terakhir', 'days'], 'last_inbound_at' => ['Chat masuk terakhir', 'days'], 'last_contacted_at' => ['Terakhir dihubungi', 'days'], 'created_at' => ['Tanggal dibuat', 'days'],
            'birthday' => ['Ulang tahun', 'birthday'], 'opted_out_at' => ['Berhenti berlangganan', 'bool'], 'channel_type' => ['Punya kanal', 'channel'],
        ];
    }

    public static function ops(string $type): array
    {
        return match ($type) {
            'text' => ['is' => 'sama dengan', 'not' => 'bukan', 'contains' => 'mengandung', 'filled' => 'terisi', 'empty' => 'kosong'],
            'number' => ['gte' => 'minimal', 'lte' => 'maksimal', 'is' => 'sama dengan'],
            'days' => ['within' => 'dalam ... hari terakhir', 'older' => 'lebih dari ... hari lalu', 'empty' => 'belum pernah'],
            'birthday' => ['month' => 'bulan ini', 'today' => 'hari ini'],
            'bool' => ['filled' => 'ya', 'empty' => 'tidak'],
            default => ['is' => 'adalah', 'not' => 'bukan'],
        };
    }

    public static function apply(Builder $q, array $rules, string $match = 'all'): Builder
    {
        $fields = self::fields();
        $rules = array_filter($rules, fn ($r) => isset($r['field']) && (isset($fields[$r['field']]) || str_starts_with($r['field'], 'custom.')));
        if (! $rules) {
            return $q;
        }
        $bool = $match === 'any' ? 'or' : 'and';

        return $q->where(function (Builder $w) use ($rules, $bool) {
            foreach ($rules as $r) {
                $w->where(fn (Builder $x) => self::rule($x, $r['field'], $r['op'] ?? 'is', $r['value'] ?? null), null, null, $bool);
            }
        });
    }

    private static function rule(Builder $q, string $field, string $op, mixed $value): void
    {
        if ($field === 'tag') {
            $op === 'not'
                ? $q->whereDoesntHave('tags', fn ($t) => $t->where('tags.name', $value))
                : $q->whereHas('tags', fn ($t) => $t->where('tags.name', $value));

            return;
        }
        if ($field === 'channel_type') {
            $op === 'not'
                ? $q->whereDoesntHave('identities', fn ($t) => $t->where('channel_type', $value))
                : $q->whereHas('identities', fn ($t) => $t->where('channel_type', $value));

            return;
        }
        if ($field === 'birthday') {
            $today = now(tz());
            $q->whereMonth('birthday', $today->month);
            if ($op === 'today') {
                $q->whereDay('birthday', $today->day);
            }

            return;
        }
        $col = str_starts_with($field, 'custom.') ? 'contacts.custom->'.preg_replace('/[^a-z0-9_]/', '', substr($field, 7)) : 'contacts.'.$field;
        match ($op) {
            'not' => $q->where(fn ($x) => $x->where($col, '!=', $value)->orWhereNull($col)),
            'contains' => $q->where($col, 'like', '%'.$value.'%'),
            'filled' => $q->whereNotNull($col),
            'empty' => $q->whereNull($col),
            'gte' => $q->where($col, '>=', (float) $value),
            'lte' => $q->where($col, '<=', (float) $value),
            'within' => $q->where($col, '>=', now()->subDays((int) $value)),
            'older' => $q->where($col, '<', now()->subDays((int) $value)),
            default => $q->where($col, $value),
        };
    }
}
