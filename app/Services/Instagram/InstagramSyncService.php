<?php

namespace App\Services\Instagram;

use App\Models\ChannelAccount;
use App\Models\InstagramAccountSnapshot;
use App\Models\InstagramMediaMetric;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Pulls Instagram account and media metrics from the Graph API and stores
 * them as daily snapshots, so trends can be analysed beyond Meta's
 * 30/90-day query windows. Values Meta does not return stay null.
 */
final class InstagramSyncService
{
    public const DAILY_METRICS = ['reach', 'views', 'profile_views', 'accounts_engaged', 'total_interactions', 'website_clicks'];

    private const MEDIA_METRICS = ['reach', 'views', 'saved', 'shares', 'total_interactions'];

    public function base(): string
    {
        return 'https://graph.facebook.com/'.config('services.meta.graph_version', 'v27.0');
    }

    /**
     * @return array{ok:bool, days:int, media:int, errors:array<string,string>}
     */
    public function sync(ChannelAccount $account, int $days = 3, int $mediaLimit = 50): array
    {
        $errors = [];
        if ($account->provider !== 'instagram' || $account->status !== 'connected' || blank($account->token_ciphertext)) {
            return ['ok' => false, 'days' => 0, 'media' => 0, 'errors' => ['account' => 'instagram_account_disconnected']];
        }

        $timezone = config('app.timezone', 'UTC');
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $days = max(1, min(30, $days));

        // 1. Profile counters (followers, following, media) for today's snapshot.
        $profile = $this->get($account, '/'.$account->external_account_id, ['fields' => 'followers_count,follows_count,media_count']);
        if ($profile->successful()) {
            $this->upsertSnapshot($account, $today, [
                'followers_count' => $this->intOrNull($profile->json('followers_count')),
                'follows_count' => $this->intOrNull($profile->json('follows_count')),
                'media_count' => $this->intOrNull($profile->json('media_count')),
            ]);
        } else {
            $errors['profile'] = $this->reason($profile);
        }

        // 2. Daily account metrics for each complete day (yesterday backwards)
        //    plus today so far. One request per day, executed concurrently.
        $dates = collect(range(0, $days))->map(fn (int $offset) => $today->subDays($offset));
        $responses = Http::pool(fn (Pool $pool) => $dates->map(fn (CarbonImmutable $date) =>
            $pool->as($date->toDateString())->acceptJson()->withToken($account->token_ciphertext)->timeout(20)
                ->get($this->base().'/'.$account->external_account_id.'/insights', [
                    'metric' => implode(',', self::DAILY_METRICS),
                    'period' => 'day',
                    'metric_type' => 'total_value',
                    'since' => $date->timestamp,
                    'until' => min($date->addDay()->timestamp, CarbonImmutable::now($timezone)->timestamp),
                ])
        )->all());

        $storedDays = 0;
        foreach ($dates as $date) {
            $response = $responses[$date->toDateString()] ?? null;
            if (!$response instanceof Response || !$response->successful()) {
                $errors['insights:'.$date->toDateString()] = $response instanceof Response ? $this->reason($response) : 'instagram_insights_unavailable';
                continue;
            }
            $values = [];
            foreach ($response->json('data', []) as $metric) {
                $name = $metric['name'] ?? null;
                if (in_array($name, self::DAILY_METRICS, true)) {
                    $values[$name] = $this->intOrNull(data_get($metric, 'total_value.value'));
                }
            }
            if ($values !== []) {
                $this->upsertSnapshot($account, $date, $values);
                $storedDays++;
            }
        }

        // 3. Daily new followers (Meta only serves the last 30 days and only
        //    for accounts with at least 100 followers).
        $followers = $this->get($account, '/'.$account->external_account_id.'/insights', [
            'metric' => 'follower_count',
            'period' => 'day',
            'since' => $today->subDays($days)->timestamp,
            'until' => CarbonImmutable::now($timezone)->timestamp,
        ]);
        if ($followers->successful()) {
            foreach ((array) $followers->json('data.0.values', []) as $point) {
                if (!isset($point['end_time'])) continue;
                // Meta reports end_time at the end of the measured day.
                $date = CarbonImmutable::parse($point['end_time'])->setTimezone($timezone)->subSecond()->startOfDay();
                $this->upsertSnapshot($account, $date, ['new_followers' => $this->intOrNull($point['value'] ?? null)]);
            }
        } else {
            $errors['follower_count'] = $this->reason($followers);
        }

        // 4. Recent media with lifetime insights.
        $mediaStored = $this->syncMedia($account, $mediaLimit, $errors);

        $metadata = $account->metadata ?? [];
        $metadata['analytics_sync'] = [
            'synced_at' => now()->toIso8601String(),
            'days' => $storedDays,
            'media' => $mediaStored,
            'errors' => array_slice($errors, 0, 10, true),
        ];
        $account->forceFill(['metadata' => $metadata])->save();

        if ($errors !== []) {
            Log::info('Instagram analytics sync completed with gaps', ['channel_account_id' => $account->id, 'errors' => array_slice($errors, 0, 10, true)]);
        }

        return ['ok' => $storedDays > 0 || $mediaStored > 0 || $profile->successful(), 'days' => $storedDays, 'media' => $mediaStored, 'errors' => $errors];
    }

