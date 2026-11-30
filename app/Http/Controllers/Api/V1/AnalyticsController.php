<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ResolvesInstagramAccount;
use App\Models\AiInsightReport;
use App\Models\ChannelAccount;
use App\Models\Competitor;
use App\Models\ContentDraft;
use App\Models\InstagramMediaMetric;
use App\Models\InboxItem;
use App\Services\Ai\AiNarrator;
use App\Services\Analytics\AlertService;
use App\Services\Analytics\InstagramAnalyticsService;
use App\Services\Instagram\InstagramSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AnalyticsController
{
    use ResolvesInstagramAccount;

    public function __construct(
        private readonly InstagramAnalyticsService $analytics,
        private readonly InstagramSyncService $sync,
        private readonly AiNarrator $narrator,
        private readonly AlertService $alerts,
    ) {}

    public function overview(Request $request): JsonResponse
    {
        $account = $this->instagramAccount($request);
        if (!$account) return $this->accountUnavailable(null);
        [$since, $until] = $this->period($request, $account);

        // Stored analytics stay readable even if the account was disconnected later.
        return response()->json(['data' => array_merge(
            ['available' => true, 'reason' => null, 'connected' => $account->status === 'connected', 'ai_configured' => $this->narrator->forWorkspace($account->workspace_id)->configured()],
            $this->analytics->build($account, $since, $until),
        )]);
    }

    /** Side-by-side KPIs for every Instagram account in the workspace. */
    public function compare(Request $request): JsonResponse
    {
        $data = $request->validate(['workspace_id' => ['required', 'integer']]);
        $this->authorizeWorkspace($request, (int) $data['workspace_id']);
        $accounts = ChannelAccount::query()->where('workspace_id', (int) $data['workspace_id'])->where('provider', 'instagram')->orderBy('id')->get();
        if ($accounts->isEmpty()) return response()->json(['data' => ['accounts' => []]]);
        [$since, $until] = $this->period($request, $accounts->first());

        $keys = ['followers', 'net_followers', 'reach', 'total_interactions', 'avg_engagement_rate', 'posts_per_week', 'profile_views'];
        return response()->json(['data' => [
            'period' => ['since' => $since->toDateString(), 'until' => $until->toDateString()],
            'accounts' => $accounts->map(function (ChannelAccount $account) use ($since, $until, $keys) {
                $a = $this->analytics->build($account, $since, $until);
                return [
                    'id' => $account->id,
                    'username' => $account->username,
                    'status' => $account->status,
                    'kpis' => array_intersect_key($a['kpis'], array_flip($keys)),
                    'best_format' => $a['formats'][0]['label'] ?? null,
                    'best_slot' => isset($a['heatmap']['best_slots'][0]) ? $a['heatmap']['best_slots'][0]['day_label'].' '.$a['heatmap']['best_slots'][0]['slot_label'] : null,
                    'unanswered' => $a['inbox']['unanswered'],
                ];
            })->values(),
        ]]);
    }

    /** Published posts (with performance) and scheduled drafts for one month. */
    public function calendar(Request $request): JsonResponse
    {
        $account = $this->instagramAccount($request);
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $tz = config('app.timezone', 'UTC');
        $start = \Carbon\CarbonImmutable::createFromFormat('Y-m-d', $data['month'].'-01', $tz)->startOfDay();
        $end = $start->endOfMonth();

        $posts = $account ? InstagramMediaMetric::query()->where('channel_account_id', $account->id)
            ->whereBetween('posted_at', [$start, $end])->orderBy('posted_at')->get()
            ->map(fn (InstagramMediaMetric $m) => [
                'media_id' => $m->media_id,
                'posted_at' => $m->posted_at?->toIso8601String(),
                'format' => in_array($m->media_product_type, ['REELS', 'STORY'], true) ? $m->media_product_type : $m->media_type,
                'caption' => $m->caption ? mb_substr($m->caption, 0, 90) : null,
                'permalink' => $m->permalink,
                'reach' => $m->reach,
                'engagement_rate' => $this->analytics->engagementRate($m),
            ])->values() : collect();

        $drafts = ContentDraft::query()->where('workspace_id', (int) $request->query('workspace_id'))
            ->where('status', 'scheduled')->whereBetween('scheduled_at', [$start, $end])->orderBy('scheduled_at')
            ->get(['id', 'title', 'format', 'scheduled_at']);

        $rates = $posts->pluck('engagement_rate')->filter(fn ($v) => $v !== null);

        return response()->json(['data' => [
            'month' => $data['month'],
            'account' => $account ? ['id' => $account->id, 'username' => $account->username] : null,
            'posts' => $posts,
            'drafts' => $drafts,
            'median_engagement_rate' => $rates->isEmpty() ? null : $rates->median(),
        ]]);
    }

    public function sync(Request $request): JsonResponse
    {
        $account = $this->instagramAccount($request);
        if ($unavailable = $this->accountUnavailable($account)) return $unavailable;

        $lock = Cache::lock('instagram-analytics-sync:'.$account->id, 120);
        if (!$lock->get()) {
            return response()->json(['message' => 'Sinkronisasi untuk akun ini sedang berjalan.'], 409);
        }

        try {
            $hasHistory = DB::table('instagram_account_snapshots')->where('channel_account_id', $account->id)->count() >= 7;
            $result = $this->sync->sync($account, $hasHistory ? 3 : 28);
            $result['alerts'] = $this->alerts->generate($account->fresh());
        } catch (\Throwable $exception) {
            Log::warning('Instagram analytics manual sync failed', ['channel_account_id' => $account->id, 'message' => $exception->getMessage()]);
            return response()->json(['data' => ['ok' => false, 'reason' => 'instagram_insights_unavailable']], 502);
        } finally {
            $lock->release();
        }

        return response()->json(['data' => $result + ['synced_at' => now()->toIso8601String()]]);
    }

    public function export(Request $request): StreamedResponse|JsonResponse
    {
        $account = $this->instagramAccount($request);
        if (!$account) return $this->accountUnavailable(null);
        [$since, $until] = $this->period($request, $account);
        $data = $this->analytics->build($account, $since, $until);
        $filename = sprintf('laporan-instagram-%s-%s-%s.csv', $account->username ?: $account->id, $data['period']['since'], $data['period']['until']);

        return response()->streamDownload(function () use ($data): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Laporan Instagram', '@'.$data['account']['username'], $data['period']['since'].' s/d '.$data['period']['until']]);
            fputcsv($out, []);
            fputcsv($out, ['Ringkasan KPI', 'Nilai', 'Periode Sebelumnya', 'Perubahan (%)']);
            foreach ($data['kpis'] as $kpi) {
                fputcsv($out, [$kpi['label'], $kpi['value'], $kpi['previous'], $kpi['change_pct']]);
            }
            fputcsv($out, []);
            fputcsv($out, ['Tanggal', 'Pengikut', 'Pengikut Baru', 'Jangkauan', 'Tayangan', 'Interaksi', 'Kunjungan Profil']);
            foreach ($data['series']['daily'] as $row) {
                fputcsv($out, [$row['date'], $row['followers'], $row['new_followers'], $row['reach'], $row['views'], $row['total_interactions'], $row['profile_views']]);
            }
            fputcsv($out, []);
            fputcsv($out, ['Tanggal Posting', 'Format', 'Caption', 'Suka', 'Komentar', 'Disimpan', 'Dibagikan', 'Jangkauan', 'Tayangan', 'Interaksi', 'Engagement Rate (%)', 'Tautan']);
            foreach ($data['posts'] as $post) {
                fputcsv($out, [$post['posted_at'], $post['format_label'], $post['caption'], $post['likes'], $post['comments'], $post['saved'], $post['shares'], $post['reach'], $post['views'], $post['interactions'], $post['engagement_rate'], $post['permalink']]);
            }
            fputcsv($out, []);
            fputcsv($out, ['Rekomendasi', 'Prioritas', 'Detail']);
            foreach ($data['recommendations'] as $rec) {
                fputcsv($out, [$rec['title'], $rec['priority'], $rec['detail']]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function aiSummary(Request $request): JsonResponse
    {
        $account = $this->instagramAccount($request);
        if (!$account) return $this->accountUnavailable(null);
        if (!$this->narrator->forWorkspace($account->workspace_id)->configured()) {
            return response()->json(['data' => ['available' => false, 'reason' => 'ai_not_configured']], 503);
        }
        [$since, $until] = $this->period($request, $account);
        $analytics = $this->analytics->build($account, $since, $until);

        // Aggregates only: no captions beyond a short excerpt, no inbox content.
        $stripLinks = fn (array $post) => array_diff_key($post, array_flip(['thumbnail_url', 'permalink', 'media_id']));
        $payload = [
            'akun' => '@'.$account->username,
            'periode' => $analytics['period'],
            'cakupan_data' => $analytics['data_coverage'],
            'kpi' => $analytics['kpis'],
            'performa_format' => $analytics['formats'],
            'slot_waktu_terbaik' => $analytics['heatmap']['best_slots'],
            'hashtag' => array_slice($analytics['hashtags'], 0, 10),
            'konten_teratas' => array_map($stripLinks, $analytics['top_posts']),
            'konten_terendah' => array_map($stripLinks, $analytics['bottom_posts']),
            'inbox' => $analytics['inbox'],
            'rekomendasi_otomatis' => $analytics['recommendations'],
            'kompetitor' => Competitor::query()->where('workspace_id', $account->workspace_id)->where('status', 'active')->with('latestSnapshot')->get()
                ->map(fn (Competitor $c) => [
                    'username' => $c->username,
                    'pengikut' => $c->latestSnapshot?->followers_count,
                    'rata_rata_suka' => $c->latestSnapshot?->avg_likes,
                    'rata_rata_komentar' => $c->latestSnapshot?->avg_comments,
                    'engagement_rate_per_pengikut' => $c->latestSnapshot?->engagement_rate,
                    'posting_per_minggu' => $c->latestSnapshot?->posts_per_week,
                ])->all(),
        ];

        try {
            $result = $this->narrator->summarize($payload);
        } catch (\Throwable $exception) {
            Log::warning('AI insight summary failed', ['workspace_id' => $account->workspace_id, 'exception' => get_class($exception), 'message' => $exception->getMessage()]);
            $reason = str_starts_with($exception->getMessage(), 'ai_') ? $exception->getMessage() : 'ai_unavailable';
            return response()->json(['data' => ['available' => false, 'reason' => $reason]], 502);
        }

        $report = AiInsightReport::create([
            'workspace_id' => $account->workspace_id,
            'channel_account_id' => $account->id,
            'user_id' => $request->user()->id,
            'kind' => 'summary',
            'period_start' => $analytics['period']['since'],
            'period_end' => $analytics['period']['until'],
            'model' => $result['model'],
            'summary' => $result['summary'],
            'usage' => $result['usage'],
        ]);

        return response()->json(['data' => ['available' => true, 'report' => $report]], 201);
    }

    public function audienceVoice(Request $request): JsonResponse
    {
        $account = $this->instagramAccount($request);
        if (!$account) return $this->accountUnavailable(null);
        if (!$this->narrator->forWorkspace($account->workspace_id)->configured()) {
            return response()->json(['data' => ['available' => false, 'reason' => 'ai_not_configured']], 503);
        }
        [$since, $until] = $this->period($request, $account);

        // Public comments only (never DMs), without usernames or sender ids.
        $formats = DB::table('instagram_media_metrics')->where('channel_account_id', $account->id)
            ->pluck('media_product_type', 'media_id');
        $comments = InboxItem::query()->where('channel_account_id', $account->id)->where('type', 'comment')
            ->where('sender_id', '!=', $account->external_account_id)
            ->whereBetween('occurred_at', [$since, $until])->whereNotNull('body')
            ->latest('occurred_at')->limit(300)->get(['body', 'context'])
            ->reject(fn ($i) => ($i->context['direction'] ?? 'inbound') === 'outbound')
            ->map(fn ($i) => ['format' => $formats[$i->context['media_id'] ?? ''] ?? null, 'text' => mb_substr(trim((string) $i->body), 0, 500)])
            ->filter(fn ($c) => $c['text'] !== '')->values();

        if ($comments->count() < 5) {
            return response()->json(['data' => ['available' => false, 'reason' => 'not_enough_comments', 'count' => $comments->count()]], 422);
        }

        try {
            $result = $this->narrator->analyzeAudience($comments->all(), '@'.$account->username);
        } catch (\Throwable $exception) {
            Log::warning('AI audience analysis failed', ['workspace_id' => $account->workspace_id, 'exception' => get_class($exception), 'message' => $exception->getMessage()]);
            return response()->json(['data' => ['available' => false, 'reason' => str_starts_with($exception->getMessage(), 'ai_') ? $exception->getMessage() : 'ai_unavailable']], 502);
        }

        $report = AiInsightReport::create([
            'workspace_id' => $account->workspace_id,
            'channel_account_id' => $account->id,
            'user_id' => $request->user()->id,
            'kind' => 'audience_voice',
            'period_start' => $since->toDateString(),
            'period_end' => $until->toDateString(),
            'model' => $result['model'],
            'summary' => $result['summary'],
            'usage' => $result['usage'] + ['comments' => $comments->count()],
        ]);

        return response()->json(['data' => ['available' => true, 'report' => $report]], 201);
    }

    public function aiReports(Request $request): JsonResponse
    {
        $account = $this->instagramAccount($request);
        if (!$account) return response()->json(['data' => [], 'ai_configured' => $this->narrator->forWorkspace((int) $request->query('workspace_id'))->configured()]);
        $kind = $request->query('kind', 'summary');
        abort_unless(in_array($kind, ['summary', 'audience_voice'], true), 422);

        return response()->json([
            'data' => AiInsightReport::query()->where('workspace_id', $account->workspace_id)
                ->where('channel_account_id', $account->id)->where('kind', $kind)->latest()->limit(10)->get(),
            'ai_configured' => $this->narrator->forWorkspace($account->workspace_id)->configured(),
        ]);
    }
}
