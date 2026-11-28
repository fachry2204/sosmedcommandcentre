<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\ChannelAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class InstagramMediaController
{
    private function account(Request $request): ?ChannelAccount
    {
        $data = $request->validate([
            'workspace_id' => ['required', 'integer'],
            'account_id' => ['nullable', 'integer'],
        ]);
        abort_unless(DB::table('workspace_user')->where('workspace_id', (int) $data['workspace_id'])->where('user_id', $request->user()->id)->exists(), 403);

        $query = ChannelAccount::query()->where('workspace_id', (int) $data['workspace_id'])->where('provider', 'instagram');
        if (!empty($data['account_id'])) $query->whereKey((int) $data['account_id']);
        return $query->first();
    }

    private function unavailable(string $reason, ?ChannelAccount $account = null, int $status = 200): JsonResponse
    {
        return response()->json(['data' => [
            'available' => false,
            'reason' => $reason,
            'account' => $account ? ['id' => $account->id, 'username' => $account->username] : null,
            'items' => [],
        ]], $status);
    }

    public function index(Request $request): JsonResponse
    {
        $account = $this->account($request);
        if (!$account) return $this->unavailable('instagram_account_not_connected');
        if ($account->status !== 'connected' || blank($account->token_ciphertext)) return $this->unavailable('instagram_account_disconnected', $account);

        $data = $request->validate(['limit' => ['nullable', 'integer', 'min:1', 'max:50'], 'after' => ['nullable', 'string', 'max:512']]);
        $limit = (int) ($data['limit'] ?? 20);

        try {
            $response = Http::acceptJson()->withToken($account->token_ciphertext)->timeout(20)->get(
                'https://graph.instagram.com/'.config('services.meta.graph_version', 'v27.0').'/'.$account->external_account_id.'/media',
                [
                    'fields' => 'id,media_type,media_url,thumbnail_url,permalink,timestamp,like_count,comments_count',
                    'limit' => $limit,
                    ...(!empty($data['after']) ? ['after' => $data['after']] : []),
                ]
            );

            if (!$response->successful()) {
                $code = (int) $response->json('error.code', 0);
                Log::warning('Instagram media list failed', ['channel_account_id' => $account->id, 'http_status' => $response->status(), 'meta_error_code' => $code]);
                return $this->unavailable(in_array($code, [190, 102], true) ? 'instagram_reauthorization_required' : ($code === 200 ? 'instagram_media_permission_missing' : 'instagram_media_unavailable'), $account);
            }

            return response()->json(['data' => [
                'available' => true,
                'reason' => null,
                'account' => ['id' => $account->id, 'username' => $account->username],
                'items' => $response->json('data', []),
                'paging' => ['next' => !empty($response->json('paging.next')), 'after' => $response->json('paging.cursors.after')],
                'fetched_at' => now()->toIso8601String(),
            ]]);
        } catch (\Throwable $exception) {
            Log::warning('Instagram media list exception', ['channel_account_id' => $account->id, 'message' => $exception->getMessage()]);
            return $this->unavailable('instagram_media_unavailable', $account, 502);
        }
    }

    public function insights(Request $request, string $mediaId): JsonResponse
    {
        abort_unless(preg_match('/^[0-9]{5,40}$/', $mediaId) === 1, 404);
        $account = $this->account($request);
        if (!$account) return $this->unavailable('instagram_account_not_connected');
        if ($account->status !== 'connected' || blank($account->token_ciphertext)) return $this->unavailable('instagram_account_disconnected', $account);

        try {
            $base = 'https://graph.instagram.com/'.config('services.meta.graph_version', 'v27.0');
            $media = Http::acceptJson()->withToken($account->token_ciphertext)->timeout(20)->get($base.'/'.$account->external_account_id.'/media', [
                'fields' => 'id',
                'limit' => 50,
            ]);
            if (!$media->successful()) return $this->unavailable('instagram_media_unavailable', $account);
            $belongsToAccount = collect($media->json('data', []))->contains(fn (array $item) => (string) ($item['id'] ?? '') === $mediaId);
            if (!$belongsToAccount) return response()->json(['message' => 'Konten tidak ditemukan pada akun Instagram workspace ini.'], 404);

            $response = Http::acceptJson()->withToken($account->token_ciphertext)->timeout(20)->get($base.'/'.$mediaId.'/insights', [
                'metric' => 'views,reach,likes,comments,shares,saved,total_interactions',
            ]);

            if (!$response->successful()) {
                $code = (int) $response->json('error.code', 0);
                Log::info('Instagram media insights unavailable', ['channel_account_id' => $account->id, 'media_id' => $mediaId, 'http_status' => $response->status(), 'meta_error_code' => $code]);
                return response()->json(['data' => [
                    'available' => false,
                    'reason' => in_array($code, [190, 102], true) ? 'instagram_reauthorization_required' : ($code === 200 ? 'instagram_insights_permission_missing' : 'instagram_media_insights_unsupported'),
                    'media_id' => $mediaId,
                    'metrics' => [],
                ]]);
            }

            return response()->json(['data' => [
                'available' => true,
                'reason' => null,
                'media_id' => $mediaId,
                'metrics' => $response->json('data', []),
                'fetched_at' => now()->toIso8601String(),
            ]]);
        } catch (\Throwable $exception) {
            Log::warning('Instagram media insights exception', ['channel_account_id' => $account->id, 'media_id' => $mediaId, 'message' => $exception->getMessage()]);
            return response()->json(['data' => ['available' => false, 'reason' => 'instagram_media_insights_unavailable', 'media_id' => $mediaId, 'metrics' => []]], 502);
        }
    }
}
