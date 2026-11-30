<?php

namespace App\Services\Analytics;

use App\Models\ChannelAccount;
use App\Models\InboxItem;
use App\Models\InstagramAccountSnapshot;
use App\Models\InstagramMediaMetric;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Computes KPIs, trends and rule-based insights from stored snapshots.
 * Everything here is derived from real stored data; when there is not
 * enough data the corresponding block is returned empty with a reason.
 */
final class InstagramAnalyticsService
{
    private const DAY_NAMES = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

    private const FORMAT_LABELS = ['REELS' => 'Reels', 'CAROUSEL_ALBUM' => 'Carousel', 'IMAGE' => 'Foto', 'VIDEO' => 'Video', 'STORY' => 'Story'];

    /** @return array<string,mixed> */
    public function build(ChannelAccount $account, CarbonImmutable $since, CarbonImmutable $until): array
    {
        $tz = config('app.timezone', 'UTC');
        $since = $since->setTimezone($tz)->startOfDay();
        $until = $until->setTimezone($tz)->endOfDay();
        $lengthDays = (int) $since->diffInDays($until->startOfDay()) + 1;
        $prevUntil = $since->subDay()->endOfDay();
        $prevSince = $prevUntil->subDays($lengthDays - 1)->startOfDay();

        $snapshots = $this->snapshots($account, $since, $until);
        $previousSnapshots = $this->snapshots($account, $prevSince, $prevUntil);
        $media = $this->media($account, $since, $until);
        $previousMedia = $this->media($account, $prevSince, $prevUntil);
        $latest = InstagramAccountSnapshot::query()->where('channel_account_id', $account->id)
            ->whereNotNull('followers_count')->orderByDesc('snapshot_date')->first();

        $kpis = $this->kpis($snapshots, $media, $latest?->followers_count, $since, $until);
        $previousKpis = $this->kpis($previousSnapshots, $previousMedia, null, $prevSince, $prevUntil);
        foreach ($kpis as $key => &$kpi) {
            $kpi['previous'] = $previousKpis[$key]['value'] ?? null;
            $kpi['change_pct'] = $this->changePct($kpi['value'], $kpi['previous']);
        }
        unset($kpi);

        $formats = $this->formats($media);
        $heatmap = $this->heatmap($media, $tz);
        $hashtags = $this->hashtags($media);
        $posts = $media->map(fn (InstagramMediaMetric $item) => $this->postRow($item))->values();
        $ranked = $posts->filter(fn (array $post) => $post['engagement_rate'] !== null)->sortByDesc('engagement_rate')->values();
        $inbox = $this->inbox($account, $since, $until);

        $analytics = [
            'account' => ['id' => $account->id, 'username' => $account->username, 'display_name' => $account->display_name],
            'period' => ['since' => $since->toDateString(), 'until' => $until->toDateString(), 'days' => $lengthDays,
                'previous_since' => $prevSince->toDateString(), 'previous_until' => $prevUntil->toDateString()],
            'data_coverage' => [
                'snapshot_days' => $snapshots->count(),
                'media_in_period' => $media->count(),
                'first_snapshot' => InstagramAccountSnapshot::query()->where('channel_account_id', $account->id)->min('snapshot_date'),
                'last_sync' => data_get($account->metadata, 'analytics_sync.synced_at'),
                'last_sync_errors' => data_get($account->metadata, 'analytics_sync.errors', []),
            ],
            'kpis' => $kpis,
            'series' => $this->series($account, $snapshots, $since, $until),
            'formats' => $formats,
            'heatmap' => $heatmap,
            'hashtags' => $hashtags,
            'top_posts' => $ranked->take(5)->values()->all(),
            'bottom_posts' => $ranked->count() >= 6 ? $ranked->reverse()->take(3)->values()->all() : [],
            'posts' => $posts->sortByDesc('posted_at')->values()->all(),
            'inbox' => $inbox,
        ];
        $analytics['recommendations'] = $this->recommendations($analytics);

        return $analytics;
    }

