<?php

namespace Tests\Feature;

use App\Models\ChannelAccount;
use App\Models\Competitor;
use App\Models\CompetitorSnapshot;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class TrendsTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0:User,1:Workspace,2:ChannelAccount} */
    private function setUpAccount(): array
    {
        $user = User::create(['name' => 'A', 'email' => 'trend@example.test', 'password' => 'StrongPassword!2026']);
        $workspace = Workspace::create(['name' => 'W', 'slug' => 'w', 'owner_id' => $user->id]);
        $workspace->members()->attach($user->id, ['role' => 'owner']);
        $account = ChannelAccount::create(['workspace_id' => $workspace->id, 'provider' => 'instagram', 'external_account_id' => 'ig-1',
            'username' => 'brand', 'status' => 'connected', 'token_ciphertext' => 'token']);

        return [$user, $workspace, $account];
    }

    public function test_competitor_trends_find_new_and_growing_hashtags_formats_and_words(): void
    {
        [$user, $workspace] = $this->setUpAccount();
        $rival = Competitor::create(['workspace_id' => $workspace->id, 'provider' => 'instagram', 'username' => 'rival', 'status' => 'active']);
        $tz = config('app.timezone');
        $now = CarbonImmutable::now($tz);

        // Week before: #lama used twice, Reels-heavy mix not yet.
        $prior = [
            ['id' => 'p1', 'timestamp' => $now->subDays(10)->toIso8601String(), 'caption' => 'Konser seru #lama', 'format' => 'IMAGE', 'likes' => 10, 'comments' => 1],
            ['id' => 'p2', 'timestamp' => $now->subDays(9)->toIso8601String(), 'caption' => 'Update tur #lama #lama2', 'format' => 'IMAGE', 'likes' => 12, 'comments' => 2],
        ];
        // This week: #baru appears 3 times (new), #lama grows 2 → 3 (growing, ratio 1.5), Reels dominate.
        $recent = [
            ['id' => 'r1', 'timestamp' => $now->subDays(2)->toIso8601String(), 'caption' => 'Behind the scene studio #baru', 'format' => 'REELS', 'likes' => 90, 'comments' => 9],
            ['id' => 'r2', 'timestamp' => $now->subDays(2)->subHour()->toIso8601String(), 'caption' => 'Proses rekaman di studio #baru', 'format' => 'REELS', 'likes' => 80, 'comments' => 7],
            ['id' => 'r3', 'timestamp' => $now->subDay()->toIso8601String(), 'caption' => 'Cuplikan #baru #lama', 'format' => 'REELS', 'likes' => 70, 'comments' => 5],
            ['id' => 'r4', 'timestamp' => $now->subDay()->subHour()->toIso8601String(), 'caption' => 'Latihan vokal #lama', 'format' => 'REELS', 'likes' => 20, 'comments' => 1],
            ['id' => 'r5', 'timestamp' => $now->subHours(5)->toIso8601String(), 'caption' => 'Jadwal tur #lama', 'format' => 'REELS', 'likes' => 15, 'comments' => 0],
        ];
        // The same posts repeated in several daily snapshots must count once.
        foreach ([1, 2, 3] as $i) {
            CompetitorSnapshot::create(['competitor_id' => $rival->id, 'snapshot_date' => $now->subDays($i)->toDateString(), 'recent_media' => array_merge($prior, $recent)]);
        }

        $data = $this->actingAs($user)->getJson('/api/v1/trends/competitors?workspace_id='.$workspace->id)->assertOk()->json('data');

        $this->assertSame(1, $data['competitors']);
        $this->assertSame(5, $data['posts_recent']);
        $this->assertSame(2, $data['posts_prior']);
        $hashtags = collect($data['hashtags'])->keyBy('term');
        $this->assertSame('baru', $hashtags['#baru']['status']);
        $this->assertSame(3, $hashtags['#baru']['recent']);
        $this->assertSame('naik', $hashtags['#lama']['status']);
        $this->assertSame(3, $hashtags['#lama']['recent']);
        $this->assertSame(2, $hashtags['#lama']['prior']);

        $reels = collect($data['formats'])->firstWhere('format', 'REELS');
        $this->assertEquals(100, $reels['recent_share']);
        $this->assertEquals(0, $reels['prior_share']);
        $this->assertContains('studio', collect($data['words'])->pluck('term')->all());

        $outsider = User::create(['name' => 'X', 'email' => 'x@example.test', 'password' => 'StrongPassword!2026']);
        $this->actingAs($outsider)->getJson('/api/v1/trends/competitors?workspace_id='.$workspace->id)->assertForbidden();
    }

    public function test_hashtag_search_returns_top_and_recent_posts_and_caches_the_id(): void
    {
        [$user, $workspace] = $this->setUpAccount();
        Http::fake([
            'graph.facebook.com/*/ig_hashtag_search*' => Http::response(['data' => [['id' => '777']]]),
            'graph.facebook.com/*/777/top_media*' => Http::response(['data' => [
                ['id' => 'm1', 'media_type' => 'VIDEO', 'permalink' => 'https://instagram.com/p/a', 'caption' => 'Konser', 'like_count' => 500, 'comments_count' => 40, 'timestamp' => now()->toIso8601String()],
            ]]),
            'graph.facebook.com/*/777/recent_media*' => Http::response(['data' => [
                ['id' => 'm2', 'media_type' => 'IMAGE', 'permalink' => 'https://instagram.com/p/b', 'like_count' => 3, 'comments_count' => 0, 'timestamp' => now()->toIso8601String()],
            ]]),
        ]);

        $this->actingAs($user)->postJson('/api/v1/trends/hashtags', ['workspace_id' => $workspace->id, 'tag' => '#KonserJakarta'])
            ->assertOk()
            ->assertJsonPath('data.tags.0.tag', '#konserjakarta')
            ->assertJsonPath('data.tags.0.status', 'ok')
            ->assertJsonPath('data.tags.0.top.0.engagement', 540)
            ->assertJsonPath('data.limit', 10);

        $this->assertSame(['konserjakarta'], DB::table('workspace_settings')->where('key', 'tracked_hashtags')->value('value') ? json_decode(DB::table('workspace_settings')->where('key', 'tracked_hashtags')->value('value'), true) : []);

        // Second load uses the cached hashtag id: only one search call in total.
        $this->actingAs($user)->getJson('/api/v1/trends/hashtags?workspace_id='.$workspace->id)->assertOk();
        Http::assertSentCount(3);
    }

    public function test_hashtag_permission_problem_is_explained_and_limits_are_enforced(): void
    {
        [$user, $workspace] = $this->setUpAccount();
        Http::fake(['graph.facebook.com/*/ig_hashtag_search*' => Http::response(['error' => ['code' => 10, 'message' => 'Permission denied']], 400)]);

        $this->actingAs($user)->postJson('/api/v1/trends/hashtags', ['workspace_id' => $workspace->id, 'tag' => 'musik'])
            ->assertOk()
            ->assertJsonPath('data.tags.0.status', 'error')
            ->assertJsonPath('data.tags.0.reason', 'instagram_insights_permission_missing');

        $this->actingAs($user)->postJson('/api/v1/trends/hashtags', ['workspace_id' => $workspace->id, 'tag' => 'bad tag!'])->assertUnprocessable();
        for ($i = 1; $i <= 10; $i++) {
            DB::table('workspace_settings')->where('workspace_id', $workspace->id)->where('key', 'tracked_hashtags')->delete();
        }
        DB::table('workspace_settings')->insert(['workspace_id' => $workspace->id, 'key' => 'tracked_hashtags', 'value' => json_encode(array_map(fn ($i) => 'tag'.$i, range(1, 10))), 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($user)->postJson('/api/v1/trends/hashtags', ['workspace_id' => $workspace->id, 'tag' => 'satu_lagi'])->assertUnprocessable();

        $this->actingAs($user)->deleteJson('/api/v1/trends/hashtags?workspace_id='.$workspace->id.'&tag=tag1')->assertOk();
        $this->assertCount(9, app(\App\Services\Trends\TrendService::class)->trackedTags($workspace->id));

        // Tracked hashtags cannot be written through the generic settings endpoint.
        $this->actingAs($user)->putJson('/api/v1/settings', ['workspace_id' => $workspace->id, 'settings' => ['tracked_hashtags' => ['x']]])->assertUnprocessable();
    }

    public function test_unreachable_meta_is_reported_per_hashtag_without_failing_the_page(): void
    {
        [$user, $workspace] = $this->setUpAccount();
        Http::fake(['graph.facebook.com/*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout')]);

        $this->actingAs($user)->postJson('/api/v1/trends/hashtags', ['workspace_id' => $workspace->id, 'tag' => 'musik'])
            ->assertOk()
            ->assertJsonPath('data.tags.0.status', 'error')
            ->assertJsonPath('data.tags.0.reason', 'instagram_unavailable');
    }
}
