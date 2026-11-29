<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\ChannelAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class InstagramInsightsController
{
    private const METRICS = [
        'reach', 'follower_count', 'website_clicks', 'profile_views',
        'accounts_engaged', 'total_interactions', 'likes', 'comments',
        'shares', 'saves', 'replies', 'views', 'profile_links_taps',
    ];

    public function show(Request $request): JsonResponse
    {
        $data = $request->validate([
            'workspace_id' => ['required', 'integer'],
            'account_id' => ['nullable', 'integer'],
            'period' => ['nullable', 'in:day,week,days_28,month,lifetime,total_over_range'],
            'since' => ['nullable', 'date'],
            'until' => ['nullable', 'date', 'after_or_equal:since'],
        ]);

        $workspaceId = (int) $data['workspace_id'];
        abort_unless(DB::table('workspace_user')->where('workspace_id', $workspaceId)->where('user_id', $request->user()->id)->exists(), 403);

        $query = ChannelAccount::query()->where('workspace_id', $workspaceId)->where('provider', 'instagram');
        if (!empty($data['account_id'])) $query->whereKey((int) $data['account_id']);
        $account = $query->first();

        if (!$account) return response()->json(['data' => ['available' => false, 'reason' => 'instagram_account_not_connected', 'account' => null, 'metrics' => []]]);
        if ($account->status !== 'connected' || blank($account->token_ciphertext)) {
            return response()->json(['data' => ['available' => false, 'reason' => 'instagram_account_disconnected', 'account' => ['id' => $account->id, 'username' => $account->username], 'metrics' => []]]);
        }

        $period = $data['period'] ?? 'day';
        $baseUrl = 'https://graph.facebook.com/'.config('services.meta.graph_version', 'v27.0').'/'.$account->external_account_id.'/insights';
        $metrics = [];
        $failures = [];

        foreach (self::METRICS as $metricName) {
            try {
                $params = ['metric' => $metricName, 'period' => $period];
                if (!empty($data['since'])) $params['since'] = strtotime($data['since']);
                if (!empty($data['until'])) $params['until'] = strtotime($data['until']);

                $response = Http::acceptJson()->withToken($account->token_ciphertext)->timeout(15)->get($baseUrl, $params);
                if ($response->successful()) {
                    $returned = $response->json('data', []);
                    foreach ($returned as $metric) {
                        if (($metric['name'] ?? null) === $metricName) $metrics[] = $metric;
                    }
                    if (!collect($returned)->contains(fn (array $item) => ($item['name'] ?? null) === $metricName)) {
                        $failures[$metricName] = ['code' => null, 'message' => 'Meta tidak mengembalikan nilai untuk metrik ini pada periode yang dipilih.'];
                    }
                    continue;
                }

                $code = (int) $response->json('error.code', 0);
                $message = (string) ($response->json('error.message') ?? 'Permintaan metrik ditolak Meta.');
                $failures[$metricName] = ['code' => $code, 'message' => $message];
                Log::info('Instagram account insight metric unavailable', [
                    'channel_account_id' => $account->id,
                    'metric' => $metricName,
                    'http_status' => $response->status(),
                    'meta_error_code' => $code,
                    'meta_error_message' => $message,
                ]);
            } catch (\Throwable $exception) {
                $failures[$metricName] = ['code' => null, 'message' => $exception->getMessage()];
                Log::warning('Instagram account insight metric exception', ['channel_account_id' => $account->id, 'metric' => $metricName, 'message' => $exception->getMessage()]);
            }
        }

        $available = count($metrics) > 0;
        $firstFailure = collect($failures)->first();
        $reason = $available ? null : (
            in_array($firstFailure['code'] ?? 0, [190, 102], true) ? 'instagram_reauthorization_required' :
            (($firstFailure['code'] ?? 0) === 200 ? 'instagram_insights_permission_missing' : ((int) ($firstFailure['code'] ?? 0) === 3006 ? 'instagram_audience_threshold_not_met' : 'instagram_insights_unavailable'))
        );

        return response()->json(['data' => [
            'available' => $available,
            'reason' => $reason,
            'account' => ['id' => $account->id, 'username' => $account->username],
            'period' => $period,
            'metrics' => $metrics,
            'unavailable_metrics' => $failures,
            'diagnostic' => $available ? null : ($firstFailure['message'] ?? 'Meta tidak mengembalikan data Insights.'),
            'fetched_at' => now()->toIso8601String(),
        ]]);
    }
}
