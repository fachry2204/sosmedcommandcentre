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
        return 'https://graph.facebook.com/'.config('services.meta.graph_version', 'v27.0').'/'.$account->external_account_id.'/insights';
    }

    private function unavailable(string $reason, ?ChannelAccount $account = null, int $status = 200): JsonResponse
    {
        return response()->json(['data' => ['available' => false, 'reason' => $reason, 'account' => $account ? ['id' => $account->id, 'username' => $account->username] : null]], $status);
    }

    private function providerReason($response): string
    {
        $code = (int) $response->json('error.code', 0);
        return match ($code) { 190, 102 => 'instagram_reauthorization_required', 10, 200 => 'instagram_insights_permission_missing', 3006 => 'instagram_audience_threshold_not_met', 80002 => 'instagram_rate_limited', default => 'instagram_insights_unavailable' };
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
        $diagnostics = [];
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
                    $rows = $response->json('data.0.total_value.breakdowns.0.results', []);
                    if (is_array($rows) && count($rows) > 0) {
                        $demographics[$breakdown] = $rows;
                    } else {
                        $errors[$breakdown] = 'instagram_audience_data_empty';
                        $diagnostics[$breakdown] = 'Meta merespons berhasil tetapi tidak mengirim kategori demografi. Akun mungkin belum memenuhi ambang minimal 100 pengikut atau data belum tersedia.';
                    }
                } else {
                    $errors[$breakdown] = $this->providerReason($response);
                    $diagnostics[$breakdown] = in_array((int) $response->json('error.code', 0), [10, 200], true) ? 'Facebook Login for Business membutuhkan permission instagram_manage_insights pada token. instagram_business_manage_insights tidak menggantikan scope ini.' : (string) ($response->json('error.message') ?? 'Meta menolak permintaan demografi.');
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
            'diagnostics' => $diagnostics,
            'fetched_at' => now()->toIso8601String(),
        ]]);
    }

    public function growth(Request $request): JsonResponse
    {
        $account = $this->account($request);
        if (!$account) return $this->unavailable('instagram_account_not_connected');
        if ($account->status !== 'connected' || blank($account->token_ciphertext)) return $this->unavailable('instagram_account_disconnected', $account);

        $range = $request->validate(['since' => ['nullable', 'date'], 'until' => ['nullable', 'date', 'after_or_equal:since']]);

        // Meta enforces a strict maximum of 30 * 24 hours between since and until.
        // Keep the timestamps within that exact limit (not 30 calendar days plus
        // the extra hours introduced by startOfDay/endOfDay).
        $now = now();
        $until = !empty($range['until']) ? now()->parse($range['until'])->endOfDay() : $now->copy();
        if ($until->gt($now)) {
            $until = $now->copy();
        }
        // Keep a one-minute safety margin: Meta rejects requests that land exactly on its 30-day boundary.
        $maxSince = $until->copy()->subSeconds((30 * 24 * 60 * 60) - 60);
        $since = !empty($range['since']) ? now()->parse($range['since'])->startOfDay() : $maxSince;
        $rangeLimited = $since->lt($maxSince);

        if ($until->lt($maxSince) || $since->gt($until)) {
            return response()->json(['data' => [
                'available' => false,
                'reason' => 'instagram_insights_unavailable',
                'diagnostic' => 'Meta hanya menerima rentang maksimal 30 hari untuk data pertumbuhan pengikut. Pilih periode yang lebih baru.',
                'account' => ['id' => $account->id, 'username' => $account->username],
                'period' => 'day',
                'metrics' => [],
            ]]);
        }

        if ($rangeLimited) {
            $since = $maxSince;
        }

        try {
            $response = Http::acceptJson()->withToken($account->token_ciphertext)->timeout(20)->get($this->base($account), [
                'metric' => 'follows_and_unfollows',
                'period' => 'day',
                'metric_type' => 'total_value',
                'since' => $since->timestamp,
                'until' => $until->timestamp,
            ]);
            if (!$response->successful()) {
                $reason = $this->providerReason($response);
                $message = (string) ($response->json('error.message') ?? 'Meta belum mengembalikan data pertumbuhan.');
                Log::info('Instagram growth metric unavailable', ['channel_account_id' => $account->id, 'http_status' => $response->status(), 'meta_error_code' => (int) $response->json('error.code', 0), 'meta_error_message' => $message]);
                return response()->json(['data' => ['available' => false, 'reason' => $reason, 'diagnostic' => in_array((int) $response->json('error.code', 0), [10, 200], true) ? 'Facebook Login for Business membutuhkan permission instagram_manage_insights pada token. instagram_business_manage_insights tidak menggantikan scope ini.' : $message, 'account' => ['id' => $account->id, 'username' => $account->username], 'metrics' => []]]);
            }
            $metrics = $response->json('data', []);
            $available = is_array($metrics) && count($metrics) > 0;

            return response()->json(['data' => [
                'available' => $available,
                'reason' => $available ? null : 'instagram_insights_unavailable',
                'diagnostic' => $available ? null : 'Meta merespons berhasil tetapi tidak mengembalikan deret follows_and_unfollows untuk rentang ini.',
                'account' => ['id' => $account->id, 'username' => $account->username],
                'period' => 'day',
                'since' => $since->toDateString(),
                'until' => $until->toDateString(),
                'range_limited' => $rangeLimited,
                'metrics' => is_array($metrics) ? $metrics : [],
                'fetched_at' => now()->toIso8601String(),
            ]]);
        } catch (\Throwable $exception) {
            Log::warning('Instagram growth request exception', ['channel_account_id' => $account->id, 'message' => $exception->getMessage()]);
            return $this->unavailable('instagram_insights_unavailable', $account, 502);
        }
    }
}
