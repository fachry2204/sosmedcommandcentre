<?php

namespace App\\Http\\Controllers\\Api\\V1;

use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;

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
}
