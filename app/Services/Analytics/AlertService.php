<?php

namespace App\Services\Analytics;

use App\Models\AnalyticsAlert;
use App\Models\AnalyticsGoal;
use App\Models\ChannelAccount;
use App\Models\InboxItem;
use App\Models\InstagramAccountSnapshot;
use App\Models\InstagramMediaMetric;
use Carbon\CarbonImmutable;

/**
 * Generates actionable alerts from stored data. Each alert has a dedupe key
 * so repeated syncs never create the same alert twice.
 */
final class AlertService
{
    public function __construct(private readonly GoalService $goals) {}

    /** @return int number of new alerts */
    public function generate(ChannelAccount $account): int
    {
        $tz = config('app.timezone', 'UTC');
        $today = CarbonImmutable::now($tz)->startOfDay();
        $yesterday = $today->subDay();
        $created = 0;
        $handle = '@'.($account->username ?: 'instagram');

        $snapshots = InstagramAccountSnapshot::query()->where('channel_account_id', $account->id)
            ->whereBetween('snapshot_date', [$today->subDays(8)->toDateString(), $yesterday->toDateString()])
            ->get()->keyBy(fn ($s) => $s->snapshot_date->toDateString());

        // 1. Reach drop: yesterday vs average of the 7 days before.
        $y = $snapshots->get($yesterday->toDateString());
        $baseline = $snapshots->except($yesterday->toDateString())->pluck('reach')->filter(fn ($v) => $v !== null);
        if ($y?->reach !== null && $baseline->count() >= 5 && $baseline->avg() > 0) {
            $ratio = $y->reach / $baseline->avg();
            if ($ratio <= 0.5) {
                $created += $this->push($account, 'reach_drop', 'warning', "Jangkauan {$handle} turun ".round((1 - $ratio) * 100).'%',
                    sprintf('Jangkauan kemarin %s, jauh di bawah rata-rata 7 hari (%s). Cek apakah ada konten yang terbit, lalu bandingkan dengan konten teratas di menu Insight & AI.', number_format($y->reach, 0, ',', '.'), number_format($baseline->avg(), 0, ',', '.')),
                    'Insight & AI', 'reach_drop:'.$yesterday->toDateString());
            }
        }

        // 2. Follower loss.
        if ($y?->new_followers !== null && $y->new_followers <= -10) {
            $created += $this->push($account, 'follower_loss', 'warning', "{$handle} kehilangan ".abs($y->new_followers).' pengikut kemarin',
                'Penurunan pengikut harian terdeteksi. Periksa konten/komentar terakhir dan frekuensi posting.', 'Pertumbuhan', 'follower_loss:'.$yesterday->toDateString());
        }

        // 3. Viral post: reach at least 2x the median of recent posts.
        $recent = InstagramMediaMetric::query()->where('channel_account_id', $account->id)->whereNotNull('reach')
            ->orderByDesc('posted_at')->limit(30)->get();
        if ($recent->count() >= 8) {
            $median = $recent->pluck('reach')->median();
            foreach ($recent->filter(fn ($m) => $m->posted_at && $m->posted_at->gte($today->subDays(7)) && $median > 0 && $m->reach >= 2 * $median) as $post) {
                $created += $this->push($account, 'viral_post', 'success', 'Konten sedang melesat: '.round($post->reach / $median, 1).'× jangkauan normal',
                    sprintf('Konten %s (%s) mencapai jangkauan %s. Balas komentarnya selagi ramai dan siapkan konten lanjutan dengan topik serupa.',
                        $post->posted_at->setTimezone($tz)->translatedFormat('d M'), mb_substr((string) $post->caption, 0, 60) ?: 'tanpa caption', number_format($post->reach, 0, ',', '.')),
                    'Insight & AI', 'viral:'.$post->media_id);
            }
        }

        // 4. Inbox: DMs close to Meta's 24-hour reply window, and backlog.
        $inbound = InboxItem::query()->where('channel_account_id', $account->id)->where('status', 'unanswered')
            ->where('sender_id', '!=', $account->external_account_id)->get(['id', 'type', 'context', 'occurred_at'])
            ->reject(fn ($i) => ($i->context['direction'] ?? 'inbound') === 'outbound');
        $expiringItems = $inbound->where('type', 'dm')->filter(fn ($i) => $i->occurred_at && $i->occurred_at->between(now()->subHours(24), now()->subHours(18)));
        $expiring = $expiringItems->count();
        if ($expiring > 0) {
            $created += $this->push($account, 'dm_window', 'critical', "{$expiring} DM hampir melewati batas balas 24 jam",
                'Setelah 24 jam, Meta tidak mengizinkan balasan standar. Balas sekarang dari menu Inbox.', 'Inbox', 'dm_window:'.md5($expiringItems->pluck('id')->sort()->implode(',')));
        }
        $stale = $inbound->filter(fn ($i) => $i->occurred_at && $i->occurred_at->lt(now()->subDay()))->count();
        if ($stale >= 5) {
            $created += $this->push($account, 'unanswered_backlog', 'warning', "{$stale} komentar/DM belum dibalas lebih dari 24 jam",
                'Interaksi yang tidak dibalas menurunkan engagement lanjutan. Gunakan Template Balasan untuk mempercepat.', 'Inbox', 'backlog:'.$today->toDateString());
        }

        // 5. Token expiry and sync problems.
        if ($account->token_expires_at && $account->token_expires_at->lt(now()->addDays(7))) {
            $created += $this->push($account, 'token_expiring', 'critical', "Koneksi {$handle} akan kedaluwarsa",
                'Token akses berakhir '.$account->token_expires_at->setTimezone($tz)->translatedFormat('d M Y').'. Hubungkan ulang akun agar sinkronisasi tidak berhenti.', 'Pengaturan', 'token:'.$account->token_expires_at->toDateString());
        }
        $errors = (array) data_get($account->metadata, 'analytics_sync.errors', []);
        foreach (['instagram_reauthorization_required' => 'Sesi Instagram perlu diotorisasi ulang.', 'instagram_insights_permission_missing' => 'Izin Insights belum diberikan; sebagian metrik tidak bisa diambil.'] as $reason => $text) {
            if (in_array($reason, $errors, true)) {
                $created += $this->push($account, 'sync_problem', 'critical', "Sinkronisasi {$handle} bermasalah", $text, 'Pengaturan', 'sync:'.$reason.':'.$today->toDateString());
            }
        }

        // 6. Goals that fall behind.
        foreach (AnalyticsGoal::query()->where('channel_account_id', $account->id)->get() as $goal) {
            $result = $this->goals->evaluate($goal, $account);
            if ($result['status'] === 'off_track') {
                $created += $this->push($account, 'goal_off_track', 'warning', 'Target "'.$result['metric_label'].'" berisiko tidak tercapai',
                    $result['projected_date'] ? 'Dengan laju sekarang target baru tercapai '.$result['projected_date'].', setelah tenggat '.$result['deadline'].'.' : 'Laju saat ini belum cukup untuk mencapai target sebelum '.$result['deadline'].'.',
                    'Dashboard', 'goal:'.$goal->id.':'.$today->format('o-W'));
            } elseif ($result['status'] === 'achieved') {
                $created += $this->push($account, 'goal_achieved', 'success', 'Target tercapai: '.$result['metric_label'], 'Selamat! Buat target berikutnya agar momentum terjaga.', 'Dashboard', 'goal_done:'.$goal->id);
            }
        }

        return $created;
    }

    private function push(ChannelAccount $account, string $type, string $severity, string $title, string $body, ?string $section, string $key): int
    {
        $alert = AnalyticsAlert::firstOrCreate(
            ['workspace_id' => $account->workspace_id, 'dedupe_key' => $account->id.':'.$key],
            ['channel_account_id' => $account->id, 'type' => $type, 'severity' => $severity, 'title' => $title, 'body' => $body, 'action_section' => $section]
        );

        return $alert->wasRecentlyCreated ? 1 : 0;
    }
}
