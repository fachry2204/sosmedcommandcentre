<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AuthController
{
    public function register(Request $request): JsonResponse
    {
        abort_unless(config('app.allow_registration'), 403, 'Registrasi publik sedang dinonaktifkan.');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'username' => ['required', 'alpha_dash', 'min:3', 'max:60', 'unique:users,username'],
            'email' => ['required', 'email:rfc', 'max:190', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
            'workspace_name' => ['required', 'string', 'max:120'],
        ]);

        [$user, $workspace] = DB::transaction(function () use ($data): array {
            $user = User::create(['name' => $data['name'], 'username' => Str::lower($data['username']), 'email' => Str::lower($data['email']), 'password' => $data['password']]);
            $workspace = Workspace::create([
                'name' => $data['workspace_name'],
                'slug' => Str::slug($data['workspace_name']).'-'.Str::lower(Str::random(6)),
                'owner_id' => $user->id,
                'settings' => [],
            ]);
            $workspace->members()->attach($user->id, ['role' => 'owner']);
            return [$user, $workspace];
        });

        $token = $user->createToken('command-center')->plainTextToken;

        return response()->json(['data' => ['user' => $user, 'workspace' => $workspace, 'token' => $token]], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate(['username' => ['required', 'string', 'max:60'], 'password' => ['required', 'string']]);
        $user = User::where('username', Str::lower($data['username']))->first();

        if (!$user || !Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['username' => ['Username atau password tidak sesuai.']]);
        }

        return response()->json(['data' => ['user' => $user, 'token' => $user->createToken('command-center')->plainTextToken]]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => ['user' => $request->user(), 'workspaces' => $request->user()->workspaces()->get()]]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();
        return response()->json(['message' => 'Berhasil keluar.']);
    }
}
