<?php

namespace App\Services;

use App\Models\Contact;
use App\Support\Phone;

/** Kontak dari halaman publik. Data kontak lama tidak pernah ditimpa, hanya yang kosong yang dilengkapi. */
class Visitors
{
    public static function contact(?string $name, ?string $phone, ?string $email, string $source, array $extra = []): Contact
    {
        $phone = Phone::normalize($phone);
        $email = $email ? mb_strtolower(trim($email)) : null;
        $c = ($phone ? Contact::where('phone', $phone)->first() : null) ?? ($email ? Contact::where('email', $email)->first() : null);
        $new = ! $c;
        $c ??= new Contact(['source' => $source, 'name' => $name ?: ($phone ?: ($email ?: 'Pengunjung'))]);
        foreach (['phone' => $phone, 'email' => $email] + $extra as $k => $v) {
            if (filled($v) && blank($c->$k)) {
                $c->$k = $v;
            }
        }
        $c->save();
        if ($new) {
            EventBus::fire('contact.created', ['contact' => $c]);
        }

        return $c;
    }
}
