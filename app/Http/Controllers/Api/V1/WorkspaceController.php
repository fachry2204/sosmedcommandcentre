<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class WorkspaceController
{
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
