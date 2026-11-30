<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ResolvesInstagramAccount;
use App\Models\AnalyticsAlert;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AlertController
{
    use ResolvesInstagramAccount;

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['workspace_id' => ['required', 'integer']]);
        $this->authorizeWorkspace($request, (int) $data['workspace_id']);
        $query = AnalyticsAlert::query()->where('workspace_id', (int) $data['workspace_id']);

        return response()->json([
            'data' => (clone $query)->latest()->limit(30)->get(),
            'unread' => (clone $query)->whereNull('read_at')->count(),
        ]);
    }

    public function markRead(Request $request): JsonResponse
    {
        $data = $request->validate(['workspace_id' => ['required', 'integer'], 'ids' => ['nullable', 'array'], 'ids.*' => ['integer']]);
        $this->authorizeWorkspace($request, (int) $data['workspace_id']);
        $query = AnalyticsAlert::query()->where('workspace_id', (int) $data['workspace_id'])->whereNull('read_at');
        if (!empty($data['ids'])) $query->whereIn('id', $data['ids']);

        return response()->json(['updated' => $query->update(['read_at' => now()])]);
    }
}
