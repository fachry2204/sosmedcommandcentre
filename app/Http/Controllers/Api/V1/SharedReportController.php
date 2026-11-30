<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ResolvesInstagramAccount;
use App\Models\SharedReport;
use App\Services\Analytics\InstagramAnalyticsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class SharedReportController
{
    use ResolvesInstagramAccount;

    public function __construct(private readonly InstagramAnalyticsService $analytics) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['workspace_id' => ['required', 'integer']]);
        $this->authorizeWorkspace($request, (int) $data['workspace_id']);

        return response()->json(['data' => SharedReport::query()->where('workspace_id', (int) $data['workspace_id'])
            ->with('channelAccount:id,username')->latest()->get()
            ->map(fn (SharedReport $r) => $r->toArray() + ['active' => $r->isActive()])]);
    }

    public function store(Request $request): JsonResponse
    {
        $account = $this->instagramAccount($request);
        abort_unless($account, 422, 'Hubungkan akun Instagram terlebih dahulu.');
        $data = $request->validate([
            'label' => ['nullable', 'string', 'max:120'],
            'range_days' => ['required', 'integer', Rule::in([7, 30, 90])],
            'expires_in_days' => ['nullable', 'integer', Rule::in([7, 30, 90])],
        ]);
        abort_if(SharedReport::query()->where('workspace_id', $account->workspace_id)->whereNull('revoked_at')->count() >= 20, 422, 'Maksimal 20 tautan aktif per workspace.');

        $token = Str::random(40);
        $report = SharedReport::create([
            'workspace_id' => $account->workspace_id,
            'channel_account_id' => $account->id,
            'created_by' => $request->user()->id,
            'label' => $data['label'] ?? null,
            'token_hash' => hash('sha256', $token),
            'token_prefix' => substr($token, 0, 6),
            'range_days' => $data['range_days'],
            'expires_at' => !empty($data['expires_in_days']) ? now()->addDays((int) $data['expires_in_days']) : null,
        ]);

        // The plain token is returned only here.
        return response()->json(['data' => $report->toArray() + ['active' => true, 'token' => $token]], 201);
    }

    public function revoke(Request $request, SharedReport $report): JsonResponse
    {
        $this->authorizeWorkspace($request, (int) $report->workspace_id);
        $report->forceFill(['revoked_at' => now()])->save();

        return response()->json(['revoked' => true]);
    }

    /** Public, read-only. Exposes no inbox content, tokens or internal sync details. */
    public function show(string $token): JsonResponse
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{40}$/', $token) === 1, 404);
        $report = SharedReport::query()->where('token_hash', hash('sha256', $token))->with('channelAccount')->first();
        abort_unless($report && $report->isActive() && $report->channelAccount, 404);

        $tz = config('app.timezone', 'UTC');
        $until = CarbonImmutable::now($tz);
        $a = $this->analytics->build($report->channelAccount, $until->subDays($report->range_days - 1), $until);
        $report->forceFill(['last_viewed_at' => now(), 'view_count' => $report->view_count + 1])->save();

        $publicPost = fn (array $p) => array_intersect_key($p, array_flip(['format_label', 'caption', 'permalink', 'thumbnail_url', 'posted_at', 'reach', 'interactions', 'engagement_rate', 'saved', 'shares']));

        return response()->json(['data' => [
            'label' => $report->label,
            'account' => ['username' => $a['account']['username'], 'display_name' => $a['account']['display_name']],
            'period' => $a['period'],
            'generated_at' => now()->toIso8601String(),
            'kpis' => $a['kpis'],
            'series' => ['daily' => array_map(fn ($p) => array_intersect_key($p, array_flip(['date', 'followers', 'followers_estimated', 'reach', 'total_interactions'])), $a['series']['daily'])],
            'formats' => $a['formats'],
            'best_slots' => $a['heatmap']['best_slots'],
            'top_posts' => array_map($publicPost, $a['top_posts']),
            'recommendations' => array_values(array_filter($a['recommendations'], fn ($r) => !in_array($r['type'], ['community', 'data'], true))),
        ]]);
    }
}