    /** @return Collection<int,InstagramAccountSnapshot> */
    private function snapshots(ChannelAccount $account, CarbonImmutable $since, CarbonImmutable $until): Collection
    {
        return InstagramAccountSnapshot::query()->where('channel_account_id', $account->id)
            ->whereBetween('snapshot_date', [$since->toDateString(), $until->toDateString()])
            ->orderBy('snapshot_date')->get();
    }

    /** @return Collection<int,InstagramMediaMetric> */
    private function media(ChannelAccount $account, CarbonImmutable $since, CarbonImmutable $until): Collection
    {
        return InstagramMediaMetric::query()->where('channel_account_id', $account->id)
            ->whereBetween('posted_at', [$since->utc(), $until->utc()])
            ->orderByDesc('posted_at')->get();
    }

    /** @return array<string,array{label:string,value:float|int|null,unit?:string}> */
    private function kpis(Collection $snapshots, Collection $media, ?int $currentFollowers, CarbonImmutable $since, CarbonImmutable $until): array
    {
        $sum = fn (string $field) => $snapshots->whereNotNull($field)->isEmpty() ? null : (int) $snapshots->sum($field);
        $followersSeries = $snapshots->whereNotNull('followers_count');
        $netFollowers = $sum('new_followers');
        if ($netFollowers === null && $followersSeries->count() >= 2) {
            $netFollowers = (int) $followersSeries->last()->followers_count - (int) $followersSeries->first()->followers_count;
        }

        $interactions = $media->map(fn (InstagramMediaMetric $m) => $this->interactions($m))->filter(fn ($v) => $v !== null);
        $rates = $media->map(fn (InstagramMediaMetric $m) => $this->engagementRate($m))->filter(fn ($v) => $v !== null);
        $weeks = max(1, ($since->diffInDays($until) + 1) / 7);
        $followers = $currentFollowers ?? $followersSeries->last()?->followers_count;

        return [
            'followers' => ['label' => 'Pengikut', 'value' => $followers],
            'net_followers' => ['label' => 'Pertumbuhan Pengikut', 'value' => $netFollowers],
            'reach' => ['label' => 'Jangkauan', 'value' => $sum('reach')],
            'views' => ['label' => 'Tayangan', 'value' => $sum('views')],
            'accounts_engaged' => ['label' => 'Akun Berinteraksi', 'value' => $sum('accounts_engaged')],
            'total_interactions' => ['label' => 'Total Interaksi', 'value' => $sum('total_interactions')],
            'profile_views' => ['label' => 'Kunjungan Profil', 'value' => $sum('profile_views')],
            'website_clicks' => ['label' => 'Klik Website', 'value' => $sum('website_clicks')],
            'posts' => ['label' => 'Konten Dipublikasi', 'value' => $media->count()],
            'posts_per_week' => ['label' => 'Konten per Minggu', 'value' => round($media->count() / $weeks, 1)],
            'avg_interactions_per_post' => ['label' => 'Rata-rata Interaksi/Konten', 'value' => $interactions->isEmpty() ? null : round($interactions->avg(), 1)],
            'avg_engagement_rate' => ['label' => 'Engagement Rate (per jangkauan)', 'value' => $rates->isEmpty() ? null : round($rates->avg(), 2), 'unit' => '%'],
        ];
    }

