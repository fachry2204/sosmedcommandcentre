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
        'reach', 'website_clicks', 'profile_views',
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

        $query = ChannelAccount::query()
            ->where('workspace_id', $workspaceId)
            ->where('provider', 'instagram');
        if (!empty($data['account_id'])) {
            $query->whereKey((int) $data['account_id']);
        }
        $account = $query->first();

        if (!$account) {
            return response()->json(['data' => [
                'available' => false,
                'reason' => 'instagram_account_not_connected',
                'account' => null,
                'metrics' => [],
            ]]);
        }

        if ($account->status !== 'connected' || blank($account->token_ciphertext)) {
            return response()->json(['data' => [
                'available' => false,
                'reason' => 'instagram_account_disconnected',
                'account' => ['id' => $account->id, 'username' => $account->username],
                'metrics' => [],
            ]]);
        }

        // Account reach and several current Instagram metrics are daily metrics.
        // Normalize legacy month/week/aggregate selections to a daily series.
        $period = 'day';
        $until = !empty($data['until']) ? now()->parse($data['until'])->endOfDay() : now();
        if ($until->gt(now())) $until = now();
        $since = !empty($data['since']) ? now()->parse($data['since'])->startOfDay() : $until->copy()->subDays(29);
        $maxSince = $until->copy()->subDays(29)->startOfDay();
        $rangeLimited = $since->lt($maxSince);
        if ($rangeLimited) $since = $maxSince;
        if ($since->gt($until)) $since = $until->copy()->startOfDay();

        $params = [
            'metric' => implode(',', self::METRICS),
            'period' => $period,
            'metric_type' => 'total_value',
        ];
        $params['since'] = $since->timestamp;
        $params['until'] = $until->timestamp;

        try {
            // Meta accepts a comma-separated metric list. Fetching each metric separately
            // caused a burst of requests and frequently hit Instagram's account rate limit.
            $response = Http::acceptJson()
                ->withToken($account->token_ciphertext)
                ->timeout(25)
                ->get('https://graph.facebook.com/'.config('services.meta.graph_version', 'v27.0').'/'.$account->external_account_id.'/insights', $params);

            if (!$response->successful()) {
                $code = (int) $response->json('error.code', 0);
                $message = (string) ($response->json('error.message') ?? 'Permintaan Insights ditolak Meta.');
                Log::warning('Instagram account insights request failed', [
                    'channel_account_id' => $account->id,
                    'http_status' => $response->status(),
                    'meta_error_code' => $code,
                    'meta_error_message' => $message,
                ]);

                $reason = match ($code) {
                    190, 102 => 'instagram_reauthorization_required',
                    10, 200 => 'instagram_insights_permission_missing',
                    3006 => 'instagram_audience_threshold_not_met',
                    80002 => 'instagram_rate_limited',
                    default => 'instagram_insights_unavailable',
                };

                return response()->json(['data' => [
                    'available' => false,
                    'reason' => $reason,
                    'diagnostic' => $code === 10 || $code === 200 ? 'Facebook Login for Business membutuhkan permission instagram_manage_insights pada token pengguna. Permission instagram_business_manage_insights adalah untuk jalur Instagram Login dan tidak menggantikan scope ini.' : $message,
                    'meta_error_code' => $code,
                    'account' => ['id' => $account->id, 'username' => $account->username],
                    'period' => $period,
                    'range_limited' => $rangeLimited,
                    'metrics' => [],
                    'fetched_at' => now()->toIso8601String(),
                ]]);
            }

            $metrics = collect($response->json('data', []))
                ->filter(fn ($metric) => is_array($metric) && !empty($metric['name']))
                ->values();

            // follower_count is a lifetime snapshot metric. Meta rejects it when
            // bundled with period metrics using metric_type=total_value.
            try {
                $followerResponse = Http::acceptJson()
                    ->withToken($account->token_ciphertext)
                    ->timeout(15)
                    ->get('https://graph.facebook.com/'.config('services.meta.graph_version', 'v27.0').'/'.$account->external_account_id.'/insights', [
                        'metric' => 'follower_count',
                        'period' => 'lifetime',
                    ]);

                if ($followerResponse->successful()) {
                    $metrics = $metrics->merge(
                        collect($followerResponse->json('data', []))
                            ->filter(fn ($metric) => is_array($metric) && !empty($metric['name']))
                    );
                } else {
                    Log::info('Instagram follower_count snapshot unavailable', [
                        'channel_account_id' => $account->id,
                        'http_status' => $followerResponse->status(),
                        'meta_error_code' => (int) $followerResponse->json('error.code', 0),
                        'meta_error_message' => $followerResponse->json('error.message'),
                    ]);
                }
            } catch (\Throwable $exception) {
                Log::info('Instagram follower_count snapshot request exception', [
                    'channel_account_id' => $account->id,
                    'message' => $exception->getMessage(),
                ]);
            }

            $metrics = $metrics->values()->all();

            return response()->json(['data' => [
                'available' => count($metrics) > 0,
                'reason' => count($metrics) > 0 ? null : 'instagram_insights_unavailable',
                'diagnostic' => count($metrics) > 0 ? null : 'Meta merespons tanpa mengembalikan metrik untuk periode ini.',
                'account' => ['id' => $account->id, 'username' => $account->username],
                'period' => $period,
                'since' => $since->toDateString(),
                'until' => $until->toDateString(),
                'range_limited' => $rangeLimited,
                'metrics' => $metrics,
                'fetched_at' => now()->toIso8601String(),
            ]]);
        } catch (\Throwable $exception) {
            Log::warning('Instagram account insights request exception', [
                'channel_account_id' => $account->id,
                'message' => $exception->getMessage(),
            ]);

            return response()->json(['data' => [
                'available' => false,
                'reason' => 'instagram_insights_unavailable',
                'diagnostic' => 'Tidak dapat menghubungi Meta Graph API. Silakan coba segarkan kembali.',
                'account' => ['id' => $account->id, 'username' => $account->username],
                'period' => $period,
                'metrics' => [],
            ]], 502);
        }
    }
}
