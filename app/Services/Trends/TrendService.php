<?php

namespace App\Services\Trends;

use App\Models\ChannelAccount;
use App\Models\Competitor;
use App\Models\CompetitorSnapshot;
use App\Services\Instagram\InstagramSyncService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Trends that can be built from official data only:
 *  - what tracked competitors post (hashtags, formats, words) compared with the
 *    week before, using the daily snapshots already stored;
 *  - Instagram hashtag search for hashtags the workspace chooses.
 * TikTok's For You feed and trending sounds have no official API and are not included.
 */
final class TrendService
{
    public const TRACKED_KEY = 'tracked_hashtags';
    public const MAX_TRACKED = 10;

    private const STOPWORDS = [
        'yang', 'untuk', 'dengan', 'dari', 'dalam', 'akan', 'juga', 'saja', 'bisa', 'atau', 'sudah', 'belum', 'tidak', 'kita',
        'kami', 'kamu', 'anda', 'aku', 'saya', 'dia', 'mereka', 'ini', 'itu', 'ada', 'ketika', 'karena', 'supaya', 'agar',
        'oleh', 'pada', 'kalau', 'sama', 'lagi', 'banget', 'nih', 'yuk', 'ayo', 'kak', 'min', 'the', 'and', 'for', 'with',
        'this', 'that', 'your', 'you', 'are', 'from', 'have', 'more',
    ];

    public function __construct(private readonly InstagramSyncService $graph) {}

    /** @return array<string,mixed> */
    public function competitorTrends(int $workspaceId): array
    {
        $tz = config('app.timezone', 'UTC');
        $now = CarbonImmutable::now($tz);
        $since = $now->subDays(14)->startOfDay();
        $split = $now->subDays(7);

        $competitorIds = Competitor::query()->where('workspace_id', $workspaceId)->where('status', 'active')->pluck('id');
        $competitorCount = $competitorIds->count();

        // Each competitor's recent posts are stored in every daily snapshot; keep one copy per post.
        $posts = CompetitorSnapshot::query()->whereIn('competitor_id', $competitorIds)
            ->where('snapshot_date', '>=', $since->toDateString())
            ->get(['competitor_id', 'recent_media'])
            ->flatMap(fn (CompetitorSnapshot $s) => collect((array) $s->recent_media)->map(fn ($m) => $m + ['competitor_id' => $s->competitor_id]))
            ->filter(fn ($m) => !empty($m['id']) && !empty($m['timestamp']))
            ->unique(fn ($m) => $m['competitor_id'].':'.$m['id'])
            ->map(fn ($m) => [
                'at' => CarbonImmutable::parse($m['timestamp'])->setTimezone($tz),
                'caption' => (string) ($m['caption'] ?? ''),
                'format' => $this->formatOf($m),
                'engagement' => (int) ($m['likes'] ?? 0) + (int) ($m['comments'] ?? 0),
            ])
            ->filter(fn ($p) => $p['at']->gte($since))
            ->values();

        $recent = $posts->filter(fn ($p) => $p['at']->gte($split))->values();
        $prior = $posts->filter(fn ($p) => $p['at']->lt($split))->values();

        return [
            'window_days' => 14,
            'competitors' => $competitorCount,
            'posts_recent' => $recent->count(),
            'posts_prior' => $prior->count(),
            'enough_data' => $recent->count() >= 5,
            'hashtags' => $this->rising($recent, $prior, fn ($p) => $this->hashtagsOf($p['caption'])),
            'formats' => $this->formatShift($recent, $prior),
            'words' => $this->rising($recent, $prior, fn ($p) => $this->wordsOf($p['caption'])),
        ];
    }

    /**
     * Counts how many posts in each window use each term and ranks terms that appear
     * recently and are new or clearly growing.
     *
     * @param Collection<int,array<string,mixed>> $recent
     * @param Collection<int,array<string,mixed>> $prior
     * @param callable(array<string,mixed>):list<string> $terms
     * @return list<array<string,mixed>>
     */
    private function rising(Collection $recent, Collection $prior, callable $terms, int $minRecent = 2): array
    {
        $count = fn (Collection $posts) => $posts->flatMap(fn ($p) => array_unique($terms($p)))->countBy();
        $recentCounts = $count($recent);
        $priorCounts = $count($prior);

        return $recentCounts
            ->filter(fn (int $n, string $term) => $n >= $minRecent)
            ->map(function (int $n, string $term) use ($recent, $priorCounts, $terms) {
                $before = (int) ($priorCounts[$term] ?? 0);
                $engagement = $recent->filter(fn ($p) => in_array($term, $terms($p), true))->avg('engagement');
                return [
                    'term' => $term,
                    'recent' => $n,
                    'prior' => $before,
                    'status' => $before === 0 ? 'baru' : ($n / $before >= 1.5 ? 'naik' : 'stabil'),
                    'avg_engagement' => $engagement !== null ? round($engagement, 1) : null,
                ];
            })
            ->filter(fn ($row) => $row['status'] !== 'stabil')
            ->sortByDesc(fn ($row) => [$row['status'] === 'baru' ? 1 : 0, $row['recent']])
            ->take(10)
            ->values()
            ->all();
    }

    /**
     * @param Collection<int,array<string,mixed>> $recent
     * @param Collection<int,array<string,mixed>> $prior
     * @return list<array<string,mixed>>
     */
    private function formatShift(Collection $recent, Collection $prior): array
    {
        $share = fn (Collection $posts) => $posts->isEmpty() ? collect() : $posts->countBy('format')->map(fn ($n) => round($n / $posts->count() * 100, 1));
        $r = $share($recent);
        $p = $share($prior);

        return collect($r->keys())->merge($p->keys())->unique()->map(fn ($format) => [
            'format' => $format,
            'label' => ['REELS' => 'Reels', 'CAROUSEL_ALBUM' => 'Carousel', 'IMAGE' => 'Foto', 'VIDEO' => 'Video'][$format] ?? (string) $format,
            'recent_share' => (float) ($r[$format] ?? 0),
            'prior_share' => (float) ($p[$format] ?? 0),
            'change' => round((float) ($r[$format] ?? 0) - (float) ($p[$format] ?? 0), 1),
        ])->sortByDesc('recent_share')->values()->all();
    }

