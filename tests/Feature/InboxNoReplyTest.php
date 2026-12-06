<?php

namespace Tests\Feature;

use App\Models\ChannelAccount;
use App\Models\InboxItem;
use App\Models\InstagramMediaMetric;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class InboxNoReplyTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0:User,1:Workspace,2:ChannelAccount} */
    private function setUpAccount(): array
    {
        $user = User::create(['name' => 'Admin', 'email' => 'noreply@example.test', 'password' => 'StrongPassword!2026']);
        $workspace = Workspace::create(['name' => 'WS', 'slug' => 'noreply', 'owner_id' => $user->id]);
        $workspace->members()->attach($user->id, ['role' => 'owner']);
        $account = ChannelAccount::create(['workspace_id' => $workspace->id, 'provider' => 'instagram', 'external_account_id' => 'ig-nr',
            'username' => 'brand', 'status' => 'connected', 'token_ciphertext' => 'test-token']);

        return [$user, $workspace, $account];
    }

    public function test_marking_no_reply_removes_item_from_awaiting_count_and_can_be_undone(): void
    {
        [$user, $workspace, $account] = $this->setUpAccount();
        $item = InboxItem::create(['workspace_id' => $workspace->id, 'channel_account_id' => $account->id, 'type' => 'comment', 'provider_item_id' => 'c-nr',
            'sender_id' => 'fan', 'sender_username' => 'fan', 'body' => 'Mantap!', 'status' => 'unanswered', 'workflow_status' => 'open', 'occurred_at' => now()]);

        $this->actingAs($user)->getJson('/api/v1/inbox/stats?workspace_id='.$workspace->id)->assertOk();
        $this->assertSame(1, InboxItem::awaitingReply()->count());

        $this->actingAs($user)->patchJson("/api/v1/inbox/{$item->id}/manage", ['workspace_id' => $workspace->id, 'workflow_status' => 'no_reply'])
            ->assertOk()->assertJsonPath('data.workflow_status', 'no_reply');
        $this->assertSame(0, InboxItem::awaitingReply()->count());

        $this->actingAs($user)->getJson('/api/v1/inbox?workspace_id='.$workspace->id.'&awaiting_reply=1')
            ->assertOk()->assertJsonCount(0, 'data');

        $this->actingAs($user)->patchJson("/api/v1/inbox/{$item->id}/manage", ['workspace_id' => $workspace->id, 'workflow_status' => 'open'])->assertOk();
        $this->assertSame(1, InboxItem::awaitingReply()->count());
    }

    public function test_comment_includes_the_post_it_was_left_on(): void
    {
        [$user, $workspace, $account] = $this->setUpAccount();
        InstagramMediaMetric::create(['workspace_id' => $workspace->id, 'channel_account_id' => $account->id, 'media_id' => 'media-42',
            'media_type' => 'VIDEO', 'caption' => 'Teaser single baru #musik', 'permalink' => 'https://www.instagram.com/reel/abc/',
            'thumbnail_url' => 'https://cdn.example.test/t.jpg', 'posted_at' => now()->subDay(), 'reach' => 100, 'total_interactions' => 5]);
        InboxItem::create(['workspace_id' => $workspace->id, 'channel_account_id' => $account->id, 'type' => 'comment', 'provider_item_id' => 'c-post',
            'sender_id' => 'fan', 'sender_username' => 'fan', 'body' => 'Kapan rilis?', 'context' => ['media_id' => 'media-42'], 'status' => 'unanswered', 'workflow_status' => 'open', 'occurred_at' => now()]);
        InboxItem::create(['workspace_id' => $workspace->id, 'channel_account_id' => $account->id, 'type' => 'comment', 'provider_item_id' => 'c-unknown',
            'sender_id' => 'fan2', 'sender_username' => 'fan2', 'body' => 'Halo', 'context' => ['media_id' => 'media-missing'], 'status' => 'unanswered', 'workflow_status' => 'open', 'occurred_at' => now()]);

        $rows = collect($this->actingAs($user)->getJson('/api/v1/inbox?workspace_id='.$workspace->id)->assertOk()->json('data'))->keyBy('provider_item_id');

        $this->assertSame('https://www.instagram.com/reel/abc/', $rows['c-post']['post']['permalink']);
        $this->assertSame('Teaser single baru #musik', $rows['c-post']['post']['caption']);
        $this->assertNull($rows['c-unknown']['post']);
    }
}
