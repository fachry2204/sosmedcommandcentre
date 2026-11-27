<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\InboxItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class InboxController
{
    private function ensureWorkspaceAccess(Request $request, int $workspaceId): void
    {
        abort_unless(DB::table('workspace_user')->where('workspace_id', $workspaceId)->where('user_id', $request->user()->id)->exists(), 403);
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'workspace_id' => ['required', 'integer'],
            'type' => ['nullable', 'in:comment,dm,mention'],
            'status' => ['nullable', 'in:unanswered,answered,archived'],
            'unread' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $workspaceId = (int) $data['workspace_id'];
        $this->ensureWorkspaceAccess($request, $workspaceId);

        $items = InboxItem::query()->where('workspace_id', $workspaceId)
            ->when($data['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
            ->when($data['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when(array_key_exists('unread', $data), fn ($query) => $query->where('is_read', !$data['unread']))
            ->with('channelAccount:id,provider,username,display_name')
            ->orderByDesc('occurred_at')
            ->paginate($data['per_page'] ?? 30);

        return response()->json($items);
    }

    public function markRead(Request $request, InboxItem $item): JsonResponse
    {
        $this->ensureWorkspaceAccess($request, (int) $item->workspace_id);
        $item->forceFill(['is_read' => true])->save();
        return response()->json(['data' => $item->fresh()]);
    }
}