    /** @param array<string,mixed> $m */
    private function formatOf(array $m): string
    {
        return ($m['format'] ?? null) === 'REELS' ? 'REELS' : (string) ($m['format'] ?? $m['media_type'] ?? 'IMAGE');
    }

    /** @return list<string> */
    public function hashtagsOf(string $caption): array
    {
        preg_match_all('/#([\p{L}\p{N}_]{2,40})/u', $caption, $matches);

        return array_values(array_unique(array_map(fn ($t) => '#'.mb_strtolower($t), $matches[1] ?? [])));
    }

    /** @return list<string> */
    public function wordsOf(string $caption): array
    {
        $text = mb_strtolower(preg_replace(['/#[\p{L}\p{N}_]+/u', '/https?:\/\/\S+/u', '/@[\p{L}\p{N}_.]+/u'], ' ', $caption) ?? '');
        preg_match_all('/\p{L}{4,}/u', $text, $matches);

        return array_values(array_unique(array_filter($matches[0] ?? [], fn ($w) => !in_array($w, self::STOPWORDS, true))));
    }

    // ---- Instagram hashtag search -------------------------------------------------

    /** @return list<string> */
    public function trackedTags(int $workspaceId): array
    {
        $raw = DB::table('workspace_settings')->where('workspace_id', $workspaceId)->where('key', self::TRACKED_KEY)->value('value');

        return array_values(array_filter((array) json_decode((string) $raw, true), 'is_string'));
    }

    /** @param list<string> $tags */
    public function saveTrackedTags(int $workspaceId, array $tags): void
    {
        DB::table('workspace_settings')->updateOrInsert(
            ['workspace_id' => $workspaceId, 'key' => self::TRACKED_KEY],
            ['value' => json_encode(array_values($tags), JSON_THROW_ON_ERROR), 'updated_at' => now(), 'created_at' => now()]
        );
    }

    public static function normalizeTag(string $tag): ?string
    {
        $clean = mb_strtolower(ltrim(trim($tag), '#'));

        return preg_match('/^[\p{L}\p{N}_]{2,30}$/u', $clean) === 1 ? $clean : null;
    }

    /**
     * Top and recent public posts for one hashtag. The hashtag id is cached for a week,
     * because Meta limits hashtag searches to 30 unique hashtags per account in 7 days.
     *
     * @return array{tag:string, status:string, reason:?string, top:list<array<string,mixed>>, recent:list<array<string,mixed>>}
     */
    public function hashtagPosts(ChannelAccount $account, string $tag): array
    {
        try {
            return $this->fetchHashtagPosts($account, $tag);
        } catch (\Throwable) {
            // Meta unreachable or a timeout: report it for this hashtag only.
            return ['tag' => '#'.$tag, 'status' => 'error', 'reason' => 'instagram_unavailable', 'top' => [], 'recent' => []];
        }
    }

    /** @return array{tag:string, status:string, reason:?string, top:list<array<string,mixed>>, recent:list<array<string,mixed>>} */
    private function fetchHashtagPosts(ChannelAccount $account, string $tag): array
    {
        $base = ['tag' => '#'.$tag, 'status' => 'ok', 'reason' => null, 'top' => [], 'recent' => []];
        $cacheKey = 'ig-hashtag-id:'.$account->id.':'.$tag;
        $id = Cache::get($cacheKey);

        if (!$id) {
            $search = $this->graph->get($account, '/ig_hashtag_search', ['user_id' => $account->external_account_id, 'q' => $tag]);
            if (!$search->successful()) {
                return ['status' => 'error', 'reason' => $this->graph->reason($search)] + $base;
            }
            $id = $search->json('data.0.id');
            if (!$id) {
                return ['status' => 'error', 'reason' => 'hashtag_not_found'] + $base;
            }
            Cache::put($cacheKey, (string) $id, now()->addDays(7));
        }

        $fields = 'id,media_type,permalink,like_count,comments_count,timestamp,caption';
        $result = $base;
        foreach (['top' => 'top_media', 'recent' => 'recent_media'] as $key => $edge) {
            $response = Cache::remember('ig-hashtag-'.$edge.':'.$account->id.':'.$id, now()->addHours(6), function () use ($account, $id, $edge, $fields) {
                $r = $this->graph->get($account, '/'.$id.'/'.$edge, ['user_id' => $account->external_account_id, 'fields' => $fields]);
                return $r->successful() ? (array) $r->json('data', []) : ['__error' => $this->graph->reason($r)];
            });
            if (isset($response['__error'])) {
                $result['status'] = 'error';
                $result['reason'] = $response['__error'];
                continue;
            }
            $result[$key] = collect($response)->map(fn ($m) => [
                'id' => $m['id'] ?? null,
                'media_type' => $m['media_type'] ?? null,
                'permalink' => $m['permalink'] ?? null,
                'caption' => isset($m['caption']) ? mb_substr((string) $m['caption'], 0, 160) : null,
                'likes' => $m['like_count'] ?? null,
                'comments' => $m['comments_count'] ?? null,
                'engagement' => (int) ($m['like_count'] ?? 0) + (int) ($m['comments_count'] ?? 0),
                'timestamp' => $m['timestamp'] ?? null,
            ])->take(6)->values()->all();
        }

        return $result;
    }
}