    /** @return array<string,mixed> */
    private function series(ChannelAccount $account, Collection $snapshots, CarbonImmutable $since, CarbonImmutable $until): array
    {
        $byDate = $snapshots->keyBy(fn ($s) => $s->snapshot_date->toDateString());
        $points = [];
        for ($date = $since->startOfDay(); $date->lte($until); $date = $date->addDay()) {
            $s = $byDate->get($date->toDateString());
            $points[] = [
                'date' => $date->toDateString(),
                'followers' => $s?->followers_count,
                'new_followers' => $s?->new_followers,
                'reach' => $s?->reach,
                'views' => $s?->views,
                'total_interactions' => $s?->total_interactions,
                'profile_views' => $s?->profile_views,
            ];
        }

        // Fill follower totals backwards from net changes when only today's
        // total is known, so the trend line is usable from the first sync.
        $knownIndex = null;
        foreach ($points as $i => $point) if ($point['followers'] !== null) $knownIndex = $i;
        $estimated = false;
        if ($knownIndex !== null) {
            for ($i = $knownIndex - 1; $i >= 0; $i--) {
                if ($points[$i]['followers'] !== null) continue;
                $delta = $points[$i + 1]['new_followers'];
                if ($delta === null || $points[$i + 1]['followers'] === null) break;
                $points[$i]['followers'] = max(0, $points[$i + 1]['followers'] - $delta);
                $points[$i]['followers_estimated'] = true;
                $estimated = true;
            }
        }

        return ['daily' => $points, 'followers_estimated' => $estimated];
    }

    /** @return list<array<string,mixed>> */
    private function formats(Collection $media): array
    {
        return $media->groupBy(fn (InstagramMediaMetric $m) => $this->format($m))
            ->map(function (Collection $items, string $format) {
                $reach = $items->pluck('reach')->filter(fn ($v) => $v !== null);
                $interactions = $items->map(fn ($m) => $this->interactions($m))->filter(fn ($v) => $v !== null);
                $rates = $items->map(fn ($m) => $this->engagementRate($m))->filter(fn ($v) => $v !== null);
                $views = $items->pluck('views')->filter(fn ($v) => $v !== null);
                return [
                    'format' => $format,
                    'label' => self::FORMAT_LABELS[$format] ?? ucfirst(strtolower($format)),
                    'posts' => $items->count(),
                    'avg_reach' => $reach->isEmpty() ? null : round($reach->avg()),
                    'avg_views' => $views->isEmpty() ? null : round($views->avg()),
                    'avg_interactions' => $interactions->isEmpty() ? null : round($interactions->avg(), 1),
                    'avg_engagement_rate' => $rates->isEmpty() ? null : round($rates->avg(), 2),
                    'avg_saves' => $items->pluck('saved')->filter(fn ($v) => $v !== null)->avg(),
                    'avg_shares' => $items->pluck('shares')->filter(fn ($v) => $v !== null)->avg(),
                ];
            })
            ->sortByDesc(fn ($row) => $row['avg_engagement_rate'] ?? $row['avg_interactions'] ?? 0)
            ->values()->all();
    }

    /** @return array<string,mixed> */
    private function heatmap(Collection $media, string $tz): array
    {
        $cells = [];
        foreach ($media as $item) {
            if (!$item->posted_at) continue;
            $score = $this->engagementRate($item) ?? null;
            $local = $item->posted_at->setTimezone($tz);
            $day = (int) $local->dayOfWeek;
            $slot = intdiv((int) $local->hour, 3); // 8 slots of 3 hours
            $key = $day.'-'.$slot;
            $cells[$key]['day'] = $day;
            $cells[$key]['slot'] = $slot;
            $cells[$key]['posts'] = ($cells[$key]['posts'] ?? 0) + 1;
            if ($score !== null) $cells[$key]['scores'][] = $score;
            $interactions = $this->interactions($item);
            if ($interactions !== null) $cells[$key]['interactions'][] = $interactions;
        }

        $rows = collect($cells)->map(fn (array $cell) => [
            'day' => $cell['day'],
            'day_label' => self::DAY_NAMES[$cell['day']],
            'slot' => $cell['slot'],
            'slot_label' => sprintf('%02d:00–%02d:59', $cell['slot'] * 3, $cell['slot'] * 3 + 2),
            'posts' => $cell['posts'],
            'avg_engagement_rate' => isset($cell['scores']) ? round(array_sum($cell['scores']) / count($cell['scores']), 2) : null,
            'avg_interactions' => isset($cell['interactions']) ? round(array_sum($cell['interactions']) / count($cell['interactions']), 1) : null,
        ])->values();

        $best = $rows->filter(fn ($row) => $row['avg_engagement_rate'] !== null || $row['avg_interactions'] !== null)
            ->sortByDesc(fn ($row) => [$row['avg_engagement_rate'] ?? 0, $row['avg_interactions'] ?? 0])
            ->take(3)->values();

        return ['cells' => $rows->all(), 'best_slots' => $best->all(), 'timezone' => $tz];
    }

