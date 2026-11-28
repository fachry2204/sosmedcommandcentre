<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\ChannelAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class InstagramAudienceController
{
    private function account(Request $request): ?ChannelAccount
    {
        $data = $request->validate(['workspace_id' => ['required', 'integer'], 'account_id' => ['nullable', 'integer']]);
        abort_unless(DB::table('workspace_user')->where('workspace_id', (int) $data['workspace_id'])->where('user_id', $request->user()->id)->exists(), 403);
        $query = ChannelAccount::query()->where('workspace_id', (int) $data['workspace_id'])->where('provider', 'instagram');
        if (!empty($data['account_id'])) $query->whereKey((int) $data['account_id']);
        return $query->first();
    }

    private function base(ChannelAccount $account): string
    {
        return 'https://graph.instagram.com/'.config('services.meta.graph_version', 'v27.0').'/'.$account->external_account_id.'/insights';
    }

    private function unavailable(string $reason, ?ChannelAccount $account = null, int $status = 200): JsonResponse
    {
        return response()->json(['data' => ['available' => false, 'reason' => $reason, 'account' => $account ? ['id' => $account->id, 'username' => $account->username] : null]], $status);
    }

    private function providerReason($response): string
    {
        $code = (int) $response->json('error.code', 0);
        return in_array($code, [190, 102], true) ? 'instagram_reauthorization_required' : ($code === 200 ? 'instagram_insights_permission_missing' : ($code === 3006 ? 'instagram_audience_threshold_not_met' : 'instagram_insights_unavailable'));
    }

    public function audience(Request $request): JsonResponse
    {
        $account = $this->account($request);
        if (!$account) return $this->unavailable('instagram_account_not_connected');
        if ($account->status !== 'connected' || blank($account->token_ciphertext)) return $this->unavailable('instagram_account_disconnected', $account);

        $timeframe = $request->query('timeframe', 'this_month');
        abort_unless(in_array($timeframe, ['this_week', 'this_month'], true), 422, 'Timeframe demografi tidak valid.');

        $demographics = [];
        $errors = [];
        foreach (['age', 'gender', 'city', 'country'] as $breakdown) {
            try {
                $response = Http::acceptJson()->withToken($account->token_ciphertext)->timeout(20)->get($this->base($account), [
                    'metric' => 'follower_demographics',
                    'period' => 'lifetime',
                    'timeframe' => $timeframe,
                    'breakdown' => $breakdown,
                    'metric_type' => 'total_value',
                ]);
                if ($response->successful()) {
                    $demographics[$breakdown] = $response->json('data.0.total_value.breakdowns.0.results', []);
                } else {
                    $errors[$breakdown] = $this->providerReason($response);
                    Log::info('Instagram audience breakdown unavailable', ['channel_account_id' => $account->id, 'breakdown' => $breakdown, 'meta_error_code' => (int) $response->json('error.code', 0)]);
                }
            } catch (\Throwable $exception) {
                $errors[$breakdown] = 'instagram_insights_unavailable';
                Log::warning('Instagram audience request exception', ['channel_account_id' => $account->id, 'breakdown' => $breakdown, 'message' => $exception->getMessage()]);
            }
        }

        $available = count($demographics) > 0;
        return response()->json(['data' => [
            'available' => $available,
            'reason' => $available ? null : (collect($errors)->first() ?? 'instagram_insights_unavailable'),
            'account' => ['id' => $account->id, 'username' => $account->username],
            'timeframe' => $timeframe,
            'demographics' => $demographics,
            'unavailable_breakdowns' => $errors,
            'fetched_at' => now()->toIso8601String(),
        ]]);
    }

    public function growth(Request $request): JsonResponse
    {
        $account = $this->account($request);
        if (!$account) return $this->unavailable('instagram_account_not_connected');
        if ($account->status !== 'connected' || blank($account->token_ciphertext)) return $this->unavailable('instagram_account_disconnected', $account);

        $range = $request->validate([
            'since' => ['required', 'date_format:Y-m-d'],
            'until' => ['required', 'date_format:Y-m-d', 'after_or_equal:since'],
        ]);
        $since = strtotime($range['since'].' 00:00:00 '.config('app.timezone'));
        $until = strtotime($range['until'].' 23:59:59 '.config('app.timezone'));
        abort_if(($until - $since) > 366 * 86400, 422, 'Rentang pertumbuhan maksimal 366 hari.');
        $period = 'day';
        try {
            $response = Http::acceptJson()->withToken($account->token_ciphertext)->timeout(20)->get($this->base($account), [
                'metric' => 'follows_and_unfollows',
                'period' => $period,
                'since' => $since,
                'until' => $until,
            ]);
            if (!$response->successful()) return $this->unavailable($this->providerReason($response), $account);
            return response()->json(['data' => [
                'available' => true,
                'reason' => null,
                'account' => ['id' => $account->id, 'username' => $account->username],
                'period' => $period,
                'since' => $range['since'],
                'until' => $range['until'],
                'metrics' => $response->json('data', []),
                'fetched_at' => now()->toIso8601String(),
            ]]);
        } catch (\Throwable $exception) {
            Log::warning('Instagram growth request exception', ['channel_account_id' => $account->id, 'message' => $exception->getMessage()]);
            return $this->unavailable('instagram_insights_unavailable', $account, 502);
        }
    }
}
