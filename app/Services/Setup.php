<?php

namespace App\Services;

use App\Models\Channel;
use App\Models\LifecycleStage;
use App\Models\Pipeline;
use App\Models\QaCriterion;
use App\Models\Role;
use App\Models\SlaPolicy;
use App\Models\Survey;
use App\Models\User;
use App\Models\Workspace;
use App\Support\BusinessHours;
use App\Support\Permissions;
use App\Support\Tenant;
use Illuminate\Support\Str;

/** Menyiapkan ruang kerja baru supaya langsung bisa dipakai. */
class Setup
{
    public static function workspace(string $name, User $owner, array $extra = []): Workspace
    {
        $slug = Str::slug($name) ?: 'bisnis';
        $base = $slug;
        while (Workspace::where('slug', $slug)->exists()) {
            $slug = $base.'-'.Str::lower(Str::random(4));
        }
        $ws = Workspace::create(['name' => $name, 'slug' => $slug, 'settings' => ['business_hours' => BusinessHours::defaults()]] + $extra);
        Tenant::run($ws, function () use ($ws, $owner) {
            self::roles($ws);
            self::member($ws, $owner, 'owner');
            foreach ([['Lead baru', '#1d5fae', false], ['Calon pembeli', '#a8500a', false], ['Pelanggan', '#0b6b53', true], ['Pelanggan setia', '#6d28d9', true], ['Tidak aktif', '#64748b', false]] as $i => [$n, $c, $is]) {
                LifecycleStage::create(['name' => $n, 'color' => $c, 'position' => $i, 'is_customer' => $is]);
            }
            $p = Pipeline::create(['name' => 'Penjualan']);
            foreach ([['Lead masuk', 10, 3, '#64748b'], ['Dihubungi', 25, 5, '#1d5fae'], ['Penawaran', 50, 7, '#a8500a'], ['Negosiasi', 75, 7, '#6d28d9']] as $i => [$n, $prob, $rot, $c]) {
                $p->stages()->create(['name' => $n, 'probability' => $prob, 'rot_days' => $rot, 'color' => $c, 'position' => $i]);
            }
            foreach ([['Sapaan', 'Menyapa dengan ramah dan menyebut nama pelanggan.', 20], ['Kecepatan', 'Membalas pertama kali dalam 5 menit.', 30], ['Kesopanan', 'Bahasa sopan dan tidak menyalahkan pelanggan.', 20], ['Penyelesaian', 'Masalah pelanggan selesai dalam percakapan ini.', 30]] as [$n, $d, $w]) {
                QaCriterion::create(['name' => $n, 'description' => $d, 'weight' => $w]);
            }
            SlaPolicy::create(['name' => 'Mendesak', 'priority' => 'urgent', 'first_response_minutes' => 5, 'next_response_minutes' => 10, 'resolution_minutes' => 240, 'position' => 0]);
            SlaPolicy::create(['name' => 'Standar', 'first_response_minutes' => 15, 'next_response_minutes' => 30, 'resolution_minutes' => 1440, 'position' => 1]);
            Survey::create(['name' => 'Kepuasan chat', 'type' => 'csat', 'question' => 'Bagaimana layanan kami tadi?', 'follow_up' => 'Apa yang bisa kami perbaiki?', 'trigger' => 'conversation.resolved']);
            Survey::create(['name' => 'Kesediaan merekomendasikan', 'type' => 'nps', 'question' => 'Seberapa besar kemungkinan Anda merekomendasikan kami ke teman?', 'follow_up' => 'Apa alasan utama nilai Anda?', 'trigger' => 'manual']);
            Channel::create(['type' => 'webchat', 'name' => 'Live chat website', 'is_demo' => false, 'status' => 'connected', 'settings' => ['greeting' => 'Halo, ada yang bisa kami bantu?', 'position' => 'right']]);
        });

        return $ws;
    }

    public static function roles(Workspace $ws): void
    {
        foreach (Permissions::defaults() as $key => [$name, $perms]) {
            Role::firstOrCreate(['workspace_id' => $ws->id, 'key' => $key], ['name' => $name, 'permissions' => $perms, 'is_system' => true]);
        }
    }

    public static function member(Workspace $ws, User $user, string $roleKey, array $pivot = []): void
    {
        $role = Role::withoutGlobalScope('workspace')->where('workspace_id', $ws->id)->where('key', $roleKey)->firstOrFail();
        $ws->users()->syncWithoutDetaching([$user->id => ['role_id' => $role->id] + $pivot]);
        $user->forgetMembership();
        if (! $user->current_workspace_id) {
            $user->update(['current_workspace_id' => $ws->id]);
        }
    }
}
