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
        'reach', 'follower_count', 'profile_views', 'accounts_engaged',
        'total_interactions', 'likes', 'comments', 'shares', 'saves',
        'replies', 'views', 'content_views',
    ];

    public function show(Request $request): JsonResponse
    {
        $data = $request->validate([
            'workspace_id' => ['required', 'integer'],
            'account_id' => ['nullable', 'integer'],
            'period' => ['nullable', 'in:day,week,days_28,month,lifetime,total_over_range'],
            'since' => ['nullable', 'date_format:Y-m-d'],
            'until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:since'],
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
            return response()->json([
                'data' => ['available' => false, 'reason' => 'instagram_account_not_connected', 'account' => null, 'metrics' => []],
            ]);
        }

        if ($account->status !== 'connected' || blank($account->token_ciphertext)) {
            return response()->json([
                'data' => ['available' => false, 'reason' => 'instagram_account_disconnected', 'account' => ['id' => $account->id, 'username' => $account->username], 'metrics' => []],
            ]);
        }

        $period = $data['period'] ?? 'day';
        $params = [
            'metric' => implode(',', self::METRICS),
            'period' => $period,
            'access_token' => $account->token_ciphertext,
        ];
        if (!empty($data['since'])) $params['since'] = strtotime($data['since'].' 00:00:00 '.config('app.timezone'));
        if (!empty($data['until'])) $params['until'] = strtotime($data['until'].' 23:59:59 '.config('app.timezone'));

        try {
            $response = Http::acceptJson()
                ->timeout(20)
                ->get('https://graph.instagram.com/'.config('services.meta.graph_version', 'v27.0').'/'.$account->external_account_id.'/insights', $params);

            if (!$response->successful()) {
                $errorCode = (int) $response->json('error.code', 0);
                Log::warning('Instagram insights request failed', [
                    'channel_account_id' => $account->id,
                    'http_status' => $response->status(),
                    'meta_error_code' => $errorCode,
                ]);

                return response()->json([
                    'data' => [
                        'available' => false,
                        'reason' => in_array($errorCode, [190, 102], true) ? 'instagram_reauthorization_required' : ($errorCode === 200 ? 'instagram_insights_permission_missing' : 'instagram_insights_unavailable'),
                        'account' => ['id' => $account->id, 'username' => $account->username],
                        'metrics' => [],
                    ],
                ], $response->status() >= 500 ? 502 : 200);
            }

            return response()->json([
                'data' => [
                    'available' => true,
                    'reason' => null,
                    'account' => ['id' => $account->id, 'username' => $account->username],
                    'period' => $period,
                    'metrics' => $response->json('data', []),
                    'fetched_at' => now()->toIso8601String(),
                ],
            ]);
        } catch (\Throwable $exception) {
            Log::warning('Instagram insights request exception', ['channel_account_id' => $account->id, 'message' => $exception->getMessage()]);
            return response()->json([
                'data' => ['available' => false, 'reason' => 'instagram_insights_unavailable', 'account' => ['id' => $account->id, 'username' => $account->username], 'metrics' => []],
            ], 502);
        }
    }
}
