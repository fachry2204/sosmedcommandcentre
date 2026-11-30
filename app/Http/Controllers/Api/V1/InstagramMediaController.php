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

        $limit = (int) $request->query('limit', 20);
        abort_if($limit < 1 || $limit > 50, 422, 'Limit harus antara 1 dan 50.');

        try {
            $response = Http::acceptJson()->withToken($account->token_ciphertext)->timeout(20)->get(
                'https://graph.facebook.com/'.config('services.meta.graph_version', 'v27.0').'/'.$account->external_account_id.'/media',
                [
                    'fields' => 'id,media_type,media_url,thumbnail_url,permalink,timestamp,like_count,comments_count',
                    'limit' => $limit,
                    'after' => $request->query('after'),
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
            $base = 'https://graph.facebook.com/'.config('services.meta.graph_version', 'v27.0');
            $mediaResponse = Http::acceptJson()->withToken($account->token_ciphertext)->timeout(20)->get($base.'/'.$mediaId, [
                'fields' => 'id,media_type,media_product_type,like_count,comments_count,owner{id}',
            ]);
            if (!$mediaResponse->successful()) {
                $code = (int) $mediaResponse->json('error.code', 0);
                Log::info('Instagram media lookup for insights failed', [
                    'channel_account_id' => $account->id,
                    'media_id' => $mediaId,
                    'http_status' => $mediaResponse->status(),
                    'meta_error_code' => $code,
                ]);
                return $this->unavailable($code === 200 ? 'instagram_media_permission_missing' : 'instagram_media_insights_unavailable', $account);
            }
            $media = $mediaResponse->json();
            // Never expose insights for media that belongs to another Instagram account.
            if ((string) data_get($media, 'owner.id', '') !== (string) $account->external_account_id) {
                abort(404);
            }

            // Fetch supported metrics in one Graph API call to avoid seven
            // sequential round trips for every post. If one metric is incompatible
            // with this media type, fall back to concurrent per-metric requests.
            $metricNames = ['views', 'reach', 'likes', 'comments', 'shares', 'saved', 'total_interactions'];
            $metrics = [];
            $combinedResponse = Http::acceptJson()->withToken($account->token_ciphertext)->timeout(20)->get($base.'/'.$mediaId.'/insights', [
                'metric' => implode(',', $metricNames),
            ]);

            if ($combinedResponse->successful()) {
                $metrics = collect($combinedResponse->json('data', []))
                    ->filter(fn ($metric) => is_array($metric) && !empty($metric['name']))
                    ->values()
                    ->all();
            } else {
                $responses = Http::pool(fn ($pool) =>
                    collect($metricNames)->map(fn (string $metricName) =>
                        $pool->as($metricName)->acceptJson()->withToken($account->token_ciphertext)->timeout(15)
                            ->get($base.'/'.$mediaId.'/insights', ['metric' => $metricName])
                    )->all()
                );

                foreach ($metricNames as $metricName) {
                    $response = $responses[$metricName] ?? null;
                    if ($response && $response->successful()) {
                        foreach ($response->json('data', []) as $metric) {
                            if (is_array($metric) && !empty($metric['name'])) $metrics[] = $metric;
                        }
                    } elseif ($response) {
                        Log::debug('Instagram media metric unavailable', [
                            'channel_account_id' => $account->id,
                            'media_id' => $mediaId,
                            'metric' => $metricName,
                            'http_status' => $response->status(),
                            'meta_error_code' => (int) $response->json('error.code', 0),
                        ]);
                    }
                }
            }

            // These two fields are available directly on the media object and do
            // not need the Insights endpoint.
            foreach (['likes' => 'like_count', 'comments' => 'comments_count'] as $name => $field) {
                if (isset($media[$field]) && !collect($metrics)->contains(fn (array $metric) => ($metric['name'] ?? null) === $name)) {
                    $metrics[] = [
                        'name' => $name,
                        'period' => 'lifetime',
                        'values' => [['value' => (int) $media[$field]]],
                    ];
                }
            }

            return response()->json(['data' => [
                'available' => count($metrics) > 0,
                'reason' => count($metrics) > 0 ? null : 'instagram_media_insights_unavailable',
                'media_id' => $mediaId,
                'metrics' => $metrics,
                'fetched_at' => now()->toIso8601String(),
            ]]);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            Log::warning('Instagram media insights exception', ['channel_account_id' => $account->id, 'media_id' => $mediaId, 'message' => $exception->getMessage()]);
            return response()->json(['data' => ['available' => false, 'reason' => 'instagram_media_insights_unavailable', 'media_id' => $mediaId, 'metrics' => []]], 502);
        }
    }
}
