<?php

namespace App\Services\Analytics;

use App\Models\ChannelAccount;
use App\Models\Competitor;
use App\Models\CompetitorSnapshot;
use App\Models\InstagramMediaMetric;
use App\Services\Instagram\InstagramSyncService;
use Carbon\CarbonImmutable;

/**
 * Reads public metrics of other Instagram Business/Creator accounts through
 * the official Business Discovery API. Only public counters and recent public
 * media are available; private or personal accounts cannot be looked up.
 */
final class CompetitorService
{
    public function __construct(private readonly InstagramSyncService $graph) {}

    public function refresh(Competitor $competitor, ChannelAccount $viaAccount): Competitor
    {
        $fields = sprintf(
            'business_discovery.username(%s){username,name,profile_picture_url,followers_count,follows_count,media_count,media.limit(12){id,caption,like_count,comments_count,timestamp,media_type,media_product_type,permalink}}',
            $competitor->username
        );

        try {
            $response = $this->graph->get($viaAccount, '/'.$viaAccount->external_account_id, ['fields' => $fields]);
        } catch (\Throwable) {
            $competitor->forceFill(['status' => 'error', 'last_error' => 'instagram_unavailable'])->save();
            return $competitor;
        }

        if (!$response->successful()) {
            $code = (int) $response->json('error.code', 0);
            $reason = $code === 110 || str_contains((string) $response->json('error.message'), 'business_discovery')
                ? 'competitor_not_business_account'
                : $this->graph->reason($response);
            $competitor->forceFill(['status' => 'error', 'last_error' => $reason])->save();
            return $competitor;
        }

        $data = (array) $response->json('business_discovery', []);
        $media = collect(data_get($data, 'media.data', []))->filter(fn ($m) => is_array($m))->values();
        $followers = isset($data['followers_count']) ? (int) $data['followers_count'] : null;
        $avgLikes = $media->pluck('like_count')->filter(fn ($v) => is_numeric($v))->avg();
        $avgComments = $media->pluck('comments_count')->filter(fn ($v) => is_numeric($v))->avg();

        CompetitorSnapshot::updateOrCreate(
            ['competitor_id' => $competitor->id, 'snapshot_date' => now()->toDateString()],
            [
                'followers_count' => $followers,
                'follows_count' => isset($data['follows_count']) ? (int) $data['follows_count'] : null,
                'media_count' => isset($data['media_count']) ? (int) $data['media_count'] : null,
                'avg_likes' => $avgLikes,
                'avg_comments' => $avgComments,
                'engagement_rate' => $followers && $avgLikes !== null ? round((($avgLikes ?? 0) + ($avgComments ?? 0)) / $followers * 100, 4) : null,
                'posts_per_week' => $this->postsPerWeek($media->pluck('timestamp')->filter()->all()),
                'recent_media' => $media->map(fn ($m) => [
                    'id' => $m['id'] ?? null,
                    'caption' => isset($m['caption']) ? mb_substr((string) $m['caption'], 0, 200) : null,
                    'likes' => $m['like_count'] ?? null,
                    'comments' => $m['comments_count'] ?? null,
                    'timestamp' => $m['timestamp'] ?? null,
                    'format' => ($m['media_product_type'] ?? null) === 'REELS' ? 'REELS' : ($m['media_type'] ?? null),
                    'permalink' => $m['permalink'] ?? null,
                ])->all(),
            ]
        );

        $competitor->forceFill([
            'display_name' => $data['name'] ?? $competitor->display_name,
            'profile_picture_url' => $data['profile_picture_url'] ?? $competitor->profile_picture_url,
            'status' => 'active',
            'last_error' => null,
            'last_synced_at' => now(),
        ])->save();

        return $competitor;
    }

    /**
     * Own-account benchmark computed the same way as competitor metrics
     * (last 12 posts, likes + comments relative to followers).
     *
     * @return array<string,mixed>
     */
    public function ownBenchmark(ChannelAccount $account, ?int $followers): array
    {
        $media = InstagramMediaMetric::query()->where('channel_account_id', $account->id)
            ->orderByDesc('posted_at')->limit(12)->get();
        $avgLikes = $media->pluck('like_count')->filter(fn ($v) => $v !== null)->avg();
        $avgComments = $media->pluck('comments_count')->filter(fn ($v) => $v !== null)->avg();

        return [
            'username' => $account->username,
            'followers_count' => $followers,
            'avg_likes' => $avgLikes !== null ? round($avgLikes, 1) : null,
            'avg_comments' => $avgComments !== null ? round($avgComments, 1) : null,
            'engagement_rate' => $followers && $avgLikes !== null ? round(($avgLikes + ($avgComments ?? 0)) / $followers * 100, 4) : null,
            'posts_per_week' => $this->postsPerWeek($media->map(fn ($m) => $m->posted_at?->toIso8601String())->filter()->all()),
        ];
    }

    /** @param list<string> $timestamps */
    private function postsPerWeek(array $timestamps): ?float
    {
        if (count($timestamps) < 2) return null;
        $dates = collect($timestamps)->map(fn ($t) => CarbonImmutable::parse($t))->sort()->values();
        $days = max(1, $dates->first()->diffInDays($dates->last()));
        return round((count($timestamps) - 1) / $days * 7, 2);
    }
}
