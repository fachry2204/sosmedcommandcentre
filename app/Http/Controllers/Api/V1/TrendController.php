<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ResolvesInstagramAccount;
use App\Services\Trends\TrendService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class TrendController
{
    use ResolvesInstagramAccount;

    public function __construct(private readonly TrendService $trends) {}

    public function competitors(Request $request): JsonResponse
    {
        $data = $request->validate(['workspace_id' => ['required', 'integer']]);
        $this->authorizeWorkspace($request, (int) $data['workspace_id']);

        return response()->json(['data' => $this->trends->competitorTrends((int) $data['workspace_id'])]);
    }

    /** Tracked hashtags with their latest posts. Results are cached, so opening the page does not spend search quota. */
    public function hashtags(Request $request): JsonResponse
    {
        $data = $request->validate(['workspace_id' => ['required', 'integer']]);
        $workspaceId = (int) $data['workspace_id'];
        $this->authorizeWorkspace($request, $workspaceId);
        $account = $this->instagramAccount($request);
        $tags = $this->trends->trackedTags($workspaceId);

        if (!$account || $account->status !== 'connected') {
            return response()->json(['data' => ['tags' => array_map(fn ($t) => ['tag' => '#'.$t, 'status' => 'error', 'reason' => 'instagram_account_not_connected', 'top' => [], 'recent' => []], $tags), 'limit' => TrendService::MAX_TRACKED]]);
        }

        return response()->json(['data' => [
            'tags' => array_map(fn ($t) => $this->trends->hashtagPosts($account, $t), $tags),
            'limit' => TrendService::MAX_TRACKED,
        ]]);
    }

    public function addHashtag(Request $request): JsonResponse
    {
        $data = $request->validate(['workspace_id' => ['required', 'integer'], 'tag' => ['required', 'string', 'max:40']]);
        $workspaceId = (int) $data['workspace_id'];
        $this->authorizeWorkspace($request, $workspaceId);
        $tag = TrendService::normalizeTag($data['tag']);
        abort_unless($tag !== null, 422, 'Hashtag hanya boleh huruf, angka, dan garis bawah (2–30 karakter).');

        $tags = $this->trends->trackedTags($workspaceId);
        if (!in_array($tag, $tags, true)) {
            abort_if(count($tags) >= TrendService::MAX_TRACKED, 422, 'Maksimal '.TrendService::MAX_TRACKED.' hashtag dipantau. Hapus salah satu dahulu.');
            $tags[] = $tag;
            $this->trends->saveTrackedTags($workspaceId, $tags);
        }

        return $this->hashtags($request);
    }

    public function removeHashtag(Request $request): JsonResponse
    {
        $data = $request->validate(['workspace_id' => ['required', 'integer'], 'tag' => ['required', 'string', 'max:40']]);
        $workspaceId = (int) $data['workspace_id'];
        $this->authorizeWorkspace($request, $workspaceId);
        $tag = TrendService::normalizeTag($data['tag']) ?? '';
        $this->trends->saveTrackedTags($workspaceId, array_values(array_filter($this->trends->trackedTags($workspaceId), fn ($t) => $t !== $tag)));

        return response()->json(['deleted' => true]);
    }
}
