<?php

namespace App\Support;

use App\Models\CustomField;

class CustomFields
{
    public static function of(string $entity)
    {
        return CustomField::where('entity', $entity)->orderBy('position')->orderBy('id')->get();
    }

    /** Validasi dan rapikan isian kolom kustom dari formulir (custom[kunci]). */
    public static function read(string $entity, ?array $input, ?array $old = null): ?array
    {
        $out = $old ?? [];
        foreach (self::of($entity) as $f) {
            if (! array_key_exists($f->key, $input ?? [])) {
                continue;
            }
            $v = is_scalar($input[$f->key]) ? trim((string) $input[$f->key]) : null;
            if ($f->is_required && ($v === null || $v === '')) {
                throw \Illuminate\Validation\ValidationException::withMessages(['custom.'.$f->key => $f->label.' wajib diisi.']);
            }
            $out[$f->key] = $v === '' || $v === null ? null : ($f->type === 'number' && is_numeric($v) ? $v + 0 : mb_substr($v, 0, 1000));
        }

        return array_filter($out, fn ($v) => $v !== null) ?: null;
    }
}
