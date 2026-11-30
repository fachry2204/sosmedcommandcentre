<?php

namespace Tests\Feature;

use App\Models\ChannelAccount;
use App\Models\InboxItem;
use App\Models\InstagramAccountSnapshot;
use App\Models\InstagramMediaMetric;
use App\Models\ReplyTemplate;
use App\Models\SharedReport;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Ai\ClaudeInsightNarrator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class AssistAndShareTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0:User,1:Workspace,2:ChannelAccount} */
    private function setUpAccount(string $slug = 'assist'): array
    {
        $user = User::create(['name' => 'Admin', 'email' => $slug.'@example.test', 'password' => 'StrongPassword!2026']);
        $workspace = Workspace::create(['name' => 'WS', 'slug' => $slug, 'owner_id' => $user->id]);
        $workspace->members()->attach($user->id, ['role' => 'owner']);
        $account = ChannelAccount::create(['workspace_id' => $workspace->id, 'provider' => 'instagram', 'external_account_id' => 'ig-1',
            'username' => 'brand', 'status' => 'connected', 'token_ciphertext' => 'test-token']);

        return [$user, $workspace, $account];
    }

    private function fakeNarrator(): object
    {
        $fake = new class extends ClaudeInsightNarrator {
            public array $brief = [];
            public array $context = [];
            public function configured(): bool { return true; }
            public function generateCaptions(array $brief): array
            {
                $this->brief = $brief;
                return ['options' => [['hook' => 'Siapa yang kangen?', 'caption' => 'Isi', 'hashtags' => ['#musik'], 'cta' => 'Komen', 'why' => 'Pertanyaan']]];
            }
            public function suggestReplies(array $context): array
            {
                $this->context = $context;
                return ['suggestions' => [['tone' => 'ramah', 'text' => 'Terima kasih!']], 'needs_human' => false, 'note' => ''];
            }
        };
        $this->app->instance(ClaudeInsightNarrator::class, $fake);

        return $fake;
    }

    public function test_caption_generator_uses_best_captions_as_context(): void
    {
        [$user, $workspace, $account] = $this->setUpAccount();
        InstagramMediaMetric::create(['workspace_id' => $workspace->id, 'channel_account_id' => $account->id, 'media_id' => 'm1', 'media_type' => 'VIDEO',
            'media_product_type' => 'REELS', 'caption' => 'Siapa yang ikut nyanyi? #musik', 'posted_at' => now()->subDays(3), 'reach' => 1000, 'total_interactions' => 90]);
        $fake = $this->fakeNarrator();

        $this->actingAs($user)->postJson('/api/v1/ai/captions', ['workspace_id' => $workspace->id, 'topic' => 'Teaser single baru', 'format' => 'Reels'])
            ->assertOk()->assertJsonPath('data.options.0.hook', 'Siapa yang kangen?');

        $this->assertSame('Teaser single baru', $fake->brief['topik']);
        $this->assertSame('Siapa yang ikut nyanyi? #musik', $fake->brief['caption_terbaik'][0]['caption']);
        $this->assertContains('#musik', $fake->brief['hashtag_terbaik']);
    }

    public function test_reply_suggestions_include_templates_and_never_send(): void
    {
        [$user, $workspace, $account] = $this->setUpAccount();
        ReplyTemplate::create(['workspace_id' => $workspace->id, 'name' => 'Terima kasih', 'body' => 'Terima kasih Masivers!']);
        $item = InboxItem::create(['workspace_id' => $workspace->id, 'channel_account_id' => $account->id, 'type' => 'comment', 'provider_item_id' => 'c1',
            'sender_id' => 'fan', 'sender_username' => 'private_name', 'body' => 'Kapan rilis?', 'context' => ['media_id' => 'm9'], 'status' => 'unanswered', 'occurred_at' => now()]);
        $fake = $this->fakeNarrator();

        $this->actingAs($user)->postJson("/api/v1/inbox/{$item->id}/suggest-reply")
            ->assertOk()->assertJsonPath('data.suggestions.0.text', 'Terima kasih!');

        $this->assertSame('Kapan rilis?', $fake->context['pesan']);
        $this->assertSame('Terima kasih Masivers!', $fake->context['template_balasan_tim'][0]['body']);
        $this->assertStringNotContainsString('private_name', json_encode($fake->context));
        $this->assertSame('unanswered', $item->fresh()->status);

        $outsider = User::create(['name' => 'X', 'email' => 'x@example.test', 'password' => 'StrongPassword!2026']);
        $this->actingAs($outsider)->postJson("/api/v1/inbox/{$item->id}/suggest-reply")->assertForbidden();
    }

    public function test_shared_report_link_is_public_read_only_and_revocable(): void
    {
        [$user, $workspace, $account] = $this->setUpAccount();
        InstagramAccountSnapshot::create(['workspace_id' => $workspace->id, 'channel_account_id' => $account->id, 'snapshot_date' => now()->toDateString(), 'followers_count' => 5000, 'reach' => 800]);
        InboxItem::create(['workspace_id' => $workspace->id, 'channel_account_id' => $account->id, 'type' => 'dm', 'provider_item_id' => 'd1',
            'sender_id' => 'fan', 'body' => 'SECRET DM', 'status' => 'unanswered', 'occurred_at' => now()]);

        $created = $this->actingAs($user)->postJson('/api/v1/shared-reports', ['workspace_id' => $workspace->id, 'range_days' => 30, 'label' => 'Untuk label'])
            ->assertCreated()->json('data');
        $token = $created['token'];
        $this->assertArrayNotHasKey('token_hash', $created);
        $this->assertDatabaseMissing('shared_reports', ['token_hash' => $token]);

        $this->app['auth']->forgetGuards();
        $public = $this->getJson('/api/v1/public/reports/'.$token)->assertOk()
            ->assertJsonPath('data.account.username', 'brand')
            ->assertJsonPath('data.kpis.followers.value', 5000);
        $this->assertStringNotContainsString('SECRET DM', $public->getContent());
        $this->assertArrayNotHasKey('inbox', $public->json('data'));
        $this->assertSame(1, SharedReport::first()->view_count);

        $this->getJson('/api/v1/public/reports/'.str_repeat('a', 40))->assertNotFound();

        $this->actingAs($user)->deleteJson('/api/v1/shared-reports/'.$created['id'])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/public/reports/'.$token)->assertNotFound();
    }

    public function test_expired_shared_report_is_not_accessible(): void
    {
        [, $workspace, $account] = $this->setUpAccount('expired');
        $token = str_repeat('b', 40);
        SharedReport::create(['workspace_id' => $workspace->id, 'channel_account_id' => $account->id, 'token_hash' => hash('sha256', $token),
            'token_prefix' => 'bbbbbb', 'range_days' => 7, 'expires_at' => now()->subMinute()]);

        $this->getJson('/api/v1/public/reports/'.$token)->assertNotFound();
    }
}
