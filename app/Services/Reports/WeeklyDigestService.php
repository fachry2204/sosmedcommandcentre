<?php

namespace App\Services\Reports;

use App\Mail\WeeklyDigestMail;
use App\Models\AnalyticsAlert;
use App\Models\ChannelAccount;
use App\Models\Workspace;
use App\Services\Analytics\InstagramAnalyticsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Weekly summary per workspace, delivered by email and/or Telegram.
 * Contains aggregates only (no inbox message content).
 */
final class WeeklyDigestService
{
    public const SETTING_KEY = 'weekly_digest';

    public function __construct(private readonly InstagramAnalyticsService $analytics) {}

    /** @return array{enabled:bool,emails:list<string>,telegram_chat_id:?string} */
    public function settings(int $workspaceId): array
    {
        $raw = DB::table('workspace_settings')->where('workspace_id', $workspaceId)->where('key', self::SETTING_KEY)->value('value');
        $value = $raw ? (array) json_decode($raw, true) : [];

        return [
            'enabled' => (bool) ($value['enabled'] ?? false),
            'emails' => array_values(array_filter((array) ($value['emails'] ?? []), 'is_string')),
            'telegram_chat_id' => isset($value['telegram_chat_id']) && $value['telegram_chat_id'] !== '' ? (string) $value['telegram_chat_id'] : null,
        ];
    }

    /** @param array{enabled:bool,emails:list<string>,telegram_chat_id:?string} $settings */
    public function saveSettings(int $workspaceId, array $settings): void
    {
        DB::table('workspace_settings')->updateOrInsert(
            ['workspace_id' => $workspaceId, 'key' => self::SETTING_KEY],
            ['value' => json_encode($settings, JSON_THROW_ON_ERROR), 'updated_at' => now(), 'created_at' => now()]
        );
    }

    /** @return list<array<string,mixed>> one section per connected Instagram account */
    public function build(Workspace $workspace): array
    {
        $tz = config('app.timezone', 'UTC');
        $until = CarbonImmutable::now($tz)->subDay()->endOfDay();   // last complete day
        $since = $until->subDays(6)->startOfDay();

        return ChannelAccount::query()->where('workspace_id', $workspace->id)->where('provider', 'instagram')->get()
            ->map(function (ChannelAccount $account) use ($since, $until) {
                $a = $this->analytics->build($account, $since, $until);
                return [
                    'username' => $account->username,
                    'period' => $a['period'],
                    'kpis' => array_intersect_key($a['kpis'], array_flip(['followers', 'net_followers', 'reach', 'views', 'total_interactions', 'avg_engagement_rate', 'posts'])),
                    'top_post' => $a['top_posts'][0] ?? null,
                    'recommendations' => array_slice($a['recommendations'], 0, 3),
                    'inbox' => $a['inbox'],
                    'alerts' => AnalyticsAlert::query()->where('channel_account_id', $account->id)->where('created_at', '>=', $since)->count(),
                ];
            })->all();
    }

    /** @return array{email:bool|null,telegram:bool|null} null = channel not configured */
    public function send(Workspace $workspace): array
    {
        $settings = $this->settings($workspace->id);
        $sections = $this->build($workspace);
        $result = ['email' => null, 'telegram' => null];
        if ($sections === []) return $result;

        if ($settings['emails'] !== []) {
            try {
                Mail::to($settings['emails'])->send(new WeeklyDigestMail($workspace->name, $sections, $this->appUrl()));
                $result['email'] = true;
            } catch (\Throwable $exception) {
                Log::warning('Weekly digest email failed', ['workspace_id' => $workspace->id, 'message' => $exception->getMessage()]);
                $result['email'] = false;
            }
        }

        $token = (string) config('services.telegram.bot_token');
        if ($settings['telegram_chat_id'] && $token !== '') {
            try {
                $response = Http::timeout(15)->asJson()->post("https://api.telegram.org/bot{$token}/sendMessage", [
                    'chat_id' => $settings['telegram_chat_id'],
                    'text' => $this->telegramText($workspace->name, $sections),
                    'parse_mode' => 'HTML',
                    'disable_web_page_preview' => true,
                ]);
                $result['telegram'] = $response->successful();
                if ($response->failed()) Log::warning('Weekly digest Telegram failed', ['workspace_id' => $workspace->id, 'status' => $response->status()]);
            } catch (\Throwable $exception) {
                Log::warning('Weekly digest Telegram exception', ['workspace_id' => $workspace->id, 'message' => $exception->getMessage()]);
                $result['telegram'] = false;
            }
        }

        return $result;
    }

    /** @param list<array<string,mixed>> $sections */
    public function telegramText(string $workspaceName, array $sections): string
    {
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lines = ['<b>Laporan Mingguan · '.$e($workspaceName).'</b>'];
        foreach ($sections as $s) {
            $lines[] = '';
            $lines[] = '<b>@'.$e($s['username']).'</b> · '.$e($s['period']['since']).' – '.$e($s['period']['until']);
            foreach ($s['kpis'] as $kpi) {
                $change = $kpi['change_pct'] === null ? '' : ' ('.($kpi['change_pct'] >= 0 ? '▲' : '▼').abs($kpi['change_pct']).'%)';
                $lines[] = '• '.$e($kpi['label']).': '.$e(self::number($kpi['value'], $kpi['unit'] ?? '')).$e($change);
            }
            if ($s['inbox']['unanswered'] ?? 0) $lines[] = '• Belum dibalas: '.$e($s['inbox']['unanswered']);
            if ($s['top_post']) $lines[] = '🏆 Konten terbaik: '.$e($s['top_post']['format_label']).' · ER '.$e(self::number($s['top_post']['engagement_rate'], '%'));
            foreach ($s['recommendations'] as $r) $lines[] = '💡 '.$e($r['title']);
        }
        $lines[] = '';
        $lines[] = $e($this->appUrl());

        return mb_substr(implode("\n", $lines), 0, 4000);
    }

    public static function number(int|float|null $value, string $unit = ''): string
    {
        if ($value === null) return '—';
        return number_format((float) $value, floor((float) $value) == (float) $value ? 0 : 2, ',', '.').$unit;
    }

    private function appUrl(): string
    {
        return rtrim((string) config('services.meta.frontend_url', config('app.url')), '/');
    }
}
