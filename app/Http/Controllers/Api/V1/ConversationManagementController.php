<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\InboxItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ConversationManagementController
{
    private function authorizeWorkspace(Request $request, int $workspaceId): void
    {
        abort_unless(DB::table('workspace_user')->where('workspace_id', $workspaceId)->where('user_id', $request->user()->id)->exists(), 403);
    }

    private function itemInWorkspace(int $workspaceId, int $itemId): InboxItem
    {
        return InboxItem::query()->where('workspace_id', $workspaceId)->findOrFail($itemId);
    }

    public function members(Request $request): JsonResponse
    {
        $data = $request->validate(['workspace_id' => ['required', 'integer']]);
        $workspaceId = (int) $data['workspace_id'];
        $this->authorizeWorkspace($request, $workspaceId);

        $members = DB::table('workspace_user')
            ->join('users', 'users.id', '=', 'workspace_user.user_id')
            ->where('workspace_user.workspace_id', $workspaceId)
            ->select('users.id', 'users.name', 'users.email', 'workspace_user.role')
            ->orderBy('users.name')
            ->get();

        return response()->json(['data' => $members]);
    }

    public function update(Request $request, int $item): JsonResponse
    {
        $data = $request->validate([
            'workspace_id' => ['required', 'integer'],
            'assigned_to' => ['sometimes', 'nullable', 'integer'],
            'priority' => ['sometimes', 'in:normal,important,urgent'],
            'workflow_status' => ['sometimes', 'in:open,pending,resolved,no_reply'],
        ]);
        $workspaceId = (int) $data['workspace_id'];
        $this->authorizeWorkspace($request, $workspaceId);
        $inboxItem = $this->itemInWorkspace($workspaceId, $item);

        if (array_key_exists('assigned_to', $data) && $data['assigned_to'] !== null) {
            $isMember = DB::table('workspace_user')
                ->where('workspace_id', $workspaceId)
                ->where('user_id', $data['assigned_to'])
                ->exists();
            abort_unless($isMember, 422, 'Operator harus menjadi anggota workspace ini.');
        }

        $changes = collect($data)->only(['assigned_to', 'priority', 'workflow_status'])->all();
        $inboxItem->forceFill($changes)->save();

        return response()->json(['data' => $inboxItem->fresh()->load('assignee:id,name,email')]);
    }

    public function notes(Request $request, int $item): JsonResponse
    {
        $data = $request->validate(['workspace_id' => ['required', 'integer']]);
        $workspaceId = (int) $data['workspace_id'];
        $this->authorizeWorkspace($request, $workspaceId);
        $inboxItem = $this->itemInWorkspace($workspaceId, $item);

        $notes = DB::table('inbox_internal_notes')
            ->join('users', 'users.id', '=', 'inbox_internal_notes.user_id')
            ->where('inbox_internal_notes.inbox_item_id', $inboxItem->id)
            ->select('inbox_internal_notes.id', 'inbox_internal_notes.body', 'inbox_internal_notes.created_at', 'users.id as user_id', 'users.name as user_name')
            ->orderBy('inbox_internal_notes.created_at')
            ->get();

        return response()->json(['data' => $notes]);
    }

    public function storeNote(Request $request, int $item): JsonResponse
    {
        $data = $request->validate([
            'workspace_id' => ['required', 'integer'],
            'body' => ['required', 'string', 'min:1', 'max:5000'],
        ]);
        $workspaceId = (int) $data['workspace_id'];
        $this->authorizeWorkspace($request, $workspaceId);
        $inboxItem = $this->itemInWorkspace($workspaceId, $item);

        $noteId = DB::table('inbox_internal_notes')->insertGetId([
            'inbox_item_id' => $inboxItem->id,
            'user_id' => $request->user()->id,
            'body' => trim($data['body']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $note = DB::table('inbox_internal_notes')
            ->join('users', 'users.id', '=', 'inbox_internal_notes.user_id')
            ->where('inbox_internal_notes.id', $noteId)
            ->select('inbox_internal_notes.id', 'inbox_internal_notes.body', 'inbox_internal_notes.created_at', 'users.id as user_id', 'users.name as user_name')
            ->first();

        return response()->json(['data' => $note], 201);
    }

    public function stats(Request $request): JsonResponse
    {
        $data = $request->validate([
            'workspace_id' => ['required', 'integer'],
            'from' => ['nullable', 'date'],
            'until' => ['nullable', 'date', 'after_or_equal:from'],
            'type' => ['nullable', 'in:comment,dm'],
        ]);
        $workspaceId = (int) $data['workspace_id'];
        $this->authorizeWorkspace($request, $workspaceId);
        $type = $data['type'] ?? null;

        $query = InboxItem::query()->where('workspace_id', $workspaceId)
            ->when($type, fn ($q, $t) => $q->where('type', $t))
            ->when($data['from'] ?? null, fn ($q, $from) => $q->whereDate('created_at', '>=', $from))
            ->when($data['until'] ?? null, fn ($q, $until) => $q->whereDate('created_at', '<=', $until));

        $summary = [
            'total' => (clone $query)->count(),
            'unread' => (clone $query)->where('is_read', false)->count(),
            'unread_comments' => (clone $query)->where('is_read', false)->where('type', 'comment')->count(),
            'unread_dms' => (clone $query)->where('is_read', false)->where('type', 'dm')->count(),
            'open' => (clone $query)->where('workflow_status', 'open')->count(),
            'pending' => (clone $query)->where('workflow_status', 'pending')->count(),
            'resolved' => (clone $query)->where('workflow_status', 'resolved')->count(),
            'urgent' => (clone $query)->where('priority', 'urgent')->count(),
            'unassigned' => (clone $query)->whereNull('assigned_to')->count(),
        ];
        // The reply backlog is not limited to the selected period.
        $backlog = InboxItem::query()->where('workspace_id', $workspaceId)->when($type, fn ($q, $t) => $q->where('type', $t))->awaitingReply();
        $summary['awaiting_reply'] = (clone $backlog)->count();
        $summary['awaiting_reply_comments'] = (clone $backlog)->where('type', 'comment')->count();
        $summary['awaiting_reply_dms'] = (clone $backlog)->where('type', 'dm')->count();
        $summary['dm_window_closing'] = (clone $backlog)->where('type', 'dm')->whereBetween('occurred_at', [now()->subDay(), now()->subHours(18)])->count();

        $operators = (clone $query)->leftJoin('users', 'users.id', '=', 'inbox_items.assigned_to')
            ->selectRaw("inbox_items.assigned_to as user_id, COALESCE(users.name, 'Belum ditugaskan') as name")
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN inbox_items.workflow_status = 'resolved' THEN 1 ELSE 0 END) as resolved")
            ->groupBy('inbox_items.assigned_to', 'users.name')
            ->orderByDesc('total')
            ->get();

        return response()->json(['data' => ['summary' => $summary, 'operators' => $operators]]);
    }
}
