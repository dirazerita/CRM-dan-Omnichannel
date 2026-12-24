<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

abstract class Controller
{
    protected function done(string $text = 'Tersimpan')
    {
        return request()->expectsJson() ? response()->json(['text' => $text]) : back()->with('ok', $text);
    }

    /** Aturan: ID harus milik ruang kerja aktif. */
    protected function own(string $table)
    {
        return Rule::exists($table, 'id')->where('workspace_id', Tenant::id());
    }

    protected function member()
    {
        return Rule::exists('workspace_user', 'user_id')->where('workspace_id', Tenant::id());
    }

    /** @return Collection<int, string> id => nama anggota aktif */
    protected function people(): Collection
    {
        return Tenant::get()->activeUsers()->pluck('name', 'users.id');
    }

    protected function csv(string $name, array $head, iterable $rows)
    {
        return response()->streamDownload(function () use ($head, $rows) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            fputcsv($f, $head, escape: '');
            foreach ($rows as $r) {
                // Cegah rumus berbahaya saat berkas dibuka di Excel.
                fputcsv($f, array_map(fn ($v) => is_string($v) && $v !== '' && str_contains("=+-@\t\r", $v[0]) && ! is_numeric($v) ? "'".$v : $v, $r), escape: '');
            }
            fclose($f);
        }, $name.'-'.now(tz())->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