    /** @return list<array<string,mixed>> */
    private function hashtags(Collection $media): array
    {
        $stats = [];
        foreach ($media as $item) {
            preg_match_all('/#([\p{L}\p{N}_]{2,60})/u', (string) $item->caption, $matches);
            $tags = array_unique(array_map(fn ($t) => mb_strtolower($t), $matches[1] ?? []));
            foreach ($tags as $tag) {
                $stats[$tag]['tag'] = '#'.$tag;
                $stats[$tag]['posts'] = ($stats[$tag]['posts'] ?? 0) + 1;
                $rate = $this->engagementRate($item);
                if ($rate !== null) $stats[$tag]['rates'][] = $rate;
                $interactions = $this->interactions($item);
                if ($interactions !== null) $stats[$tag]['interactions'][] = $interactions;
                if ($item->reach !== null) $stats[$tag]['reach'][] = $item->reach;
            }
        }

        return collect($stats)->map(fn (array $s) => [
            'tag' => $s['tag'],
            'posts' => $s['posts'],
            'avg_engagement_rate' => isset($s['rates']) ? round(array_sum($s['rates']) / count($s['rates']), 2) : null,
            'avg_interactions' => isset($s['interactions']) ? round(array_sum($s['interactions']) / count($s['interactions']), 1) : null,
            'avg_reach' => isset($s['reach']) ? round(array_sum($s['reach']) / count($s['reach'])) : null,
        ])->sortByDesc(fn ($s) => [$s['posts'] >= 2 ? 1 : 0, $s['avg_engagement_rate'] ?? 0, $s['avg_interactions'] ?? 0])
            ->take(15)->values()->all();
    }

    /** @return array<string,mixed> */
    private function inbox(ChannelAccount $account, CarbonImmutable $since, CarbonImmutable $until): array
    {
        $items = InboxItem::query()->where('channel_account_id', $account->id)
            ->whereBetween('occurred_at', [$since->utc(), $until->utc()])
            ->get(['type', 'status', 'occurred_at', 'replied_at']);
        $replied = $items->filter(fn ($i) => $i->replied_at && $i->occurred_at);
        $minutes = $replied->map(fn ($i) => max(0, $i->occurred_at->diffInMinutes($i->replied_at)));

        return [
            'total' => $items->count(),
            'comments' => $items->where('type', 'comment')->count(),
            'messages' => $items->where('type', 'dm')->count(),
            'unanswered' => $items->where('status', 'unanswered')->count(),
            'response_rate' => $items->isEmpty() ? null : round($replied->count() / $items->count() * 100, 1),
            'avg_response_minutes' => $minutes->isEmpty() ? null : round($minutes->avg()),
        ];
    }

