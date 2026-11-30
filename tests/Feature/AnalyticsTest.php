<?php

namespace Tests\Feature;

use App\Models\AiInsightReport;
use App\Models\ChannelAccount;
use App\Models\Competitor;
use App\Models\InstagramAccountSnapshot;
use App\Models\InstagramMediaMetric;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Ai\ClaudeInsightNarrator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class AnalyticsTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0:User,1:Workspace,2:ChannelAccount} */
    private function setUpAccount(string $slug = 'analytics'): array
    {
        $user = User::create(['name' => 'Analyst', 'email' => $slug.'@example.test', 'password' => 'StrongPassword!2026']);
        $workspace = Workspace::create(['name' => 'Analytics', 'slug' => $slug, 'owner_id' => $user->id]);
        $workspace->members()->attach($user->id, ['role' => 'owner']);
        $account = ChannelAccount::create([
            'workspace_id' => $workspace->id, 'provider' => 'instagram', 'external_account_id' => '1784000000000009',
            'username' => 'brand_test', 'status' => 'connected', 'token_ciphertext' => 'test-token',
        ]);

        return [$user, $workspace, $account];
    }

    private function seedHistory(Workspace $workspace, ChannelAccount $account): void
    {
        $tz = config('app.timezone');
        $today = CarbonImmutable::now($tz)->startOfDay();
        for ($i = 0; $i < 60; $i++) {
            InstagramAccountSnapshot::create([
                'workspace_id' => $workspace->id, 'channel_account_id' => $account->id,
                'snapshot_date' => $today->subDays($i)->toDateString(),
                'followers_count' => $i === 0 ? 10000 : null,
                'new_followers' => 10,
                // Current 30 days reach 1000/day, previous 30 days 2000/day.
                'reach' => $i < 30 ? 1000 : 2000,
                'total_interactions' => 100,
            ]);
        }
        $posts = [
            ['REELS', 'VIDEO', 2, 19, 5000, 600, '#musik #konser'],
            ['REELS', 'VIDEO', 5, 19, 4000, 480, '#musik'],
            ['FEED', 'IMAGE', 3, 9, 3000, 90, '#promo'],
            ['FEED', 'IMAGE', 6, 9, 2000, 50, '#promo'],
            ['FEED', 'CAROUSEL_ALBUM', 8, 12, 2500, 150, 'Tips #musik'],
        ];
        foreach ($posts as $i => [$product, $type, $daysAgo, $hour, $reach, $interactions, $caption]) {
            InstagramMediaMetric::create([
                'workspace_id' => $workspace->id, 'channel_account_id' => $account->id, 'media_id' => '1789000000000'.$i,
                'media_type' => $type, 'media_product_type' => $product, 'caption' => $caption,
                'posted_at' => $today->subDays($daysAgo)->setTime($hour, 0),
                'like_count' => (int) ($interactions * 0.8), 'comments_count' => 10, 'reach' => $reach,
                'saved' => 5, 'shares' => 3, 'total_interactions' => $interactions,
            ]);
        }
    }

    public function test_sync_stores_daily_snapshots_and_media_metrics(): void
    {
        [$user, $workspace, $account] = $this->setUpAccount();

        Http::fake([
            'graph.facebook.com/*/1784000000000009/insights?*metric=follower_count*' => Http::response(['data' => [[
                'name' => 'follower_count', 'period' => 'day',
                'values' => [['value' => 12, 'end_time' => now()->startOfDay()->toIso8601String()]],
            ]]]),
            'graph.facebook.com/*/1784000000000009/insights*' => Http::response(['data' => [
                ['name' => 'reach', 'total_value' => ['value' => 1500]],
                ['name' => 'views', 'total_value' => ['value' => 4200]],
                ['name' => 'total_interactions', 'total_value' => ['value' => 310]],
            ]]),
            'graph.facebook.com/*/1784000000000009/media*' => Http::response(['data' => [[
                'id' => '17890000000000100', 'caption' => 'Halo #konser', 'media_type' => 'VIDEO', 'media_product_type' => 'REELS',
                'timestamp' => '2026-11-20T12:00:00+0000', 'like_count' => 120, 'comments_count' => 8,
            ]]]),
            'graph.facebook.com/*/17890000000000100/insights*' => Http::response(['data' => [
                ['name' => 'reach', 'values' => [['value' => 2400]]],
                ['name' => 'saved', 'values' => [['value' => 30]]],
                ['name' => 'total_interactions', 'values' => [['value' => 170]]],
            ]]),
            'graph.facebook.com/*/1784000000000009?*' => Http::response(['followers_count' => 9876, 'follows_count' => 120, 'media_count' => 300]),
        ]);

        $this->actingAs($user)->postJson('/api/v1/analytics/instagram/sync', ['workspace_id' => $workspace->id])
            ->assertOk()
            ->assertJsonPath('data.ok', true)
            ->assertJsonPath('data.media', 1);

        $today = CarbonImmutable::now(config('app.timezone'))->toDateString();
        $snapshot = InstagramAccountSnapshot::where('channel_account_id', $account->id)->where('snapshot_date', $today)->first();
        $this->assertSame(9876, (int) $snapshot->followers_count);
        $this->assertSame(1500, (int) $snapshot->reach);
        $this->assertDatabaseHas('instagram_media_metrics', ['media_id' => '17890000000000100', 'reach' => 2400, 'saved' => 30, 'total_interactions' => 170]);
        $this->assertNotNull($account->fresh()->metadata['analytics_sync']['synced_at'] ?? null);
        // Stored in app timezone so the instant is preserved (12:00 UTC = 19:00 WIB).
        $posted = InstagramMediaMetric::where('media_id', '17890000000000100')->first()->posted_at;
        $this->assertSame('2026-11-20T12:00:00+00:00', $posted->utc()->toIso8601String());
    }

    public function test_overview_computes_kpis_comparison_formats_and_recommendations(): void
    {
        [$user, $workspace, $account] = $this->setUpAccount();
        $this->seedHistory($workspace, $account);

        $response = $this->actingAs($user)->getJson('/api/v1/analytics/instagram/overview?workspace_id='.$workspace->id)
            ->assertOk()
            ->assertJsonPath('data.available', true)
            ->assertJsonPath('data.kpis.followers.value', 10000)
            ->assertJsonPath('data.kpis.reach.value', 30000)
            ->assertJsonPath('data.kpis.reach.previous', 60000)
            ->assertJsonPath('data.kpis.posts.value', 5)
            ->assertJsonPath('data.formats.0.format', 'REELS');

        $this->assertEquals(-50, $response->json('data.kpis.reach.change_pct'));
        $this->assertCount(30, $response->json('data.series.daily'));
        $this->assertSame('#musik', $response->json('data.hashtags.0.tag'));
        $titles = collect($response->json('data.recommendations'))->pluck('title');
        $this->assertTrue($titles->contains('Perbanyak Reels'));
        $this->assertTrue($titles->contains(fn ($t) => str_starts_with($t, 'Jangkauan turun')));
        $this->assertNotEmpty($response->json('data.heatmap.best_slots'));
    }

    public function test_overview_reports_missing_account_without_sample_data(): void
    {
        $user = User::create(['name' => 'Empty', 'email' => 'empty@example.test', 'password' => 'StrongPassword!2026']);
        $workspace = Workspace::create(['name' => 'Empty', 'slug' => 'empty', 'owner_id' => $user->id]);
        $workspace->members()->attach($user->id, ['role' => 'owner']);

        $this->actingAs($user)->getJson('/api/v1/analytics/instagram/overview?workspace_id='.$workspace->id)
            ->assertOk()
            ->assertJsonPath('data.available', false)
            ->assertJsonPath('data.reason', 'instagram_account_not_connected');
    }

    public function test_analytics_are_isolated_per_workspace(): void
    {
        [, $workspace] = $this->setUpAccount('owner-ws');
        $outsider = User::create(['name' => 'Outsider', 'email' => 'outsider@example.test', 'password' => 'StrongPassword!2026']);

        $this->actingAs($outsider)->getJson('/api/v1/analytics/instagram/overview?workspace_id='.$workspace->id)->assertForbidden();
        $this->actingAs($outsider)->postJson('/api/v1/analytics/instagram/ai-summary', ['workspace_id' => $workspace->id])->assertForbidden();
        $this->actingAs($outsider)->getJson('/api/v1/competitors?workspace_id='.$workspace->id)->assertForbidden();
    }

    public function test_csv_export_contains_kpis_and_posts(): void
    {
        [$user, $workspace, $account] = $this->setUpAccount();
        $this->seedHistory($workspace, $account);

        $response = $this->actingAs($user)->get('/api/v1/analytics/instagram/export?workspace_id='.$workspace->id);
        $response->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString('Ringkasan KPI', $csv);
        $this->assertStringContainsString('Jangkauan', $csv);
        $this->assertStringContainsString('Reels', $csv);
    }

    public function test_ai_summary_requires_configuration(): void
    {
        config(['services.anthropic.api_key' => null]);
        [$user, $workspace] = $this->setUpAccount();

        $this->actingAs($user)->postJson('/api/v1/analytics/instagram/ai-summary', ['workspace_id' => $workspace->id])
            ->assertStatus(503)
            ->assertJsonPath('data.reason', 'ai_not_configured');
    }

    public function test_ai_summary_sends_aggregates_and_stores_report(): void
    {
        [$user, $workspace, $account] = $this->setUpAccount();
        $this->seedHistory($workspace, $account);

        $fake = new class extends ClaudeInsightNarrator {
            public ?array $payload = null;
            public function configured(): bool { return true; }
            public function summarize(array $payload): array
            {
                $this->payload = $payload;
                return ['summary' => "## Ringkasan\nJangkauan turun 50%.", 'model' => 'claude-opus-5-5', 'usage' => ['input_tokens' => 10, 'output_tokens' => 5]];
            }
        };
        $this->app->instance(ClaudeInsightNarrator::class, $fake);

        $this->actingAs($user)->postJson('/api/v1/analytics/instagram/ai-summary', ['workspace_id' => $workspace->id])
            ->assertCreated()
            ->assertJsonPath('data.report.model', 'claude-opus-5-5');

        $this->assertSame('@brand_test', $fake->payload['akun']);
        $this->assertArrayNotHasKey('thumbnail_url', $fake->payload['konten_teratas'][0]);
        $this->assertSame(1, AiInsightReport::count());
        $this->actingAs($user)->getJson('/api/v1/analytics/instagram/ai-reports?workspace_id='.$workspace->id)
            ->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_competitor_can_be_added_via_business_discovery(): void
    {
        [$user, $workspace] = $this->setUpAccount();
        Http::fake(['graph.facebook.com/*' => Http::response(['business_discovery' => [
            'username' => 'rival_brand', 'name' => 'Rival', 'followers_count' => 20000, 'follows_count' => 50, 'media_count' => 400,
            'media' => ['data' => [
                ['id' => '1', 'like_count' => 300, 'comments_count' => 20, 'timestamp' => now()->subDays(1)->toIso8601String(), 'media_type' => 'IMAGE'],
                ['id' => '2', 'like_count' => 100, 'comments_count' => 20, 'timestamp' => now()->subDays(8)->toIso8601String(), 'media_type' => 'VIDEO', 'media_product_type' => 'REELS'],
            ]],
        ]])]);

        $this->actingAs($user)->postJson('/api/v1/competitors', ['workspace_id' => $workspace->id, 'username' => '@Rival_Brand'])
            ->assertCreated()
            ->assertJsonPath('data.username', 'rival_brand')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.latest_snapshot.followers_count', 20000);

        Http::assertSent(fn ($request) => str_contains(urldecode($request->url()), 'business_discovery.username(rival_brand)'));
        $this->assertEquals(1.1, Competitor::first()->latestSnapshot->engagement_rate);

        $this->actingAs($user)->postJson('/api/v1/competitors', ['workspace_id' => $workspace->id, 'username' => 'bad name!'])
            ->assertUnprocessable();
    }
}
