<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\ReplyTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ReplyTemplateController
{
    private function access(Request $request, int $workspaceId): void
    {
        abort_unless(DB::table('workspace_user')->where('workspace_id', $workspaceId)->where('user_id', $request->user()->id)->exists(), 403);
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['workspace_id' => ['required', 'integer']]);
        $this->access($request, (int) $data['workspace_id']);
        return response()->json(['data' => ReplyTemplate::where('workspace_id', $data['workspace_id'])->orderBy('name')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['workspace_id' => ['required', 'integer'], 'name' => ['required', 'string', 'max:100'], 'body' => ['required', 'string', 'max:2000']]);
        $this->access($request, (int) $data['workspace_id']);
        return response()->json(['data' => ReplyTemplate::create($data)], 201);
    }

    public function update(Request $request, ReplyTemplate $template): JsonResponse
    {
        $this->access($request, (int) $template->workspace_id);
        $data = $request->validate(['name' => ['sometimes', 'string', 'max:100'], 'body' => ['sometimes', 'string', 'max:2000']]);
        $template->update($data);
        return response()->json(['data' => $template->fresh()]);
    }

    public function destroy(Request $request, ReplyTemplate $template): JsonResponse
    {
        $this->access($request, (int) $template->workspace_id);
        $template->delete();
        return response()->json(['deleted' => true]);
    }
}
