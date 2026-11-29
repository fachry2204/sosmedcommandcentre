<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\ContentDraft;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class DraftController
{
    private function access(Request $request, int $workspaceId): void
    {
        abort_unless(DB::table('workspace_user')->where('workspace_id', $workspaceId)->where('user_id', $request->user()->id)->exists(), 403);
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['workspace_id' => ['required', 'integer']]);
        $this->access($request, (int) $data['workspace_id']);
        return response()->json(['data' => ContentDraft::where('workspace_id', $data['workspace_id'])->latest()->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['workspace_id' => ['required', 'integer'], 'format' => ['required', 'in:reels,carousel,photo,story'], 'title' => ['required', 'string', 'max:180'], 'caption' => ['nullable', 'string', 'max:2200'], 'media' => ['nullable', 'array'], 'scheduled_at' => ['nullable', 'date']]);
        $this->access($request, (int) $data['workspace_id']);
        $draft = ContentDraft::create($data + ['status' => 'draft']);
        return response()->json(['data' => $draft], 201);
    }

    public function update(Request $request, ContentDraft $draft): JsonResponse
    {
        $this->access($request, (int) $draft->workspace_id);
        $data = $request->validate(['format' => ['sometimes', 'in:reels,carousel,photo,story'], 'title' => ['sometimes', 'string', 'max:180'], 'caption' => ['nullable', 'string', 'max:2200'], 'media' => ['nullable', 'array'], 'scheduled_at' => ['nullable', 'date'], 'status' => ['sometimes', 'in:draft,scheduled,archived']]);
        $draft->update($data);
        return response()->json(['data' => $draft->fresh()]);
    }

    public function destroy(Request $request, ContentDraft $draft): JsonResponse
    {
        $this->access($request, (int) $draft->workspace_id);
        $draft->delete();
        return response()->json(['deleted' => true]);
    }
}
