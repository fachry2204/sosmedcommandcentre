<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Who can do what in a workspace:
 *  - owner : everything, including changing roles; cannot be removed
 *  - admin : add members and remove members (not admins or owners)
 *  - member: view members; may remove themselves
 */
final class WorkspaceMemberController
{
    private const ROLES = ['owner', 'admin', 'member'];

    private function myRole(Request $request, Workspace $workspace): string
    {
        $role = DB::table('workspace_user')->where('workspace_id', $workspace->id)->where('user_id', $request->user()->id)->value('role');
        abort_if($role === null, 404);

        return (string) $role;
    }

    public function index(Request $request, Workspace $workspace): JsonResponse
    {
        $mine = $this->myRole($request, $workspace);

        return response()->json(['data' => [
            'my_role' => $mine,
            'can_manage' => in_array($mine, ['owner', 'admin'], true),
            'members' => $this->members($workspace),
        ]]);
    }

    public function store(Request $request, Workspace $workspace): JsonResponse
    {
        $mine = $this->myRole($request, $workspace);
        abort_unless(in_array($mine, ['owner', 'admin'], true), 403, 'Hanya owner atau admin yang dapat menambah anggota.');

        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:190'],
            'role' => ['required', Rule::in(['admin', 'member'])],
            'name' => ['nullable', 'string', 'max:120'],
            'username' => ['nullable', 'string', 'alpha_dash', 'min:3', 'max:60'],
            'password' => ['nullable', 'string', 'min:12', 'max:200'],
        ]);
        $email = Str::lower($data['email']);
        // Only owners may grant admin rights.
        abort_if($data['role'] === 'admin' && $mine !== 'owner', 403, 'Hanya owner yang dapat memberi peran admin.');

        $user = User::query()->where('email', $email)->first();
        if ($user) {
            abort_if(DB::table('workspace_user')->where('workspace_id', $workspace->id)->where('user_id', $user->id)->exists(), 422, 'Pengguna ini sudah menjadi anggota.');
        } else {
            // A new account: needs a name and a password the owner gives to the person.
            abort_if(blank($data['name'] ?? null) || blank($data['password'] ?? null), 422, 'Untuk akun baru, isi nama dan kata sandi awal.');
            $username = Str::lower($data['username'] ?? Str::before($email, '@'));
            abort_if(User::query()->where('username', $username)->exists(), 422, 'Username sudah dipakai. Pilih username lain.');
            $user = User::create(['name' => $data['name'], 'username' => $username, 'email' => $email, 'password' => $data['password']]);
        }

        DB::table('workspace_user')->insert(['workspace_id' => $workspace->id, 'user_id' => $user->id, 'role' => $data['role'], 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['data' => ['members' => $this->members($workspace), 'created_account' => $user->wasRecentlyCreated]], 201);
    }

    public function updateRole(Request $request, Workspace $workspace, User $user): JsonResponse
    {
        abort_unless($this->myRole($request, $workspace) === 'owner', 403, 'Hanya owner yang dapat mengubah peran.');
        $data = $request->validate(['role' => ['required', Rule::in(['admin', 'member'])]]);
        $current = $this->roleOf($workspace, $user);
        abort_if($current === 'owner', 422, 'Peran owner tidak dapat diubah.');
        abort_if($user->id === $request->user()->id, 422, 'Anda tidak dapat mengubah peran sendiri.');

        DB::table('workspace_user')->where('workspace_id', $workspace->id)->where('user_id', $user->id)->update(['role' => $data['role'], 'updated_at' => now()]);

        return response()->json(['data' => ['members' => $this->members($workspace)]]);
    }

    public function destroy(Request $request, Workspace $workspace, User $user): JsonResponse
    {
        $mine = $this->myRole($request, $workspace);
        $target = $this->roleOf($workspace, $user);
        $self = $user->id === $request->user()->id;

        abort_if($target === 'owner', 422, 'Owner tidak dapat dikeluarkan dari workspace.');
        if (!$self) {
            abort_unless($mine === 'owner' || ($mine === 'admin' && $target === 'member'), 403, 'Anda tidak dapat mengeluarkan anggota ini.');
        }

        DB::table('workspace_user')->where('workspace_id', $workspace->id)->where('user_id', $user->id)->delete();

        return response()->json(['data' => ['members' => $this->members($workspace), 'left' => $self]]);
    }

    private function roleOf(Workspace $workspace, User $user): string
    {
        $role = DB::table('workspace_user')->where('workspace_id', $workspace->id)->where('user_id', $user->id)->value('role');
        abort_if($role === null, 404, 'Pengguna bukan anggota workspace ini.');

        return (string) $role;
    }

    /** @return list<array<string,mixed>> */
    private function members(Workspace $workspace): array
    {
        return DB::table('workspace_user')->join('users', 'users.id', '=', 'workspace_user.user_id')
            ->where('workspace_user.workspace_id', $workspace->id)
            ->orderByRaw("CASE workspace_user.role WHEN 'owner' THEN 0 WHEN 'admin' THEN 1 ELSE 2 END")->orderBy('users.name')
            ->get(['users.id', 'users.name', 'users.username', 'users.email', 'workspace_user.role', 'workspace_user.created_at'])
            ->map(fn ($m) => ['id' => $m->id, 'name' => $m->name, 'username' => $m->username, 'email' => $m->email, 'role' => $m->role, 'joined_at' => $m->created_at])
            ->values()->all();
    }
}
