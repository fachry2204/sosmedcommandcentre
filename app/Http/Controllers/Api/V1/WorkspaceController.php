<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class WorkspaceController
{
    private function ownerOf(Request $request, Workspace $workspace): void
    {
        $role = DB::table('workspace_user')->where('workspace_id', $workspace->id)->where('user_id', $request->user()->id)->value('role');
        abort_if($role === null, 404);
        abort_unless($role === 'owner', 403, 'Hanya pemilik workspace yang dapat melakukan tindakan ini.');
    }

    public function update(Request $request, Workspace $workspace): JsonResponse
    {
        $this->ownerOf($request, $workspace);
        $data = $request->validate(['name' => ['required', 'string', 'min:2', 'max:120']]);
        $workspace->forceFill(['name' => $data['name']])->save();

        return response()->json(['data' => ['id' => $workspace->id, 'name' => $workspace->name, 'slug' => $workspace->slug, 'role' => 'owner']]);
    }

    /**
     * Permanently deletes a workspace and everything in it (connected accounts,
     * inbox, analytics, drafts, settings). Owner only; the exact name must be typed.
     */
    public function destroy(Request $request, Workspace $workspace): JsonResponse
    {
        $this->ownerOf($request, $workspace);
        $data = $request->validate(['confirm_name' => ['required', 'string']]);
        abort_unless(trim($data['confirm_name']) === $workspace->name, 422, 'Nama konfirmasi tidak sama dengan nama workspace.');

        DB::transaction(fn () => $workspace->delete());

        return response()->json(['deleted' => true]);
    }

    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->getAuthIdentifier();

        $workspaces = DB::table('workspaces')
            ->join('workspace_user', 'workspace_user.workspace_id', '=', 'workspaces.id')
            ->where('workspace_user.user_id', $userId)
            ->select([
                'workspaces.id',
                'workspaces.name',
                'workspaces.slug',
                'workspace_user.role',
                'workspaces.created_at',
            ])
            ->orderBy('workspaces.name')
            ->get();

        $ids = $workspaces->pluck('id');
        $members = DB::table('workspace_user')->whereIn('workspace_id', $ids)->selectRaw('workspace_id, count(*) as total')->groupBy('workspace_id')->pluck('total', 'workspace_id');
        $accounts = DB::table('channel_accounts')->whereIn('workspace_id', $ids)->selectRaw('workspace_id, count(*) as total')->groupBy('workspace_id')->pluck('total', 'workspace_id');
        $workspaces = $workspaces->map(fn ($w) => (array) $w + [
            'members_count' => (int) ($members[$w->id] ?? 0),
            'accounts_count' => (int) ($accounts[$w->id] ?? 0),
        ]);

        return response()->json(['data' => $workspaces]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
        ]);

        $workspace = DB::transaction(function () use ($request, $data): Workspace {
            $base = Str::slug($data['name']) ?: 'workspace';
            $slug = $base;
            $suffix = 2;

            while (Workspace::where('slug', $slug)->exists()) {
                $slug = $base.'-'.$suffix++;
            }

            $workspace = Workspace::create([
                'name' => $data['name'],
                'slug' => $slug,
                'owner_id' => $request->user()->id,
                'settings' => [],
            ]);

            $workspace->members()->attach($request->user()->id, ['role' => 'owner']);

            return $workspace;
        });

        return response()->json([
            'data' => [
                'id' => $workspace->id,
                'name' => $workspace->name,
                'slug' => $workspace->slug,
                'role' => 'owner',
            ],
        ], 201);
    }
}