    /** @param array<string,mixed> $a @return list<array{type:string,priority:string,title:string,detail:string}> */
    private function recommendations(array $a): array
    {
        $recs = [];
        $k = $a['kpis'];

        if ($a['data_coverage']['snapshot_days'] === 0 && $a['data_coverage']['media_in_period'] === 0) {
            return [[
                'type' => 'data', 'priority' => 'high', 'title' => 'Belum ada data tersimpan untuk periode ini',
                'detail' => 'Jalankan "Sinkronkan sekarang" agar Command Center menyimpan metrik harian dan performa konten. Riwayat akan bertambah otomatis setiap hari melalui scheduler.',
            ]];
        }

        $formats = collect($a['formats'])->filter(fn ($f) => $f['posts'] >= 2 && $f['avg_engagement_rate'] !== null)->values();
        if ($formats->count() >= 2) {
            $best = $formats->first();
            $worst = $formats->last();
            if ($worst['avg_engagement_rate'] > 0 && $best['avg_engagement_rate'] / $worst['avg_engagement_rate'] >= 1.2) {
                $recs[] = ['type' => 'format', 'priority' => 'high',
                    'title' => "Perbanyak {$best['label']}",
                    'detail' => sprintf('%s menghasilkan engagement rate rata-rata %s%% dibanding %s %s%% (%d vs %d konten). Geser porsi produksi ke format ini.',
                        $best['label'], $this->num($best['avg_engagement_rate']), $worst['label'], $this->num($worst['avg_engagement_rate']), $best['posts'], $worst['posts'])];
            }
        }

        $slots = collect($a['heatmap']['best_slots'])->filter(fn ($s) => $s['posts'] >= 1);
        if ($slots->isNotEmpty() && $a['data_coverage']['media_in_period'] >= 5) {
            $labels = $slots->map(fn ($s) => $s['day_label'].' '.$s['slot_label'])->implode(', ');
            $recs[] = ['type' => 'timing', 'priority' => 'medium', 'title' => 'Waktu posting terbaik',
                'detail' => "Konten yang diunggah pada {$labels} ({$a['heatmap']['timezone']}) memiliki engagement tertinggi pada periode ini. Jadwalkan konten utama di slot tersebut."];
        }

        $ppw = $k['posts_per_week']['value'];
        if ($ppw !== null && $ppw < 3) {
            $recs[] = ['type' => 'cadence', 'priority' => 'medium', 'title' => 'Frekuensi posting rendah',
                'detail' => sprintf('Rata-rata %s konten per minggu. Konsistensi 3–5 konten per minggu biasanya menjaga jangkauan tetap stabil; mulai dengan menambah 1 konten per minggu.', $this->num($ppw))];
        }

        foreach (['reach' => 'Jangkauan', 'total_interactions' => 'Interaksi', 'profile_views' => 'Kunjungan profil'] as $key => $label) {
            $change = $k[$key]['change_pct'] ?? null;
            if ($change !== null && $change <= -15) {
                $recs[] = ['type' => 'trend', 'priority' => 'high', 'title' => "{$label} turun ".$this->num(abs($change)).'%',
                    'detail' => "{$label} lebih rendah dibanding periode sebelumnya. Bandingkan konten teratas periode lalu, ulangi topik/format yang berhasil, dan cek apakah frekuensi posting menurun."];
            } elseif ($change !== null && $change >= 20) {
                $recs[] = ['type' => 'trend', 'priority' => 'low', 'title' => "{$label} naik ".$this->num($change).'%',
                    'detail' => 'Momentum positif. Identifikasi konten pemicu kenaikan di daftar konten teratas dan buat seri lanjutan.'];
            }
        }

        $top = $a['top_posts'][0] ?? null;
        if ($top && $a['data_coverage']['media_in_period'] >= 4) {
            $recs[] = ['type' => 'content', 'priority' => 'medium', 'title' => 'Daur ulang konten terbaik',
                'detail' => sprintf('Konten %s tanggal %s mencapai engagement rate %s%%. Buat versi lanjutan, potongan pendek, atau carousel ringkasan dari konten ini.',
                    $top['format_label'], substr((string) $top['posted_at'], 0, 10), $this->num($top['engagement_rate']))];
        }

        $sharers = collect($a['posts'])->filter(fn ($p) => $p['saved'] !== null && $p['reach']);
        if ($sharers->count() >= 5) {
            $saveRate = $sharers->sum('saved') / max(1, $sharers->sum('reach')) * 100;
            if ($saveRate < 1) {
                $recs[] = ['type' => 'content', 'priority' => 'low', 'title' => 'Tingkatkan konten yang layak disimpan',
                    'detail' => sprintf('Rasio simpan hanya %s%% dari jangkauan. Tambahkan konten edukatif/tips, checklist, atau carousel informatif agar audiens menyimpan postingan.', $this->num(round($saveRate, 2)))];
            }
        }

        $tags = collect($a['hashtags'])->filter(fn ($t) => $t['posts'] >= 2 && $t['avg_engagement_rate'] !== null)->take(3);
        if ($tags->isNotEmpty()) {
            $recs[] = ['type' => 'hashtag', 'priority' => 'low', 'title' => 'Hashtag dengan performa terbaik',
                'detail' => 'Gunakan kembali '.$tags->pluck('tag')->implode(', ').' — rata-rata engagement konten dengan hashtag ini paling tinggi pada periode ini.'];
        }

        $inbox = $a['inbox'];
        if ($inbox['total'] > 0 && $inbox['unanswered'] > 0) {
            $recs[] = ['type' => 'community', 'priority' => $inbox['unanswered'] >= 10 ? 'high' : 'medium', 'title' => "{$inbox['unanswered']} interaksi belum dibalas",
                'detail' => sprintf('Tingkat respons %s%%%s. Balasan cepat pada komentar & DM meningkatkan interaksi lanjutan; gunakan Template Balasan di menu Automasi.',
                    $this->num($inbox['response_rate'] ?? 0), $inbox['avg_response_minutes'] !== null ? ', rata-rata waktu balas '.$inbox['avg_response_minutes'].' menit' : '')];
        }

        if ($recs === []) {
            $recs[] = ['type' => 'data', 'priority' => 'low', 'title' => 'Data belum cukup untuk rekomendasi spesifik',
                'detail' => 'Rekomendasi otomatis membutuhkan minimal beberapa konten per format dan beberapa hari snapshot. Data akan bertambah setiap hari.'];
        }

        $order = ['high' => 0, 'medium' => 1, 'low' => 2];
        usort($recs, fn ($x, $y) => $order[$x['priority']] <=> $order[$y['priority']]);

        return $recs;
    }

