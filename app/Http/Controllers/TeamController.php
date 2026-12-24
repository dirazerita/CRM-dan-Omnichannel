<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use App\Support\Audit;
use App\Support\Permissions;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class TeamController extends Controller
{
    public function index()
    {
        return view('team.index', ['rows' => Tenant::get()->users()->orderBy('name')->get(), 'roles' => $this->assignable()]);
    }

    /** Hanya pemilik yang boleh mengangkat pemilik lain. */
    private function assignable()
    {
        return Role::orderBy('id')->get()->when(! $this->isOwner(), fn ($c) => $c->where('key', '!=', 'owner'))->pluck('name', 'id');
    }

    private function isOwner(): bool
    {
        return $this->roleKey(auth()->id()) === 'owner';
    }

    private function roleKey(int $user): ?string
    {
        return DB::table('workspace_user')->join('roles', 'roles.id', '=', 'workspace_user.role_id')->where('workspace_user.workspace_id', Tenant::id())->where('user_id', $user)->value('roles.key');
    }

    private function role(int $id): Role
    {
        abort_unless($this->assignable()->has($id), 403, 'Hanya pemilik yang bisa memberi peran itu.');

        return Role::findOrFail($id);
    }

    public function store(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:100', 'email' => 'required|email|max:190', 'phone' => 'nullable|string|max:30', 'role_id' => ['required', 'integer']]);
        $role = $this->role((int) $d['role_id']);
        \App\Support\Quota::check('members');
        $ws = Tenant::get();
        $email = mb_strtolower($d['email']);
        $u = User::where('email', $email)->first();
        abort_if($u && $ws->users()->where('users.id', $u->id)->exists(), 422, 'Orang ini sudah menjadi anggota.');
        $pass = null;
        if (! $u) {
            $pass = Str::password(12, symbols: false);
            $u = User::create(['name' => $d['name'], 'email' => $email, 'phone' => $d['phone'] ?? null, 'password' => Hash::make($pass)]);
        }
        $ws->users()->attach($u->id, ['role_id' => $role->id]);
        if (! $u->current_workspace_id) {
            $u->update(['current_workspace_id' => $ws->id]);
        }
        Audit::log('tambah', $u, 'Menambah anggota '.$u->name.' sebagai '.$role->name);

        return $pass ? back()->with('akses', ['email' => $email, 'sandi' => $pass]) : $this->done($u->name.' sudah punya akun, jadi langsung bisa membuka ruang kerja ini dengan sandinya sendiri.');
    }

    private function target(int $id): User
    {
        $u = Tenant::get()->users()->where('users.id', $id)->firstOrFail();
        abort_if($this->roleKey($id) === 'owner' && ! $this->isOwner(), 403, 'Hanya pemilik yang bisa mengubah pemilik lain.');

        return $u;
    }

    public function update(Request $r, int $id)
    {
        $u = $this->target($id);
        $d = $r->validate(['role_id' => 'required|integer', 'is_active' => 'boolean', 'max_chats' => 'nullable|integer|between:0,500', 'skills' => 'nullable|string|max:500', 'phone' => 'nullable|string|max:30']);
        $role = $this->role((int) $d['role_id']);
        $active = $r->boolean('is_active');
        if ($this->roleKey($id) === 'owner' && ($role->key !== 'owner' || ! $active)) {
            $left = DB::table('workspace_user')->join('roles', 'roles.id', '=', 'workspace_user.role_id')->where('workspace_user.workspace_id', Tenant::id())->where('roles.key', 'owner')->where('is_active', true)->where('user_id', '!=', $id)->count();
            abort_unless($left, 422, 'Harus ada paling sedikit satu pemilik yang aktif.');
        }
        Tenant::get()->users()->updateExistingPivot($id, ['role_id' => $role->id, 'is_active' => $active, 'max_chats' => $d['max_chats'] ?? 0, 'skills' => json_encode(array_values(array_filter(array_map('trim', explode(',', (string) ($d['skills'] ?? ''))))))]);
        $u->forgetMembership();
        Audit::log('ubah', $u, 'Mengubah anggota '.$u->name.': '.$role->name.($active ? '' : ', nonaktif'));

        return $this->done('Anggota disimpan');
    }

    public function resetPassword(int $id)
    {
        $u = $this->target($id);
        // Akun yang juga dipakai di bisnis lain bukan milik bisnis ini, jadi sandinya hanya bisa diganti pemiliknya.
        abort_if(DB::table('workspace_user')->where('user_id', $id)->where('workspace_id', '!=', Tenant::id())->exists(), 422, 'Akun ini juga dipakai di bisnis lain. Minta orangnya memakai menu Lupa sandi.');
        $pass = Str::password(12, symbols: false);
        $u->forceFill(['password' => Hash::make($pass), 'remember_token' => null])->save();
        DB::table('sessions')->where('user_id', $id)->when($id === auth()->id(), fn ($q) => $q->where('id', '!=', session()->getId()))->delete();
        Audit::log('ubah', $u, 'Mengganti sandi '.$u->name);

        return back()->with('akses', ['email' => $u->email, 'sandi' => $pass]);
    }

    public function roles()
    {
        return view('team.roles', ['roles' => Role::orderBy('id')->get(), 'groups' => Permissions::groups(), 'counts' => DB::table('workspace_user')->where('workspace_id', Tenant::id())->selectRaw('role_id, count(*) n')->groupBy('role_id')->pluck('n', 'role_id')]);
    }

    public function saveRole(Request $r, ?Role $role = null)
    {
        $d = $r->validate(['name' => 'required|string|max:60', 'permissions' => 'nullable|array', 'permissions.*' => 'in:'.implode(',', array_keys(Permissions::flat()))]);
        abort_if($role?->key === 'owner', 422, 'Peran Pemilik selalu punya semua izin.');
        $perms = array_values($d['permissions'] ?? []);
        // Tidak boleh membuat peran yang izinnya lebih luas daripada izin pembuatnya.
        abort_if(array_filter($perms, fn ($p) => ! izin($p)), 403, 'Anda tidak bisa memberi izin yang tidak Anda miliki.');
        $x = $role?->exists ? $role : new Role(['key' => 'kustom-'.Str::lower(Str::random(6)), 'is_system' => false]);
        $x->fill(['name' => $d['name'], 'permissions' => $perms])->save();
        Audit::log('ubah', $x, 'Menyimpan peran '.$x->name);

        return $this->done('Peran disimpan');
    }

    public function deleteRole(Role $role)
    {
        abort_if($role->is_system, 422, 'Peran bawaan tidak bisa dihapus.');
        abort_if(DB::table('workspace_user')->where('role_id', $role->id)->exists(), 422, 'Pindahkan dulu anggota yang memakai peran ini.');
        $role->delete();

        return $this->done('Peran dihapus');
    }
}