    /** @param array<string,string> $errors */
    private function syncMedia(ChannelAccount $account, int $limit, array &$errors): int
    {
        $list = $this->get($account, '/'.$account->external_account_id.'/media', [
            'fields' => 'id,caption,media_type,media_product_type,permalink,thumbnail_url,media_url,timestamp,like_count,comments_count',
            'limit' => max(1, min(50, $limit)),
        ]);
        if (!$list->successful()) {
            $errors['media'] = $this->reason($list);
            return 0;
        }

        $items = collect($list->json('data', []))->filter(fn ($item) => is_array($item) && !empty($item['id']))->values();
        if ($items->isEmpty()) return 0;

        $responses = Http::pool(fn (Pool $pool) => $items->map(fn (array $item) =>
            $pool->as((string) $item['id'])->acceptJson()->withToken($account->token_ciphertext)->timeout(20)
                ->get($this->base().'/'.$item['id'].'/insights', ['metric' => implode(',', self::MEDIA_METRICS)])
        )->all());

        foreach ($items as $item) {
            $metrics = [];
            $response = $responses[(string) $item['id']] ?? null;
            if ($response instanceof Response && $response->successful()) {
                foreach ($response->json('data', []) as $metric) {
                    $name = $metric['name'] ?? null;
                    if (in_array($name, self::MEDIA_METRICS, true)) {
                        $metrics[$name] = $this->intOrNull(data_get($metric, 'values.0.value', data_get($metric, 'total_value.value')));
                    }
                }
            }

            $thumbnail = $item['thumbnail_url'] ?? (($item['media_type'] ?? '') === 'VIDEO' ? null : ($item['media_url'] ?? null));
            InstagramMediaMetric::updateOrCreate(
                ['channel_account_id' => $account->id, 'media_id' => (string) $item['id']],
                array_merge([
                    'workspace_id' => $account->workspace_id,
                    'media_type' => $item['media_type'] ?? null,
                    'media_product_type' => $item['media_product_type'] ?? null,
                    'caption' => isset($item['caption']) ? mb_substr((string) $item['caption'], 0, 5000) : null,
                    'permalink' => $item['permalink'] ?? null,
                    'thumbnail_url' => $thumbnail,
                    // Eloquent stores the wall-clock time as given, so convert to the app timezone first.
                    'posted_at' => isset($item['timestamp']) ? CarbonImmutable::parse($item['timestamp'])->setTimezone(config('app.timezone', 'UTC')) : null,
                    'like_count' => $this->intOrNull($item['like_count'] ?? null),
                    'comments_count' => $this->intOrNull($item['comments_count'] ?? null),
                    'metrics_fetched_at' => now(),
                ], $metrics)
            );
        }

        return $items->count();
    }

    /** @param array<string,mixed> $values */
    private function upsertSnapshot(ChannelAccount $account, CarbonImmutable $date, array $values): void
    {
        $values = array_filter($values, fn ($value) => $value !== null);
        if ($values === []) return;

        InstagramAccountSnapshot::updateOrCreate(
            ['channel_account_id' => $account->id, 'snapshot_date' => $date->toDateString()],
            array_merge(['workspace_id' => $account->workspace_id], $values)
        );
    }

    /** @param array<string,mixed> $query */
    public function get(ChannelAccount $account, string $path, array $query = []): Response
    {
        return Http::acceptJson()->withToken($account->token_ciphertext)->timeout(20)->get($this->base().$path, $query);
    }

    public function reason(Response $response): string
    {
        return match ((int) $response->json('error.code', 0)) {
            190, 102 => 'instagram_reauthorization_required',
            10, 200 => 'instagram_insights_permission_missing',
            4, 17, 32, 613, 80002 => 'instagram_rate_limited',
            default => 'instagram_insights_unavailable',
        };
    }

    private function intOrNull(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