    /** @return array<string,mixed> */
    private function postRow(InstagramMediaMetric $m): array
    {
        $format = $this->format($m);
        return [
            'media_id' => $m->media_id,
            'format' => $format,
            'format_label' => self::FORMAT_LABELS[$format] ?? $format,
            'caption' => $m->caption ? mb_substr($m->caption, 0, 220) : null,
            'permalink' => $m->permalink,
            'thumbnail_url' => $m->thumbnail_url,
            'posted_at' => $m->posted_at?->toIso8601String(),
            'likes' => $m->like_count,
            'comments' => $m->comments_count,
            'reach' => $m->reach,
            'views' => $m->views,
            'saved' => $m->saved,
            'shares' => $m->shares,
            'interactions' => $this->interactions($m),
            'engagement_rate' => $this->engagementRate($m),
        ];
    }

    private function format(InstagramMediaMetric $m): string
    {
        if (in_array($m->media_product_type, ['REELS', 'STORY'], true)) return $m->media_product_type;
        return $m->media_type ?: 'IMAGE';
    }

    public function interactions(InstagramMediaMetric $m): ?int
    {
        if ($m->total_interactions !== null) return (int) $m->total_interactions;
        $parts = array_filter([$m->like_count, $m->comments_count, $m->saved, $m->shares], fn ($v) => $v !== null);
        return $parts === [] ? null : (int) array_sum($parts);
    }

    public function engagementRate(InstagramMediaMetric $m): ?float
    {
        $interactions = $this->interactions($m);
        if ($interactions === null || !$m->reach) return null;
        return round($interactions / $m->reach * 100, 2);
    }

    private function changePct(int|float|null $current, int|float|null $previous): ?float
    {
        if ($current === null || $previous === null || (float) $previous === 0.0) return null;
        return round(($current - $previous) / abs($previous) * 100, 1);
    }

    private function num(int|float $value): string
    {
        return number_format((float) $value, floor((float) $value) == (float) $value ? 0 : 1, ',', '.');
    }
}
