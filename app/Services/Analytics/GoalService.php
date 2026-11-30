<?php

namespace App\Services\Analytics;

use App\Models\AnalyticsGoal;
use App\Models\ChannelAccount;
use App\Models\InstagramAccountSnapshot;
use App\Models\InstagramMediaMetric;
use Carbon\CarbonImmutable;

/**
 * Measures KPI goals against stored analytics and projects whether the
 * current pace reaches the target before the deadline.
 */
final class GoalService
{
    public function __construct(private readonly InstagramAnalyticsService $analytics) {}

    public function currentValue(ChannelAccount $account, string $metric): ?float
    {
        $tz = config('app.timezone', 'UTC');
        $today = CarbonImmutable::now($tz)->endOfDay();

        return match ($metric) {
            'followers' => ($v = InstagramAccountSnapshot::query()->where('channel_account_id', $account->id)
                ->whereNotNull('followers_count')->orderByDesc('snapshot_date')->value('followers_count')) !== null ? (float) $v : null,
            'monthly_reach' => ($rows = InstagramAccountSnapshot::query()->where('channel_account_id', $account->id)
                ->whereBetween('snapshot_date', [$today->subDays(29)->toDateString(), $today->toDateString()])->whereNotNull('reach'))->exists()
                ? (float) $rows->sum('reach') : null,
            'posts_per_week' => round(InstagramMediaMetric::query()->where('channel_account_id', $account->id)
                ->whereBetween('posted_at', [$today->subDays(27)->startOfDay(), $today])->count() / 4, 2),
            'engagement_rate' => ($rates = InstagramMediaMetric::query()->where('channel_account_id', $account->id)
                ->whereBetween('posted_at', [$today->subDays(29)->startOfDay(), $today])->get()
                ->map(fn ($m) => $this->analytics->engagementRate($m))->filter(fn ($v) => $v !== null))->isEmpty()
                ? null : round($rates->avg(), 2),
            default => null,
        };
    }

    /** Average daily follower change over the last 14 days of stored data. */
    private function followerPace(ChannelAccount $account): ?float
    {
        $rows = InstagramAccountSnapshot::query()->where('channel_account_id', $account->id)
            ->where('snapshot_date', '>=', CarbonImmutable::now(config('app.timezone', 'UTC'))->subDays(14)->toDateString())
            ->orderBy('snapshot_date')->get();
        $daily = $rows->whereNotNull('new_followers');
        if ($daily->count() >= 3) return round($daily->avg('new_followers'), 2);

        $totals = $rows->whereNotNull('followers_count');
        if ($totals->count() >= 2) {
            $days = max(1, $totals->first()->snapshot_date->diffInDays($totals->last()->snapshot_date));
            return round(($totals->last()->followers_count - $totals->first()->followers_count) / $days, 2);
        }

        return null;
    }

    /** @return array<string,mixed> */
    public function evaluate(AnalyticsGoal $goal, ChannelAccount $account): array
    {
        $tz = config('app.timezone', 'UTC');
        $today = CarbonImmutable::now($tz)->startOfDay();
        $deadline = CarbonImmutable::parse($goal->deadline->toDateString(), $tz)->startOfDay();
        $daysLeft = (int) $today->diffInDays($deadline, false);
        $current = $this->currentValue($account, $goal->metric);
        $target = (float) $goal->target_value;
        $start = $goal->start_value;

        $progress = null;
        if ($current !== null) {
            $progress = $start !== null && $target != $start
                ? ($current - $start) / ($target - $start) * 100
                : ($target > 0 ? $current / $target * 100 : null);
            $progress = $progress !== null ? round(max(0, min(100, $progress)), 1) : null;
        }

        $achieved = $current !== null && $current >= $target;
        $pace = null;
        $requiredPace = null;
        $projectedDate = null;
        $onTrack = null;

        if ($goal->metric === 'followers' && $current !== null && !$achieved) {
            $pace = $this->followerPace($account);
            $requiredPace = $daysLeft > 0 ? round(($target - $current) / $daysLeft, 2) : null;
            if ($pace !== null && $pace > 0) {
                $projectedDate = $today->addDays((int) ceil(($target - $current) / $pace))->toDateString();
                $onTrack = $daysLeft >= 0 && $projectedDate <= $deadline->toDateString();
            } elseif ($pace !== null) {
                $onTrack = false;
            }
        } elseif ($current !== null && !$achieved) {
            // Rate-style metrics: compare with the target directly.
            $onTrack = $current >= $target * 0.9;
        }

        $status = match (true) {
            $achieved => 'achieved',
            $daysLeft < 0 => 'missed',
            $current === null => 'no_data',
            $onTrack === true => 'on_track',
            $onTrack === false => 'off_track',
            default => 'in_progress',
        };

        return [
            'id' => $goal->id,
            'metric' => $goal->metric,
            'metric_label' => AnalyticsGoal::METRICS[$goal->metric] ?? $goal->metric,
            'target_value' => $target,
            'start_value' => $start,
            'current_value' => $current,
            'progress_pct' => $achieved ? 100.0 : $progress,
            'start_date' => $goal->start_date->toDateString(),
            'deadline' => $goal->deadline->toDateString(),
            'days_left' => $daysLeft,
            'daily_pace' => $pace,
            'required_daily_pace' => $requiredPace,
            'projected_date' => $projectedDate,
            'status' => $status,
            'note' => $goal->note,
        ];
    }
}
